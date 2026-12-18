<?php

namespace Modules\Addons\CloudzyStudio\Support;

/** Validates an explicitly configured newsletter form action before rendering it. */
final class NewsletterEndpoint
{
    public static function resolve(mixed $configured, string $origin): ?string
    {
        if (! is_string($configured)) {
            return null;
        }

        $configured = trim($configured);
        if ($configured === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $configured)) {
            return null;
        }

        $parts = parse_url($configured);
        if ($parts === false || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (str_starts_with($configured, '/')) {
            return str_starts_with($configured, '//') || empty($parts['path']) ? null : $configured;
        }

        if (! filter_var($configured, FILTER_VALIDATE_URL) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme === 'https') {
            return $configured;
        }

        return $scheme === 'http' && self::sameOrigin($configured, $origin) ? $configured : null;
    }

    public static function sameOrigin(string $url, string $origin): bool
    {
        if (str_starts_with($url, '/')) {
            $parts = parse_url($url);

            return ! str_starts_with($url, '//')
                && ! preg_match('/[\x00-\x20\x7f\\\\]/', $url)
                && $parts !== false
                && ! empty($parts['path'])
                && ! isset($parts['query'])
                && ! isset($parts['fragment']);
        }

        $urlParts = parse_url($url);
        $originParts = parse_url($origin);
        if ($urlParts === false || $originParts === false || empty($urlParts['host']) || empty($originParts['host'])) {
            return false;
        }

        $urlScheme = strtolower((string) ($urlParts['scheme'] ?? ''));
        $originScheme = strtolower((string) ($originParts['scheme'] ?? ''));
        if (! in_array($urlScheme, ['http', 'https'], true) || $urlScheme !== $originScheme) {
            return false;
        }

        return strtolower((string) $urlParts['host']) === strtolower((string) $originParts['host'])
            && self::port($urlParts, $urlScheme) === self::port($originParts, $originScheme);
    }

    private static function port(array $parts, string $scheme): int
    {
        return (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
    }
}
