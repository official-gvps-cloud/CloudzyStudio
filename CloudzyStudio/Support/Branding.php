<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Branding sanitiser: four fields an admin may fill, everything else falls
 * back to PNLCS's own company name and logo in the theme. Logo values are
 * either an https URL or a path under the branding upload folder.
 */
final class Branding
{
    /** Where the Brand controller stores uploaded logos. */
    public const UPLOAD_DIR = 'branding/cloudzy';

    public const DIR = self::UPLOAD_DIR;

    /**
     * Keep only the four known fields, clean text, and accept logo values
     * that are either an https URL or a path inside the upload folder.
     *
     * @param  array<string, mixed>  $raw
     * @return array{name: string, mark: string, tagline: string, logo: string}
     */
    public static function sanitize(array $raw): array
    {
        $text = function ($value, int $max): string {
            if (! is_scalar($value)) {
                return '';
            }
            $value = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

            return mb_substr($value, 0, $max);
        };

        $name = $text($raw['name'] ?? '', 80);
        $mark = $text($raw['mark'] ?? '', 2);
        $tagline = $text($raw['tagline'] ?? '', 120);
        $logo = trim((string) ($raw['logo'] ?? ''));
        if (preg_match('#^https://#i', $logo) !== 1) {
            // Store upload paths normalised (no leading slash), or nothing.
            // Remote logos must be https: assetUrl() only passes https through,
            // so an http:// value would otherwise be stored but never render.
            $logo = self::safeStoredPath($logo);
        }

        return ['name' => $name, 'mark' => $mark, 'tagline' => $tagline, 'logo' => $logo];
    }

    /**
     * @return array{name: string, mark: string, tagline: string, logo: string}
     */
    public static function defaults(): array
    {
        return ['name' => '', 'mark' => '', 'tagline' => '', 'logo' => ''];
    }

    /**
     * A stored logo path is only honoured inside the upload folder, so a
     * tampered settings row cannot point at arbitrary files.
     */
    public static function safeStoredPath(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        $segments = explode('/', $path);
        if (in_array('.', $segments, true) || in_array('..', $segments, true)) {
            return '';
        }

        return str_starts_with($path, self::UPLOAD_DIR.'/') ? $path : '';
    }

    /**
     * Public URL for a stored logo value: only https passes through (http
     * would be mixed content on HTTPS pages and a remote-tracking surface),
     * a safe stored path becomes an asset URL, anything else is empty.
     */
    public static function assetUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('#^https://#i', $value) === 1) {
            return $value;
        }
        $path = self::safeStoredPath($value);

        return $path !== '' ? asset($path) : '';
    }
}
