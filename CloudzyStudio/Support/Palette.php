<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Colour math for the style engine. Pure static helpers with no framework
 * dependencies, so the generator is deterministic and unit-testable outside
 * a PNLCS install.
 *
 * Every helper takes and returns hex colours ("#RRGGBB") unless noted.
 * HSL round-trips are the workhorse: the generator derives surfaces, borders
 * and text from a brand hue by setting lightness/saturation directly, which
 * stays predictable in a way RGB mixing is not.
 */
final class Palette
{
    /**
     * "#RGB" and "#RRGGBB" (with or without #) in, normalised "#rrggbb" out.
     * Null when the input is not a hex colour at all.
     */
    public static function normalize(string $hex): ?string
    {
        $hex = trim($hex);
        if ($hex === '') {
            return null;
        }
        if ($hex[0] === '#') {
            $hex = substr($hex, 1);
        }
        if (preg_match('/^[0-9a-fA-F]{3}$/', $hex) === 1) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (preg_match('/^[0-9a-fA-F]{6}$/', $hex) !== 1) {
            return null;
        }

        return '#'.strtolower($hex);
    }

    /**
     * @return array{int, int, int}
     */
    public static function hexToRgb(string $hex): array
    {
        $hex = self::normalize($hex) ?? '#000000';

        return [
            (int) hexdec(substr($hex, 1, 2)),
            (int) hexdec(substr($hex, 3, 2)),
            (int) hexdec(substr($hex, 5, 2)),
        ];
    }

    /**
     * @param array<int, int> $rgb
     */
    public static function rgbToHex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', max(0, min(255, (int) $rgb[0])), max(0, min(255, (int) $rgb[1])), max(0, min(255, (int) $rgb[2])));
    }

    /**
     * @return array{float, float, float} hue 0-360, saturation 0-100, lightness 0-100
     */
    public static function hexToHsl(string $hex): array
    {
        [$r, $g, $b] = array_map(fn ($v) => $v / 255, self::hexToRgb($hex));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;

        if ($max === $min) {
            return [0.0, 0.0, $l * 100];
        }

        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);

        switch ($max) {
            case $r:
                $h = ($g - $b) / $d + ($g < $b ? 6 : 0);
                break;
            case $g:
                $h = ($b - $r) / $d + 2;
                break;
            default:
                $h = ($r - $g) / $d + 4;
        }
        $h *= 60;

        return [$h, $s * 100, $l * 100];
    }

    /**
     * @param  float  $h  0-360
     * @param  float  $s  0-100
     * @param  float  $l  0-100
     */
    public static function hslToHex(float $h, float $s, float $l): string
    {
        $h = fmod(fmod($h, 360) + 360, 360);
        $s = max(0.0, min(100.0, $s)) / 100;
        $l = max(0.0, min(100.0, $l)) / 100;

        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;

        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0.0],
            $h < 120 => [$x, $c, 0.0],
            $h < 180 => [0.0, $c, $x],
            $h < 240 => [0.0, $x, $c],
            $h < 300 => [$x, 0.0, $c],
            default => [$c, 0.0, $x],
        };

        return self::rgbToHex([
            (int) round(($r + $m) * 255),
            (int) round(($g + $m) * 255),
            (int) round(($b + $m) * 255),
        ]);
    }

    /**
     * Rebuild a hex colour keeping its hue, with saturation and lightness
     * pinned to exact values (0-100). This is how every derived surface,
     * border and text tone is produced.
     */
    public static function tone(string $hex, float $saturation, float $lightness): string
    {
        [$h] = self::hexToHsl(self::normalize($hex) ?? '#000000');

        return self::hslToHex($h, $saturation, $lightness);
    }

    /**
     * The hue of $hex with the saturation and lightness of $base.
     */
    public static function hueFrom(string $hex, string $base): string
    {
        [$h] = self::hexToHsl(self::normalize($hex) ?? '#000000');
        [$_, $s, $l] = self::hexToHsl(self::normalize($base) ?? '#000000');

        return self::hslToHex($h, $s, $l);
    }

    public static function lighten(string $hex, float $percent): string
    {
        [$h, $s, $l] = self::hexToHsl(self::normalize($hex) ?? '#000000');

        return self::hslToHex($h, $s, min(100, $l + $percent));
    }

    public static function darken(string $hex, float $percent): string
    {
        [$h, $s, $l] = self::hexToHsl(self::normalize($hex) ?? '#000000');

        return self::hslToHex($h, $s, max(0, $l - $percent));
    }

    /**
     * Linear mix of two colours; $weight is how much of $b is used (0-1).
     */
    public static function mix(string $a, string $b, float $weight): string
    {
        [$r1, $g1, $b1] = self::hexToRgb($a);
        [$r2, $g2, $b2] = self::hexToRgb($b);
        $w = max(0.0, min(1.0, $weight));

        return self::rgbToHex([
            (int) round($r1 + ($r2 - $r1) * $w),
            (int) round($g1 + ($g2 - $g1) * $w),
            (int) round($b1 + ($b2 - $b1) * $w),
        ]);
    }

    /**
     * "rgba(r, g, b, a)" from a hex and an alpha 0-1, rounded to three
     * decimals so generated tokens stay stable across PHP versions.
     */
    public static function alpha(string $hex, float $a): string
    {
        [$r, $g, $b] = self::hexToRgb($hex);
        $a = max(0.0, min(1.0, $a));

        return sprintf('rgba(%d, %d, %d, %.3f)', $r, $g, $b, $a);
    }

    /**
     * WCAG relative luminance (0-1).
     */
    public static function luminance(string $hex): float
    {
        $channels = array_map(function ($v) {
            $v /= 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, self::hexToRgb($hex));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * WCAG contrast ratio (1-21).
     */
    public static function contrast(string $a, string $b): float
    {
        $l1 = self::luminance($a);
        $l2 = self::luminance($b);
        $lighter = max($l1, $l2);
        $darker = min($l1, $l2);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * First candidate with at least a 4.5:1 ratio on $background, else the
     * candidate with the best ratio. Used for text/label tokens that must
     * stay readable no matter what brand colour the admin picks.
     *
     * @param  array<int, string>  $candidates
     */
    public static function readableOn(string $background, array $candidates): string
    {
        $best = null;
        $bestRatio = 0.0;
        foreach ($candidates as $candidate) {
            $ratio = self::contrast($candidate, $background);
            if ($ratio >= 4.5) {
                return $candidate;
            }
            if ($ratio > $bestRatio) {
                $bestRatio = $ratio;
                $best = $candidate;
            }
        }

        return $best ?? $candidates[0];
    }
}
