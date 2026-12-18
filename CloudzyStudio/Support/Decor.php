<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Decorative background presets for page sections and the client area.
 *
 * Every decoration is a pure CSS layer (::before with gradients / masks),
 * so nothing is fetched and nothing the admin picks can inject CSS:
 * only whitelisted names are stored and printed as modifier classes.
 * `contour` is the old Stratosphere ring pattern restored.
 */
final class Decor
{
    /** @var array<int, string> */
    public const DECORS = ['none', 'contour', 'orbs', 'grid', 'glow', 'noise'];

    public const LABELS = [
        'none' => 'None',
        'contour' => 'Contour rings',
        'orbs' => 'Soft orbs',
        'grid' => 'Hairline grid',
        'glow' => 'Brand glow',
        'noise' => 'Subtle noise',
    ];

    public static function sanitize(mixed $value): string
    {
        $value = (string) $value;

        return in_array($value, self::DECORS, true) ? $value : 'none';
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::DECORS as $decor) {
            $out[] = [$decor, self::LABELS[$decor]];
        }

        return $out;
    }
}
