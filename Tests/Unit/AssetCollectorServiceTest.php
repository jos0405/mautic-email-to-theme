<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Tests\Unit;

use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\PathsHelper;
use MauticPlugin\EmailToThemeBundle\Service\AssetCollectorService;
use MauticPlugin\EmailToThemeBundle\Service\AssetReferenceService;
use MauticPlugin\EmailToThemeBundle\Service\LocalImageService;
use MauticPlugin\EmailToThemeBundle\Service\RemoteImageService;
use MauticPlugin\EmailToThemeBundle\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class AssetCollectorServiceTest extends TestCase
{
    private string $project;

    /**
     * The web root is a subfolder, as in a recommended-project install, to prove nothing
     * assumes media/ and themes/ sit in the project root.
     */
    private string $webroot;

    private string $png;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir().'/e2t-project-'.bin2hex(random_bytes(4));
        $this->webroot = $this->project.'/docroot';
        $image         = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $this->png = (string) ob_get_clean();

        $fs = new Filesystem();
        $fs->dumpFile($this->webroot.'/media/images/Logo Big.png', $this->png);
        $fs->dumpFile($this->webroot.'/themes/brienz/assets/a.png', $this->png);
        $fs->dumpFile($this->webroot.'/app/secret.png', $this->png);
        $fs->dumpFile($this->webroot.'/media/files/notes.txt', 'plain text');
        $fs->dumpFile($this->webroot.'/media/images/icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->project);
    }

    public function testCopiesLocalImagesFromMediaAndThemes(): void
    {
        $mjml = '<mj-image src="https://mautic.test/sub/media/images/Logo%20Big.png"/>'
            .'<mj-image src="/sub/themes/brienz/assets/a.png"/><mj-image src="https://mautic.test/sub/media/images/icon.svg"/>';

        $result = $this->collector()->collect($mjml);

        $this->assertSame([], $result->skipped);
        $this->assertSame(['logo-big.png', 'a.png', 'icon.svg'], array_map(fn (\MauticPlugin\EmailToThemeBundle\DTO\CollectedAsset $a): string => $a->suggestedName, $result->assets));
        $this->assertSame($this->png, $result->assets[0]->contents);
    }

    public function testRefusesFilesOutsideMediaAndThemesAndNonImages(): void
    {
        $mjml = '<mj-image src="https://mautic.test/sub/app/secret.png"/>'
            .'<mj-image src="https://mautic.test/sub/media/../app/secret.png"/>'
            .'<mj-image src="https://mautic.test/sub/media/files/notes.txt"/>'
            .'<mj-image src="https://mautic.test/sub/media/images/missing.png"/>';

        $result = $this->collector()->collect($mjml);

        $this->assertSame([], $result->assets);
        $this->assertSame([
            'https://mautic.test/sub/app/secret.png'           => 'friendly.emailtotheme.skip.outside',
            'https://mautic.test/sub/media/../app/secret.png'  => 'friendly.emailtotheme.skip.outside',
            'https://mautic.test/sub/media/files/notes.txt'    => 'friendly.emailtotheme.skip.notimage',
            'https://mautic.test/sub/media/images/missing.png' => 'friendly.emailtotheme.skip.notfound',
        ], $result->skipped);
    }

    public function testLocalImagesRespectTheSizeLimit(): void
    {
        $result = $this->collector(null, 10)->collect('<mj-image src="/sub/media/images/Logo%20Big.png"/>');

        $this->assertSame(['/sub/media/images/Logo%20Big.png' => 'friendly.emailtotheme.skip.toolarge'], $result->skipped);
    }

    public function testDownloadsRemoteImagesButNotSvgOrOversizedFiles(): void
    {
        $responses = [
            'https://cdn.test/photo.jpg?w=600' => new MockResponse($this->png),
            'https://cdn.test/vector.svg'      => new MockResponse('<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            'https://cdn.test/huge.png'        => new MockResponse(str_repeat('x', 2000)),
            'https://cdn.test/gone.png'        => new MockResponse('', ['http_code' => 404]),
        ];
        $client = new MockHttpClient(fn (string $method, string $url): MockResponse => $responses[$url]);

        $mjml = '<mj-image src="https://cdn.test/photo.jpg?w=600"/><mj-image src="https://cdn.test/vector.svg"/>'
            .'<mj-image src="https://cdn.test/huge.png"/><mj-image src="https://cdn.test/gone.png"/>'
            .'<mj-image src="https://cdn.test/{contactfield=avatar}"/><mj-image src="data:image/png;base64,AAAA"/>'
            .'<mj-image src="ftp://cdn.test/x.png"/>';

        $result = $this->collector($client, 1000)->collect($mjml);

        $this->assertCount(1, $result->assets);
        $this->assertSame('photo.png', $result->assets[0]->suggestedName, 'the extension follows the bytes');
        $this->assertSame([
            'https://cdn.test/vector.svg'            => 'friendly.emailtotheme.skip.notimage',
            'https://cdn.test/huge.png'              => 'friendly.emailtotheme.skip.toolarge',
            'https://cdn.test/gone.png'              => 'friendly.emailtotheme.skip.downloadfailed',
            'https://cdn.test/{contactfield=avatar}' => 'friendly.emailtotheme.skip.token',
            'ftp://cdn.test/x.png'                   => 'friendly.emailtotheme.skip.invalid',
        ], $result->skipped);
    }

    public function testRemoteDownloadsCanBeSwitchedOff(): void
    {
        $result = $this->collector(null, 1000, false)->collect('<mj-image src="https://cdn.test/a.png"/>');

        $this->assertSame(['https://cdn.test/a.png' => 'friendly.emailtotheme.skip.remotedisabled'], $result->skipped);
    }

    public function testTheConfiguredClientRefusesPrivateNetworkAddresses(): void
    {
        $result = $this->collector(new NoPrivateNetworkHttpClient(HttpClient::create()), 1000)->collect('<mj-image src="http://127.0.0.1/a.png"/>');

        $this->assertSame(['http://127.0.0.1/a.png' => 'friendly.emailtotheme.skip.downloadfailed'], $result->skipped);
    }

    private function collector(?HttpClientInterface $client = null, int $maxBytes = 5_000_000, bool $remote = true): AssetCollectorService
    {
        $parameters = $this->createMock(CoreParametersHelper::class);
        $parameters->method('get')->willReturnCallback(fn (string $name, $default = null) => 'site_url' === $name ? 'https://mautic.test/sub' : $default);

        $paths = $this->createMock(PathsHelper::class);
        $paths->method('getSystemPath')->willReturnCallback(fn (string $name, bool $full = false): string => $full ? $this->webroot.'/'.$name : $name);

        $settings = $this->createMock(SettingsService::class);
        $settings->method('getMaxImageBytes')->willReturn($maxBytes);
        $settings->method('canFetchRemote')->willReturn($remote);

        return new AssetCollectorService(
            new AssetReferenceService(),
            new LocalImageService($parameters, $paths, $settings),
            new RemoteImageService($settings, $client ?? new MockHttpClient()),
        );
    }
}
