<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\DTO;

/**
 * Images that could be copied, and the addresses that were left as they are (with the reason).
 */
final readonly class CollectionResult
{
    /**
     * @param list<CollectedAsset>  $assets
     * @param array<string, string> $skipped url => translation key of the reason
     */
    public function __construct(
        public array $assets,
        public array $skipped,
    ) {
    }
}
