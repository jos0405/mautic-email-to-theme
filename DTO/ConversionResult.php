<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\DTO;

/**
 * What was written: shown to the user as flash messages after saving.
 */
final readonly class ConversionResult
{
    /**
     * @param array<string, string> $skipped image address => translation key of the reason
     */
    public function __construct(
        public string $key,
        public string $name,
        public bool $created,
        public int $copiedImages,
        public array $skipped,
        public ?string $backupPath,
    ) {
    }
}
