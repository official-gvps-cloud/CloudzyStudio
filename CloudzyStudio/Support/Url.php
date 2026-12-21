<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * The single hardened http(s) URL policy for the Studio builder: scheme
 * allowlist, authority checks, IDNA-normalised hosts and conservative
 * fallbacks when ext-intl (or normalisation helpers) are unavailable. Both
 * Settings and Page delegate here so promo, footer and widget URLs accept
 * and reject exactly the same inputs.
 */
final class Url
{
    /**
     * Validate an absolute http(s) URL while accepting Unicode/IDN hosts and
     * Unicode or literal spaces in the path. The scheme is allow-listed and
     * the host is IDNA-normalised, so whitespace or separators cannot hide a
     * different destination in the authority.
     *
     * IDNA uses ext-intl's idn_to_ascii() when present; otherwise a
     * conservative pure-PHP Punycode/UTS46 fallback is used. The
     * $forceFallback flag exists only for tests to exercise that fallback on
     * any host.
     */
    public static function isSafeHttpUrl(string $url, ?bool $forceFallback = null): bool
    {
        if (preg_match('#^https?://#i', $url) !== 1) {
            return false;
        }
        try {
            $parts = parse_url($url);
        } catch (\Throwable) {
            return false;
        }
        if (! is_array($parts) || ! isset($parts['host']) || ! is_string($parts['host']) || $parts['host'] === '') {
            return false;
        }
        $host = $parts['host'];
        if (str_contains($host, '\\') || preg_match('~[\s\p{Cc}/]~u', $host) !== 0) {
            return false;
        }
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }
        if ($forceFallback !== true && function_exists('idn_to_ascii')) {
            try {
                $ascii = idn_to_ascii(
                    $host,
                    defined('IDNA_DEFAULT') ? IDNA_DEFAULT : 0,
                    defined('INTL_IDNA_VARIANT_UTS46') ? INTL_IDNA_VARIANT_UTS46 : 1
                );
            } catch (\Throwable) {
                $ascii = false;
            }
            if (! is_string($ascii) || $ascii === '') {
                return false;
            }

            return filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
        }

        return self::isSafeUnicodeHostname($host) !== null;
    }

    /**
     * Normalise a bare host to its ASCII (A-label) form, or return null when
     * it is not a safe host. Used by tests to assert the exact Punycode
     * output of the fallback; isSafeHttpUrl() applies the same rules to the
     * authority of a full URL.
     */
    public static function asciiHost(string $host, ?bool $forceFallback = null): ?string
    {
        if ($host === '' || str_contains($host, '\\') || preg_match('~[\s\p{Cc}/]~u', $host) !== 0) {
            return null;
        }
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
                ? strtolower($host)
                : null;
        }
        if ($forceFallback !== true && function_exists('idn_to_ascii')) {
            try {
                $ascii = idn_to_ascii(
                    $host,
                    defined('IDNA_DEFAULT') ? IDNA_DEFAULT : 0,
                    defined('INTL_IDNA_VARIANT_UTS46') ? INTL_IDNA_VARIANT_UTS46 : 1
                );
            } catch (\Throwable) {
                $ascii = false;
            }
            if (! is_string($ascii) || $ascii === '') {
                return null;
            }

            return filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
                ? $ascii
                : null;
        }

        return self::isSafeUnicodeHostname($host);
    }

    /**
     * Conservative hostname fallback when ext-intl is unavailable. Lowercase
     * mapping, width/dot folding for common ranges and RFC 3492 Punycode
     * encoding are applied, with the standard 253-byte hostname and 63-byte
     * label limits. Fails closed on any input whose correct handling would
     * require unavailable Unicode normalisation, bidi or context rules, and
     * on any internal processing failure.
     */
    private static function isSafeUnicodeHostname(string $host): ?string
    {
        try {
            $points = self::utf8CodePoints($host);
            if ($points === false) {
                return null;
            }
            $points = self::foldWidthAndDots($points);
            if ($points === []) {
                return null;
            }
            // One trailing dot is tolerated (as in the ASCII domain rules).
            if (end($points) === 0x2E) {
                array_pop($points);
            }
            if ($points === []) {
                return null;
            }
            $labels = self::splitLabels($points);
            if ($labels === false) {
                return null;
            }
            $asciiLabels = [];
            foreach ($labels as $label) {
                $ascii = self::encodeLabel($label);
                if ($ascii === null) {
                    return null;
                }
                $asciiLabels[] = $ascii;
            }
            $asciiHost = implode('.', $asciiLabels);

            return strlen($asciiHost) <= 253 ? $asciiHost : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Validate one dot-separated label and return its ASCII form: the label
     * itself when it is pure ASCII, otherwise "xn--" plus its Punycode
     * encoding. Returns null for labels that are empty, overlong (>63 bytes
     * after encoding), structurally invalid, or that contain characters
     * whose correct IDNA handling needs normalisation/bidi/context rules we
     * cannot apply here.
     */
    private static function encodeLabel(array $points): ?string
    {
        if ($points === []) {
            return null;
        }
        $label = self::codepointsToString($points);
        $lower = function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : strtolower($label);
        $lowerPoints = self::utf8CodePoints($lower);
        if ($lowerPoints === false) {
            return null;
        }
        if (preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?$/u', $lower) !== 1) {
            return null;
        }
        $unsafe = '/\p{M}|[\x{200C}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{061C}\x{FEFF}]'
            .'|[\p{Arabic}\p{Hebrew}\p{Syriac}\p{Thaana}\p{Nko}\p{Adlam}\p{Mandaic}'
            .'\p{Samaritan}\p{Phoenician}\p{Imperial_Aramaic}\p{Old_South_Arabian}'
            .'\p{Inscriptional_Parthian}\p{Inscriptional_Pahlavi}\p{Psalter_Pahlavi}'
            .'\p{Lydian}\p{Manichaean}\p{Avestan}]/u';
        if (preg_match($unsafe, $lower) === 1) {
            return null;
        }
        $allAscii = true;
        foreach ($lowerPoints as $cp) {
            if ($cp > 0x7F) {
                $allAscii = false;
                break;
            }
        }
        if ($allAscii) {
            // An already-encoded A-label must decode and re-encode to itself,
            // so a lookalike label that merely resembles Punycode is rejected
            // the same way ext-intl would reject it.
            if (str_starts_with($lower, 'xn--')) {
                $decoded = self::punycodeDecode(substr($lower, 4));
                if ($decoded === null || self::punycodeEncode($decoded) !== substr($lower, 4)) {
                    return null;
                }
            }

            return strlen($lower) <= 63 ? $lower : null;
        }
        $encoded = self::punycodeEncode($lowerPoints);
        if ($encoded === '') {
            return null;
        }
        $ascii = 'xn--'.$encoded;

        return strlen($ascii) <= 63 ? $ascii : null;
    }

    /**
     * RFC 3492 Punycode decoding of an encoded label (the part after
     * "xn--"). Strict and fail-closed: a malformed sequence, an out-of-range
     * code point, a basic-only result, or a decoded label containing
     * characters IDNA would disallow (controls, symbols, combining marks)
     * returns null rather than a guess.
     *
     * @return array<int, int>|null
     */
    private static function punycodeDecode(string $input): ?array
    {
        $base = 36;
        $tMin = 1;
        $tMax = 26;
        $initialN = 128;
        $maxCodePoint = 0x10FFFF;

        $output = [];
        $in = 0;
        $delim = strrpos($input, '-');
        if ($delim !== false) {
            $basic = substr($input, 0, $delim);
            for ($j = 0, $len = strlen($basic); $j < $len; $j++) {
                $code = ord($basic[$j]);
                if ($code >= 0x80) {
                    return null;
                }
                $output[] = $code;
            }
            $in = $delim + 1;
        }

        $n = $initialN;
        $i = 0;
        $bias = 72;
        $length = strlen($input);
        while ($in < $length) {
            $oldI = $i;
            $w = 1;
            for ($k = $base; ; $k += $base) {
                if ($in >= $length) {
                    return null;
                }
                $digit = self::decodePunycodeDigit($input[$in]);
                $in++;
                if ($digit === null) {
                    return null;
                }
                if ($digit > 0 && $w > PHP_INT_MAX / $digit) {
                    return null;
                }
                $i += $digit * $w;
                $t = $k <= $bias ? $tMin : ($k >= $bias + $tMax ? $tMax : $k - $bias);
                if ($digit < $t) {
                    break;
                }
                $w *= $base - $t;
            }
            $begin = count($output) + 1;
            $bias = self::adaptPunycode($i - $oldI, $begin, $oldI === 0, 700, 38, $base, $tMin, $tMax);
            $n += intdiv($i, $begin);
            $i %= $begin;
            // Basic code points are a decoder failure, and so are C1 controls,
            // surrogates and anything beyond the Unicode range (the control
            // check also implements IDNA's disallowed-character rules for
            // decoded labels at the conservative level this fallback works at).
            if ($n < $initialN || $n > $maxCodePoint || ($n >= 0xD800 && $n <= 0xDFFF)) {
                return null;
            }
            array_splice($output, (int) $i, 0, [$n]);
            $i++;
        }

        $hasExtended = false;
        foreach ($output as $code) {
            if ($code >= $initialN) {
                $hasExtended = true;
                break;
            }
        }
        if (! $hasExtended) {
            return null;
        }

        // IDNA would disallow characters outside letters, numbers and the
        // interior hyphen in a decoded label; reject them rather than accept
        // controls, symbols or combining marks this fallback cannot validate.
        $decoded = self::codepointsToString($output);
        if (preg_match('/^[\\p{L}\\p{N}-]+$/u', $decoded) !== 1) {
            return null;
        }

        return $output;
    }

    /**
     * The Punycode digit value of one ASCII character, or null when it is
     * not one (a-z/A-Z are 0-25, 0-9 are 26-35).
     */
    private static function decodePunycodeDigit(string $char): ?int
    {
        $code = ord($char);
        if ($code >= 97 && $code <= 122) {
            return $code - 97;
        }
        if ($code >= 65 && $code <= 90) {
            return $code - 65;
        }
        if ($code >= 48 && $code <= 57) {
            return $code - 48 + 26;
        }

        return null;
    }

    /**
     * RFC 3492 Punycode encoding of a label's Unicode code points.
     */
    private static function punycodeEncode(array $points): string
    {
        $base = 36;
        $tMin = 1;
        $tMax = 26;
        $skew = 38;
        $damp = 700;
        $initialBias = 72;
        $initialN = 128;

        $output = '';
        $basic = 0;
        foreach ($points as $cp) {
            if ($cp < 0x80) {
                $output .= chr($cp);
                $basic++;
            }
        }
        if ($basic > 0) {
            $output .= '-';
        }
        $handled = $basic;
        $delta = 0;
        $bias = $initialBias;
        $n = $initialN;
        $inputLength = count($points);

        while ($handled < $inputLength) {
            $minimum = PHP_INT_MAX;
            foreach ($points as $cp) {
                if ($cp >= $n && $cp < $minimum) {
                    $minimum = $cp;
                }
            }
            $delta += ($minimum - $n) * ($handled + 1);
            $n = $minimum;
            foreach ($points as $cp) {
                if ($cp < $n) {
                    $delta++;
                } elseif ($cp === $n) {
                    $q = $delta;
                    for ($k = $base; ; $k += $base) {
                        $t = $k <= $bias ? $tMin : ($k >= $bias + $tMax ? $tMax : $k - $bias);
                        if ($q < $t) {
                            break;
                        }
                        $output .= self::encodeDigit($t + (($q - $t) % ($base - $t)));
                        $q = intdiv($q - $t, $base - $t);
                    }
                    $output .= self::encodeDigit($q);
                    $bias = self::adaptPunycode($delta, $handled + 1, $handled === $basic, $damp, $skew, $base, $tMin, $tMax);
                    $delta = 0;
                    $handled++;
                }
            }
            $delta++;
            $n++;
        }

        return $output;
    }

    /**
     * RFC 3492 digit encoder: 0-25 -> a-z, 26-35 -> 0-9.
     */
    private static function encodeDigit(int $digit): string
    {
        return chr($digit < 26 ? $digit + 97 : $digit + 22);
    }

    /**
     * RFC 3492 bias adaptation.
     */
    private static function adaptPunycode(int $delta, int $numPoints, bool $firstTime, int $damp, int $skew, int $base, int $tMin, int $tMax): int
    {
        $delta = $firstTime ? intdiv($delta, $damp) : intdiv($delta, 2);
        $delta += intdiv($delta, $numPoints);
        $k = 0;
        while ($delta > intdiv(($base - $tMin) * $tMax, 2)) {
            $delta = intdiv($delta, $base - $tMin);
            $k += $base;
        }

        return $k + intdiv(($base - $tMin + 1) * $delta, $delta + $skew);
    }

    /**
     * Decode a UTF-8 string into code points, or false on invalid input.
     *
     * @return array<int, int>|false
     */
    private static function utf8CodePoints(string $label): array|false
    {
        $points = [];
        $length = strlen($label);
        $i = 0;
        while ($i < $length) {
            $byte = ord($label[$i]);
            if ($byte < 0x80) {
                $points[] = $byte;
                $i++;
            } elseif (($byte & 0xE0) === 0xC0) {
                if ($i + 1 >= $length) {
                    return false;
                }
                $b1 = ord($label[$i + 1]);
                if (($b1 & 0xC0) !== 0x80) {
                    return false;
                }
                $cp = (($byte & 0x1F) << 6) | ($b1 & 0x3F);
                if ($cp < 0x80) {
                    return false;
                }
                $points[] = $cp;
                $i += 2;
            } elseif (($byte & 0xF0) === 0xE0) {
                if ($i + 2 >= $length) {
                    return false;
                }
                $b1 = ord($label[$i + 1]);
                $b2 = ord($label[$i + 2]);
                if (($b1 & 0xC0) !== 0x80 || ($b2 & 0xC0) !== 0x80) {
                    return false;
                }
                $cp = (($byte & 0x0F) << 12) | (($b1 & 0x3F) << 6) | ($b2 & 0x3F);
                if ($cp < 0x800) {
                    return false;
                }
                $points[] = $cp;
                $i += 3;
            } elseif (($byte & 0xF8) === 0xF0) {
                if ($i + 3 >= $length) {
                    return false;
                }
                $b1 = ord($label[$i + 1]);
                $b2 = ord($label[$i + 2]);
                $b3 = ord($label[$i + 3]);
                if (($b1 & 0xC0) !== 0x80 || ($b2 & 0xC0) !== 0x80 || ($b3 & 0xC0) !== 0x80) {
                    return false;
                }
                $cp = (($byte & 0x07) << 18) | (($b1 & 0x3F) << 12) | (($b2 & 0x3F) << 6) | ($b3 & 0x3F);
                if ($cp < 0x10000 || $cp > 0x10FFFF) {
                    return false;
                }
                $points[] = $cp;
                $i += 4;
            } else {
                return false;
            }
        }

        return $points;
    }

    /**
     * Basic UTS46 width/dot folding for common ranges: fullwidth ASCII maps
     * to ASCII, ideographic spaces to spaces, and U+3002 / U+FF0E /
     * U+FF61 map to the ASCII dot.
     */
    private static function foldWidthAndDots(array $points): array
    {
        $out = [];
        foreach ($points as $cp) {
            if ($cp === 0x3002 || $cp === 0xFF0E || $cp === 0xFF61) {
                $out[] = 0x2E;
            } elseif ($cp >= 0xFF01 && $cp <= 0xFF5E) {
                $out[] = $cp - 0xFEE0;
            } elseif ($cp === 0x3000) {
                $out[] = 0x20;
            } else {
                $out[] = $cp;
            }
        }

        return $out;
    }

    /**
     * Split code points on the folded ASCII dot; returns false on an empty
     * label (leading, trailing or repeated dots).
     *
     * @return array<int, array<int, int>>|false
     */
    private static function splitLabels(array $points): array|false
    {
        $labels = [];
        $current = [];
        foreach ($points as $cp) {
            if ($cp === 0x2E) {
                if ($current === []) {
                    return false;
                }
                $labels[] = $current;
                $current = [];
            } else {
                $current[] = $cp;
            }
        }
        if ($current === []) {
            return false;
        }
        $labels[] = $current;

        return $labels;
    }

    /**
     * @param  array<int, int>  $points
     */
    private static function codepointsToString(array $points): string
    {
        $out = '';
        foreach ($points as $cp) {
            if ($cp < 0x80) {
                $out .= chr($cp);
            } elseif ($cp < 0x800) {
                $out .= chr(0xC0 | ($cp >> 6)).chr(0x80 | ($cp & 0x3F));
            } elseif ($cp < 0x10000) {
                $out .= chr(0xE0 | ($cp >> 12)).chr(0x80 | (($cp >> 6) & 0x3F)).chr(0x80 | ($cp & 0x3F));
            } else {
                $out .= chr(0xF0 | ($cp >> 18)).chr(0x80 | (($cp >> 12) & 0x3F))
                    .chr(0x80 | (($cp >> 6) & 0x3F)).chr(0x80 | ($cp & 0x3F));
            }
        }

        return $out;
    }
}
