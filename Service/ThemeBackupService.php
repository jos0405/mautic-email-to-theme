<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Service;

use MauticPlugin\EmailToThemeBundle\Exception\ThemeWriteException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Zips a theme folder into the backup folder (a plugin setting, see SettingsService::getBackupDir()).
 * The zip holds the "<key>/" folder, so restoring is unzipping it into themes/.
 */
class ThemeBackupService
{
    private readonly Filesystem $filesystem;

    public function __construct(
        private readonly SettingsService $settings,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * @return string path of the zip file
     *
     * @throws ThemeWriteException when no backup could be made; the theme must not be changed then
     */
    public function backup(string $themeDir, string $key): string
    {
        $backupDir = $this->settings->getBackupDir();
        $params    = ['%dir%' => $backupDir];
        if (!class_exists(\ZipArchive::class)) {
            throw new ThemeWriteException('friendly.emailtotheme.error.backup', $params);
        }

        try {
            $this->filesystem->mkdir($backupDir, 0750);
        } catch (\Throwable $e) {
            throw new ThemeWriteException('friendly.emailtotheme.error.backupdir', $params, $e);
        }
        if (!is_writable($backupDir)) {
            throw new ThemeWriteException('friendly.emailtotheme.error.backupdir', $params);
        }

        $path = $backupDir.'/'.$key.'-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.zip';
        $zip  = new \ZipArchive();
        if (true !== $zip->open($path, \ZipArchive::CREATE | \ZipArchive::EXCL)) {
            throw new ThemeWriteException('friendly.emailtotheme.error.backup', $params);
        }

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($themeDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            /** @var \SplFileInfo $file */
            if ($file->isFile() && !$file->isLink()) {
                $zip->addFile($file->getPathname(), $key.'/'.substr($file->getPathname(), strlen($themeDir) + 1));
            }
        }

        if (!$zip->close() || !is_file($path)) {
            throw new ThemeWriteException('friendly.emailtotheme.error.backup', $params);
        }

        return $path;
    }
}
