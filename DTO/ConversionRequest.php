<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\DTO;

/**
 * What the user asked for: a new theme (NewThemeType) or an update of an existing one (UpdateThemeType).
 * The mode comes from the route, never from the submitted form.
 */
final readonly class ConversionRequest
{
    public const MODE_NEW    = 'new';
    public const MODE_UPDATE = 'update';

    public function __construct(
        public string $mode,
        public string $name,
        public ?string $targetKey,
        public ?string $thumbnailPath,
        public int $emailId,
        public string $emailName,
    ) {
    }
}
