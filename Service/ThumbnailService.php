<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Service;

use MauticPlugin\EmailToThemeBundle\Exception\ThemeWriteException;

/**
 * Converts an uploaded picture to the theme picker's thumbnail: PNG (the only format the
 * picker reads), scaled down to the picker's width.
 */
class ThumbnailService
{
    public const MAX_WIDTH = 600;

    /**
     * @throws ThemeWriteException
     */
    public function toPng(string $path): string
    {
        $contents = @file_get_contents($path);
        $image    = false !== $contents && function_exists('imagecreatefromstring') ? @imagecreatefromstring($contents) : false;
        if (false === $image) {
            throw new ThemeWriteException('friendly.emailtotheme.error.thumbnail');
        }

        $width  = imagesx($image);
        $height = imagesy($image);
        if ($width > self::MAX_WIDTH) {
            $scaled = imagescale($image, self::MAX_WIDTH, max(1, (int) round($height * self::MAX_WIDTH / $width)));
            if (false !== $scaled) {
                $image = $scaled;
            }
        }
        imagesavealpha($image, true);

        ob_start();
        imagepng($image, null, 9);

        return (string) ob_get_clean();
    }
}
