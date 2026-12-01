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

    /**
     * Env variable (.env.local) that allows changing the backup folder. Not defined, or anything
     * other than true/1/yes/on, means the default folder is used and the field is read-only.
     */
    public const ENV_ALLOW_BACKUP_DIR_CHANGE = 'MAUTIC_EMAILTOTHEME_ALLOW_BACKUP_DIR_CHANGE';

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
     * Whether this instance may change the backup folder (ENV_ALLOW_BACKUP_DIR_CHANGE).
     * Read on each request, so no cache clear is needed after changing it.
     */
    public function canChangeBackupDir(): bool
    {
        return filter_var($_ENV[self::ENV_ALLOW_BACKUP_DIR_CHANGE] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Absolute folder for theme backups. The stored setting is used only while canChangeBackupDir()
     * and only if it is an absolute path; otherwise this gives the default.
     */
    public function getBackupDir(): string
    {
        if (!$this->canChangeBackupDir()) {
            return $this->getDefaultBackupDir();
        }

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
