<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Service;

/**
 * Finds image references in MJML and makes safe file names for them.
 */
class AssetReferenceService
{
    /**
     * Attribute values that point at images, and CSS url(...) values.
     * Each match exposes the address in exactly one of the groups v1..v5.
     */
    private const REFERENCE_PATTERN = '/\b(?:src|background-url|background)\s*=\s*(?:"(?<v1>[^"]*)"|\'(?<v2>[^\']*)\')'
        .'|url\(\s*(?:"(?<v3>[^"]*)"|\'(?<v4>[^\']*)\'|(?<v5>[^)\'"\s]+))\s*\)/i';

    /**
     * Every image reference in the document, in order, with its byte offset and the text as written.
     *
     * @return list<array{offset: int, raw: string}>
     */
    public function findReferences(string $mjml): array
    {
        if (false === preg_match_all(self::REFERENCE_PATTERN, $mjml, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)) {
            return [];
        }

        $references = [];
        foreach ($matches as $match) {
            foreach (['v1', 'v2', 'v3', 'v4', 'v5'] as $group) {
                if (isset($match[$group][0]) && '' !== trim($match[$group][0])) {
                    $references[] = ['offset' => $match[$group][1], 'raw' => $match[$group][0]];
                    break;
                }
            }
        }

        return $references;
    }

    /**
     * A safe file name for the assets folder, based on the address's last path segment.
     */
    public function fileName(string $url, string $extension): string
    {
        $base = pathinfo(rawurldecode((string) parse_url($url, PHP_URL_PATH)), PATHINFO_FILENAME);
        $base = strtolower((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $base));
        $base = trim(substr($base, 0, 60), '-_');

        return ('' === $base ? 'image' : $base).'.'.$extension;
    }
}
