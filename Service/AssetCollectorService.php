<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Service;

use MauticPlugin\EmailToThemeBundle\DTO\CollectedAsset;
use MauticPlugin\EmailToThemeBundle\DTO\CollectionResult;
use MauticPlugin\EmailToThemeBundle\Exception\AssetException;

/**
 * Collects the bytes of every image an email uses, so they can be copied into a theme.
 *
 * Images on this Mautic are read from disk (LocalImageService), others are downloaded
 * (RemoteImageService). Anything that cannot be copied keeps its original address and is
 * reported back to the user with the reason.
 */
class AssetCollectorService
{
    private const IMAGE_TYPES = [
        'image/png'     => 'png',
        'image/jpeg'    => 'jpg',
        'image/gif'     => 'gif',
        'image/webp'    => 'webp',
        'image/svg+xml' => 'svg',
    ];

    public function __construct(
        private readonly AssetReferenceService $references,
        private readonly LocalImageService $localImages,
        private readonly RemoteImageService $remoteImages,
    ) {
    }

    public function collect(string $mjml): CollectionResult
    {
        $assets  = [];
        $skipped = [];
        $seen    = [];

        foreach ($this->references->findReferences($mjml) as $reference) {
            $raw = $reference['raw'];
            if (isset($seen[$raw])) {
                continue;
            }
            $seen[$raw] = true;

            $url = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5));

            if (str_starts_with(strtolower($url), 'data:')) {
                continue; // Inline images are already part of the template.
            }
            if (str_contains($url, '{') || str_contains($url, '}')) {
                $skipped[$raw] = 'friendly.emailtotheme.skip.token';
                continue;
            }

            try {
                [$contents, $remote] = $this->read($url);
            } catch (AssetException $e) {
                $skipped[$raw] = $e->getMessage();
                continue;
            }

            $extension = $this->detectExtension($contents, $remote);
            if (null === $extension) {
                $skipped[$raw] = 'friendly.emailtotheme.skip.notimage';
                continue;
            }

            $assets[] = new CollectedAsset($raw, $this->references->fileName($url, $extension), $contents);
        }

        return new CollectionResult($assets, $skipped);
    }

    /**
     * @return array{0: string, 1: bool} the bytes, and whether they were downloaded
     *
     * @throws AssetException
     */
    private function read(string $url): array
    {
        $parts = parse_url($url);
        if (false === $parts) {
            throw new AssetException('friendly.emailtotheme.skip.invalid');
        }

        if ($this->localImages->isLocal($parts)) {
            return [$this->localImages->read((string) ($parts['path'] ?? '')), false];
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new AssetException('friendly.emailtotheme.skip.invalid');
        }

        return [$this->remoteImages->download($url), true];
    }

    /**
     * The file type comes from the bytes, never from the address or the server's headers.
     * SVG can carry scripts, so it is only accepted from this Mautic's own files.
     */
    private function detectExtension(string $contents, bool $remote): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if ('image/svg' === $mime) {
            $mime = 'image/svg+xml';
        }
        if (!is_string($mime) || !isset(self::IMAGE_TYPES[$mime])) {
            return null;
        }
        if ($remote && 'image/svg+xml' === $mime) {
            return null;
        }

        return self::IMAGE_TYPES[$mime];
    }
}
