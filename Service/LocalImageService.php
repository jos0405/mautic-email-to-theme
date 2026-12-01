<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Service;

use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\PathsHelper;
use MauticPlugin\EmailToThemeBundle\Exception\AssetException;

/**
 * Reads images stored on this Mautic, from the media and themes folders only.
 *
 * The folders come from PathsHelper, which resolves them from Mautic's paths config and the
 * local_root parameter, so this works whether the web root is the project root or a docroot/ folder.
 */
class LocalImageService
{
    public function __construct(
        private readonly CoreParametersHelper $parameters,
        private readonly PathsHelper $pathsHelper,
        private readonly SettingsService $settings,
    ) {
    }

    /**
     * Whether the address points at this Mautic: a path ("/media/x.png") or the site's own host.
     *
     * @param array<string, int|string> $parts result of parse_url()
     */
    public function isLocal(array $parts): bool
    {
        if (empty($parts['host'])) {
            // Scheme-relative addresses ("//cdn.test/x.png") have a host, so this is a path on this site.
            return isset($parts['path']) && str_starts_with((string) $parts['path'], '/');
        }

        $site = parse_url((string) $this->parameters->get('site_url', ''));

        return is_array($site) && !empty($site['host'])
            && 0 === strcasecmp((string) $site['host'], (string) $parts['host'])
            && (int) ($site['port'] ?? 0) === (int) ($parts['port'] ?? 0);
    }

    /**
     * @param string $path URL path, e.g. "/media/images/logo.png" (with the site's base path, if any)
     *
     * @throws AssetException
     */
    public function read(string $path): string
    {
        $path = '/'.ltrim($this->withoutBasePath(rawurldecode($path)), '/');

        foreach ($this->roots() as $urlPrefix => $dir) {
            if (!str_starts_with($path, $urlPrefix.'/')) {
                continue;
            }

            $root = realpath($dir);
            $file = false === $root ? false : realpath($root.'/'.substr($path, strlen($urlPrefix) + 1));
            if (false === $file || !is_file($file)) {
                throw new AssetException('friendly.emailtotheme.skip.notfound');
            }
            if (!str_starts_with($file, $root.'/')) {
                throw new AssetException('friendly.emailtotheme.skip.outside');
            }
            if (filesize($file) > $this->settings->getMaxImageBytes()) {
                throw new AssetException('friendly.emailtotheme.skip.toolarge');
            }

            $contents = file_get_contents($file);
            if (false === $contents) {
                throw new AssetException('friendly.emailtotheme.skip.notfound');
            }

            return $contents;
        }

        throw new AssetException('friendly.emailtotheme.skip.outside');
    }

    /**
     * URL prefix => absolute folder, e.g. "/media" => "/var/www/html/docroot/media".
     *
     * @return array<string, string>
     */
    private function roots(): array
    {
        $roots = [];
        foreach (['media', 'themes'] as $name) {
            $relative = trim((string) $this->pathsHelper->getSystemPath($name), '/');
            if ('' !== $relative) {
                $roots['/'.$relative] = rtrim((string) $this->pathsHelper->getSystemPath($name, true), '/');
            }
        }

        return $roots;
    }

    private function withoutBasePath(string $path): string
    {
        $site     = parse_url((string) $this->parameters->get('site_url', ''));
        $basePath = rtrim(is_array($site) ? (string) ($site['path'] ?? '') : '', '/');

        return '' !== $basePath && str_starts_with($path, $basePath.'/') ? substr($path, strlen($basePath)) : $path;
    }
}
