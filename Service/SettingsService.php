<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Service;

use Mautic\IntegrationsBundle\Helper\IntegrationsHelper;
use MauticPlugin\EmailToThemeBundle\Integration\EmailToThemeIntegration;
use Symfony\Component\Filesystem\Path;

/**
 * Reads the plugin's settings from the integration (Settings > Plugins > Email to Theme > Features).
 *
 * Never throws: a missing row or an invalid value gives the default.
 */
class SettingsService
{
    public const MAX_IMAGE_SIZE = 'max_image_size';
    public const FETCH_REMOTE   = 'fetch_remote';
    public const BACKUP_DIR     = 'backup_dir';

    public const DEFAULT_MAX_IMAGE_SIZE = 5;
    public const DEFAULT_FETCH_REMOTE   = true;
    public const DEFAULT_BACKUP_DIR     = '/var/www/html/mautic/var/email-to-theme-backups';

    public function __construct(
        private readonly IntegrationsHelper $integrationsHelper,
    ) {
    }

    /**
     * Whether an admin has published the integration. The plugin does nothing until then.
     */
    public function isEnabled(): bool
    {
        try {
            return (bool) $this->integrationsHelper->getIntegration(EmailToThemeIntegration::NAME)
                ->getIntegrationConfiguration()
                ->getIsPublished();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Largest image, in bytes, copied into a theme's assets folder.
     */
    public function getMaxImageBytes(): int
    {
        $megabytes = $this->getSettings()[self::MAX_IMAGE_SIZE] ?? null;
        $megabytes = is_numeric($megabytes) && (int) $megabytes > 0 ? (int) $megabytes : self::DEFAULT_MAX_IMAGE_SIZE;

        return $megabytes * 1024 * 1024;
    }

    /**
     * Whether images that are not stored on this Mautic may be downloaded (public addresses only).
     */
    public function canFetchRemote(): bool
    {
        $value = $this->getSettings()[self::FETCH_REMOTE] ?? null;

        return null === $value || '' === $value ? self::DEFAULT_FETCH_REMOTE : (bool) $value;
    }

    /**
     * Absolute folder for theme backups. The setting must be an absolute path; an empty or
     * relative value gives the default.
     */
    public function getBackupDir(): string
    {
        $dir = trim((string) ($this->getSettings()[self::BACKUP_DIR] ?? ''));

        return '' !== $dir && Path::isAbsolute($dir) ? rtrim(Path::canonicalize($dir), '/') : $this->getDefaultBackupDir();
    }

    /**
     * Absolute default backup folder.
     */
    public function getDefaultBackupDir(): string
    {
        return self::DEFAULT_BACKUP_DIR;
    }

    /**
     * @return array<string, mixed>
     */
    private function getSettings(): array
    {
        try {
            $settings = $this->integrationsHelper->getIntegration(EmailToThemeIntegration::NAME)
                ->getIntegrationConfiguration()
                ->getFeatureSettings()['integration'] ?? [];

            return is_array($settings) ? $settings : [];
        } catch (\Throwable) {
            return [];
        }
    }
}
