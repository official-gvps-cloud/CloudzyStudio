<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Scroll-reveal motion presets for page sections and widgets.
 *
 * The document only stores a preset name; the theme renders it as a
 * data-czw-motion attribute and website-motion.js (IntersectionObserver)
 * adds .is-in when the element scrolls into view. With
 * prefers-reduced-motion the elements start visible.
 */
final class Motion
{
    /** @var array<int, string> */
    public const MOTIONS = ['none', 'fade', 'rise', 'zoom', 'slide-left', 'slide-right', 'stagger'];

    /** Human labels for the builder chips. */
    public const LABELS = [
        'none' => 'None',
        'fade' => 'Fade',
        'rise' => 'Rise',
        'zoom' => 'Zoom',
        'slide-left' => 'Slide left',
        'slide-right' => 'Slide right',
        'stagger' => 'Stagger',
    ];

    public static function sanitize(mixed $value): string
    {
        $value = (string) $value;

        return in_array($value, self::MOTIONS, true) ? $value : 'none';
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::MOTIONS as $motion) {
            $out[] = [$motion, self::LABELS[$motion]];
        }

        return $out;
    }
}
