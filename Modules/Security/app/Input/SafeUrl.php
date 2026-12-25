<?php

declare(strict_types=1);

namespace Modules\Security\Input;

class SafeUrl
{
    public static function resolve(?string $url): string
    {
        $url = trim(html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $decoded = rawurldecode($url);

        return self::isAllowed($url, $decoded) ? $url : '#';
    }

    private static function isAllowed(string $url, string $decoded): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $decoded) || str_starts_with($url, '//')) {
            return false;
        }

        $scheme = parse_url($decoded, PHP_URL_SCHEME);

        return $scheme === null || in_array(strtolower((string) $scheme), ['https', 'http', 'mailto', 'tel'], true);
    }
}
