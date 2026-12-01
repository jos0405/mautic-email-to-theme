<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\DTO;

/**
 * An image found in the email, with its bytes, ready to be written to the theme's assets folder.
 */
final readonly class CollectedAsset
{
    public function __construct(
        public string $url,
        public string $suggestedName,
        public string $contents,
    ) {
    }
}
