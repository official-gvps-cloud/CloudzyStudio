<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * The theme-wide decorative background setting.
 *
 * A single choice applied to the whole client area (page + auth shells),
 * separate from per-section decorations: it lives in its own addon_settings
 * row (not a style input and never a --theme-* token), and its values are
 * rendered purely as CSS classes shipped with the theme. Nothing an admin
 * types can become CSS.
 *
 * The visual language is our own: soft gradients, blurred orbs, hairline
 * grids and noise textures composed from the brand colours the style engine
 * already derived. No third-party theme assets are copied.
 */
final class Decoration
{
    /**
     * The choices, in the order the Style screen shows them.
     *
     * default = preserve legacy theme behavior (auth aurora, flat client
     * background); none = strictly flat backgrounds across all page types.
     */
    /** The eleven options exposed by the Style Builder. */
    public const CHOICES = ['default', 'none', 'contour', 'aurora', 'mesh', 'orbs', 'grid', 'glow', 'noise', 'waves', 'blobs'];

    /** `swirl` remains accepted for settings saved by earlier addon builds. */
    public const VALUES = ['default', 'none', 'contour', 'swirl', 'aurora', 'mesh', 'orbs', 'grid', 'glow', 'noise', 'waves', 'blobs'];

    public const LABELS = [
        'default' => 'Default',
        'none' => 'None',
        'contour' => 'Contour/Swirl',
        'swirl' => 'Contour/Swirl',
        'aurora' => 'Aurora',
        'mesh' => 'Mesh',
        'orbs' => 'Orbs',
        'grid' => 'Grid',
        'glow' => 'Glow',
        'noise' => 'Noise',
        'waves' => 'Waves',
        'blobs' => 'Corner blobs',
    ];

    public static function sanitize(mixed $value): string
    {
        return is_string($value) && in_array($value, self::VALUES, true) ? $value : 'default';
    }

    /**
     * The settings-row shape.
     *
     * @param  array<string, mixed>  $row
     * @return array{schema: int, decoration: string}
     */
    public static function resolve(array $row): array
    {
        return [
            'schema' => Settings::SCHEMA,
            'decoration' => self::sanitize($row['decoration'] ?? 'default'),
        ];
    }
}
