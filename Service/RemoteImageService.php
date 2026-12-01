<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Service;

use MauticPlugin\EmailToThemeBundle\Exception\AssetException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Downloads images from other sites: http(s) only, public addresses only, with a size limit.
 */
class RemoteImageService
{
    /**
     * @param HttpClientInterface $client wrapped in NoPrivateNetworkHttpClient by Config/services.php
     */
    public function __construct(
        private readonly SettingsService $settings,
        private readonly HttpClientInterface $client,
    ) {
    }

    /**
     * @throws AssetException
     */
    public function download(string $url): string
    {
        if (!$this->settings->canFetchRemote()) {
            throw new AssetException('friendly.emailtotheme.skip.remotedisabled');
        }

        $max      = $this->settings->getMaxImageBytes();
        $contents = '';

        try {
            $response = $this->client->request('GET', $url, [
                'timeout'       => 10,
                'max_duration'  => 30,
                'max_redirects' => 3,
                'headers'       => ['User-Agent' => 'Mautic Email to Theme', 'Accept' => 'image/*'],
            ]);

            if (200 !== $response->getStatusCode()) {
                throw new AssetException('friendly.emailtotheme.skip.downloadfailed');
            }

            $length = $response->getHeaders(false)['content-length'][0] ?? null;
            if (null !== $length && (int) $length > $max) {
                $response->cancel();
                throw new AssetException('friendly.emailtotheme.skip.toolarge');
            }

            foreach ($this->client->stream($response) as $chunk) {
                $contents .= $chunk->getContent();
                if (strlen($contents) > $max) {
                    $response->cancel();
                    throw new AssetException('friendly.emailtotheme.skip.toolarge');
                }
            }
        } catch (AssetException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new AssetException('friendly.emailtotheme.skip.downloadfailed');
        }

        return $contents;
    }
}
