<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * The Cloudzy design engine.
 *
 * An admin picks a handful of brand inputs (primary/secondary/accent
 * colours, a neutral base, fonts, radius base, shadow feel). This class
 * deterministically derives ALL 56 PNLCS theme tokens from them — for the
 * light scheme and the dark scheme — and layers manual per-token overrides
 * on top for the fine-tuning panel.
 *
 * Contracts this class must keep:
 *  - TOKEN_GROUPS is exactly the key set of PNLCS 1.37's
 *    ThemeService::getTokenGroups() (56 tokens). StyleTest guards this.
 *  - Every generated value passes tokenIsValid(), which mirrors the rules
 *    of ThemeService::isValidTokenValue() — no CSS can be smuggled in.
 *  - The default preset's light output is what themes/cloudzy/theme.json
 *    ships as its "colors" block, so the theme is correct with no addon.
 *  - No framework classes: deterministic and testable standalone.
 */
final class Style
{
    /** Token groups — mirrors ThemeService::getTokenGroups() (PNLCS 1.37). */
    public const TOKEN_GROUPS = [
        'Colors' => [
            'primary', 'primary_light', 'primary_dark', 'accent', 'accent_dark',
            'nav_bg', 'sidebar_bg', 'sidebar_text', 'body_bg', 'card_bg',
            'border_color', 'text_color', 'muted_color', 'footer_bg',
            'hero_bg_start', 'hero_bg_mid', 'hero_bg_end',
            'welcome_accent', 'welcome_primary', 'welcome_secondary',
            'table_header_bg', 'success',
            'danger', 'warning', 'info', 'link_color', 'link_hover_color',
            'heading_color', 'card_shadow', 'input_bg', 'input_border',
            'input_focus_border', 'badge_bg', 'overlay_bg',
        ],
        'Typography' => [
            'font_family', 'font_size_base', 'font_size_sm', 'font_size_lg',
            'font_weight_normal', 'font_weight_bold', 'heading_font_family', 'line_height_base',
        ],
        'Spacing' => [
            'spacing_xs', 'spacing_sm', 'spacing_md', 'spacing_lg', 'spacing_xl', 'spacing_2xl',
        ],
        'Layout' => [
            'radius_sm', 'radius_md', 'radius_lg', 'radius_full',
            'shadow_sm', 'shadow_md', 'shadow_lg', 'container_max_width',
        ],
    ];

    /** Tokens that hold a colour (the builder gives these a picker). */
    public const COLOR_KEYS = [
        'primary', 'primary_light', 'primary_dark', 'accent', 'accent_dark',
        'nav_bg', 'sidebar_bg', 'sidebar_text', 'body_bg', 'card_bg',
        'border_color', 'text_color', 'muted_color', 'footer_bg',
        'hero_bg_start', 'hero_bg_mid', 'hero_bg_end',
        'welcome_accent', 'welcome_primary', 'welcome_secondary',
        'table_header_bg', 'success', 'danger', 'warning', 'info',
        'link_color', 'link_hover_color', 'heading_color', 'card_shadow',
        'input_bg', 'input_border', 'input_focus_border', 'badge_bg',
        'overlay_bg',
    ];

    /** Human labels for the Variables panel. */
    public const LABELS = [
        'primary' => 'Primary', 'primary_light' => 'Primary soft', 'primary_dark' => 'Primary deep',
        'accent' => 'Accent', 'accent_dark' => 'Accent deep',
        'nav_bg' => 'Navbar background', 'sidebar_bg' => 'Sidebar background', 'sidebar_text' => 'Sidebar text',
        'body_bg' => 'Page background', 'card_bg' => 'Card background', 'border_color' => 'Borders',
        'text_color' => 'Body text', 'muted_color' => 'Muted text', 'footer_bg' => 'Footer background',
        'hero_bg_start' => 'Hero gradient start', 'hero_bg_mid' => 'Hero gradient mid', 'hero_bg_end' => 'Hero gradient end',
        'welcome_accent' => 'Welcome accent', 'welcome_primary' => 'Welcome primary', 'welcome_secondary' => 'Welcome secondary',
        'table_header_bg' => 'Table header', 'success' => 'Success', 'danger' => 'Danger',
        'warning' => 'Warning', 'info' => 'Info', 'link_color' => 'Links', 'link_hover_color' => 'Links (hover)',
        'heading_color' => 'Headings', 'card_shadow' => 'Card shadow', 'input_bg' => 'Input background',
        'input_border' => 'Input border', 'input_focus_border' => 'Input focus', 'badge_bg' => 'Badge background',
        'overlay_bg' => 'Overlay', 'font_family' => 'Body font', 'font_size_base' => 'Base font size',
        'font_size_sm' => 'Small font size', 'font_size_lg' => 'Large font size',
        'font_weight_normal' => 'Normal weight', 'font_weight_bold' => 'Bold weight',
        'heading_font_family' => 'Heading font', 'line_height_base' => 'Line height',
        'spacing_xs' => 'Spacing xs', 'spacing_sm' => 'Spacing sm', 'spacing_md' => 'Spacing md',
        'spacing_lg' => 'Spacing lg', 'spacing_xl' => 'Spacing xl', 'spacing_2xl' => 'Spacing 2xl',
        'radius_sm' => 'Radius sm', 'radius_md' => 'Radius', 'radius_lg' => 'Radius lg',
        'radius_full' => 'Radius pill', 'shadow_sm' => 'Shadow sm', 'shadow_md' => 'Shadow',
        'shadow_lg' => 'Shadow lg', 'container_max_width' => 'Max content width',
    ];

    /** The four semantic status colours — fixed in both schemes. */
    private const STATUS_LIGHT = [
        'success' => '#16A34A', 'danger' => '#DC2626', 'warning' => '#D97706', 'info' => '#0284C7',
    ];

    private const STATUS_DARK = [
        'success' => '#22C55E', 'danger' => '#F87171', 'warning' => '#FBBF24', 'info' => '#38BDF8',
    ];

    /** Brand inputs an admin chooses. Everything else is derived. */
    public const INPUT_KEYS = [
        'primary', 'secondary', 'accent', 'neutral', 'neutral_dark',
        'font_body', 'font_heading', 'radius_base', 'shadow_blur',
        'shadow_strength', 'shadow_offset', 'shadow_hue',
    ];

    public const INPUT_DEFAULTS = [
        'primary' => '#2062C4',
        'secondary' => '#0E9F8F',
        'accent' => '#F59E0B',
        'neutral' => '#64748B',
        'neutral_dark' => '#0f172a',
        'font_body' => 'Inter',
        'font_heading' => 'Inter',
        'radius_base' => 10,
        'shadow_blur' => 24,
        'shadow_strength' => 8,
        'shadow_offset' => 2,
        // '' keeps the shipped behaviour: the shadow hue is derived from the
        // neutral base in light mode and pure black in dark mode.
        'shadow_hue' => '',
    ];

    /** Curated fonts. Stacks end in system fonts so nothing breaks offline. */
    public const FONTS = [
        'Inter' => "'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif",
        'Manrope' => "'Manrope', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif",
        'Roboto' => "'Roboto', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Arial, sans-serif",
        'Open Sans' => "'Open Sans', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif",
        'Lato' => "'Lato', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif",
        'Source Sans 3' => "'Source Sans 3', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif",
        'IBM Plex Sans' => "'IBM Plex Sans', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif",
        'Work Sans' => "'Work Sans', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif",
        'Figtree' => "'Figtree', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif",
        'Nunito Sans' => "'Nunito Sans', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif",
    ];

    /**
     * Style presets: complete input sets, not token dumps. Each resolves to
     * all 56 tokens for both schemes through generate().
     *
     * @return array<string, array{name: string, description: string, inputs: array<string, mixed>}>
     */
    public static function presets(): array
    {
        $cloudzy = [
            'clearwater' => [
                'name' => 'Clearwater',
                'description' => 'Clean light blue. The shipped default.',
                'inputs' => [
                    'primary' => '#2062C4', 'secondary' => '#0E9F8F', 'accent' => '#F59E0B',
                    'neutral' => '#64748B', 'radius_base' => 10,
                ],
            ],
            'summit' => [
                'name' => 'Summit',
                'description' => 'Indigo and violet with a green signal colour.',
                'inputs' => [
                    'primary' => '#4F46E5', 'secondary' => '#7C3AED', 'accent' => '#10B981',
                    'neutral' => '#64748B', 'radius_base' => 12,
                ],
            ],
            'verdant' => [
                'name' => 'Verdant',
                'description' => 'Emerald brand on soft grey-green surfaces.',
                'inputs' => [
                    'primary' => '#059669', 'secondary' => '#0D9488', 'accent' => '#F59E0B',
                    'neutral' => '#6B7280', 'radius_base' => 10,
                ],
            ],
            'ember' => [
                'name' => 'Ember',
                'description' => 'Warm orange brand with a blue signal colour.',
                'inputs' => [
                    'primary' => '#EA580C', 'secondary' => '#C2410C', 'accent' => '#0284C7',
                    'neutral' => '#78716C', 'radius_base' => 8,
                ],
            ],
            'graphite' => [
                'name' => 'Graphite',
                'description' => 'Restrained monochrome, tight radii, one blue signal.',
                'inputs' => [
                    'primary' => '#334155', 'secondary' => '#0F172A', 'accent' => '#2563EB',
                    'neutral' => '#64748B', 'radius_base' => 6,
                ],
            ],
        ];

        // The 16 built-in PNLCS theme palettes, adapted to Cloudzy's 5 brand
        // inputs (generated from themes/<slug>/theme.json; see
        // Support/theme-presets.php). Keyed pnlcs-<slug> so a PNLCS theme name
        // can never collide with a Cloudzy preset (e.g. both ship "ember").
        $themePresets = self::themePresetMap();
        foreach ($themePresets as $slug => $row) {
            $key = 'pnlcs-'.$slug;
            if (isset($cloudzy[$key]) || ! is_array($row['inputs'] ?? null)) {
                continue;
            }
            $cloudzy[$key] = [
                'name' => 'PNLCS '.$row['name'],
                'description' => 'PNLCS '.$row['name'].' theme palette.',
                'inputs' => $row['inputs'],
            ];
        }

        return $cloudzy;
    }

    /**
     * Load the generated built-in theme preset map. Isolated so a missing or
     * malformed data file degrades to "no imported presets" rather than
     * breaking the Style Builder screen.
     *
     * @return array<string, array{name: string, inputs: array<string, mixed>}>
     */
    private static function themePresetMap(): array
    {
        $file = __DIR__.'/theme-presets.php';
        if (! is_file($file)) {
            return [];
        }
        try {
            $data = require $file;

            return is_array($data) ? $data : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /** Where each retired 1.0 preset lands in the new set. */
    public const OLD_PRESET_MAP = [
        'cumulus' => 'clearwater',
        'stratos' => 'clearwater',
        'aurora' => 'summit',
        'solar' => 'ember',
        'mint' => 'verdant',
        'editorial' => 'graphite',
    ];

    /**
     * Input set for a preset, with the schema defaults filled in.
     *
     * @return array<string, mixed>
     */
    public static function presetInputs(string $preset): array
    {
        $presets = self::presets();
        $inputs = self::INPUT_DEFAULTS;
        if (isset($presets[$preset])) {
            $inputs = array_replace($inputs, $presets[$preset]['inputs']);
        }

        return $inputs;
    }

    /**
     * Keep only known, well-formed inputs. Every invalid value falls back to
     * the default instead of being dropped, so resolve() always sees a full
     * input set.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function sanitizeInputs(array $raw): array
    {
        $inputs = self::INPUT_DEFAULTS;

        foreach (['primary', 'secondary', 'accent', 'neutral', 'neutral_dark'] as $key) {
            if (isset($raw[$key]) && is_string($raw[$key]) && Palette::normalize($raw[$key]) !== null) {
                $inputs[$key] = Palette::normalize($raw[$key]);
            }
        }
        foreach (['font_body', 'font_heading'] as $key) {
            if (isset($raw[$key]) && is_string($raw[$key])) {
                if ($key === 'font_heading' && $raw[$key] === 'same as body') {
                    $inputs[$key] = 'same as body';
                } elseif (isset(self::FONTS[$raw[$key]])) {
                    $inputs[$key] = $raw[$key];
                }
            }
        }
        foreach (['radius_base' => [0, 16], 'shadow_blur' => [8, 48], 'shadow_strength' => [2, 20], 'shadow_offset' => [1, 6]] as $key => [$min, $max]) {
            if (isset($raw[$key]) && is_numeric($raw[$key])) {
                $inputs[$key] = max($min, min($max, (int) round((float) $raw[$key])));
            }
        }
        // The shadow hue is optional: '' (or an unparseable value) keeps the
        // generator's neutral-derived default instead of being stored as a
        // broken colour.
        if (array_key_exists('shadow_hue', $raw) && is_string($raw['shadow_hue'])) {
            $hue = trim($raw['shadow_hue']);
            $inputs['shadow_hue'] = $hue === '' ? '' : (Palette::normalize($hue) ?? '');
        }

        return $inputs;
    }

    /**
     * Display-only tint/shade scale for the Brand colours section: the base
     * colour plus two tints and two shades at fixed lightness steps. Pure
     * presentation — nothing here feeds the token pipeline.
     *
     * @return array<int, array{label: string, hex: string}>
     */
    public static function derivedScale(string $hex): array
    {
        $base = Palette::normalize($hex) ?? '#64748b';

        return [
            ['label' => 'Tint 2', 'hex' => Palette::lighten($base, 24)],
            ['label' => 'Tint 1', 'hex' => Palette::lighten($base, 12)],
            ['label' => 'Base', 'hex' => $base],
            ['label' => 'Shade 1', 'hex' => Palette::darken($base, 12)],
            ['label' => 'Shade 2', 'hex' => Palette::darken($base, 24)],
        ];
    }

    /**
     * The full token set for one scheme. Deterministic: the same inputs and
     * mode always produce the same 56 values.
     *
     * @param  array<string, mixed>  $inputs  sanitized inputs
     * @param  'light'|'dark'  $mode
     * @return array<string, string>
     */
    public static function generate(array $inputs, string $mode = 'light'): array
    {
        $inputs = array_replace(self::INPUT_DEFAULTS, self::sanitizeInputs($inputs));
        $dark = $mode === 'dark';

        $p = Palette::normalize($inputs['primary']) ?? '#2062C4';
        $s = Palette::normalize($inputs['secondary']) ?? '#0E9F8F';
        $a = Palette::normalize($inputs['accent']) ?? '#F59E0B';
        $n = Palette::normalize($inputs['neutral']) ?? '#64748B';
        $nd = Palette::normalize($inputs['neutral_dark'] ?? '#0f172a') ?? '#0f172a';

        [$pH, $pS] = Palette::hexToHsl($p);
        [$aH, $aS] = Palette::hexToHsl($a);
        [$sH, $sS] = Palette::hexToHsl($s);
        [$nH, $nS] = Palette::hexToHsl($n);
        $pS = min($pS, 85.0);
        $aS = min($aS, 85.0);

        $bodyFont = self::FONTS[$inputs['font_body']] ?? self::FONTS['Inter'];
        $headingFont = $inputs['font_heading'] === 'same as body'
            ? $bodyFont
            : (self::FONTS[$inputs['font_heading']] ?? $bodyFont);

        $r = max(0, min(16, (int) $inputs['radius_base']));
        $blur = max(8, min(48, (int) $inputs['shadow_blur']));
        $strength = max(2, min(20, (int) $inputs['shadow_strength'])) / 100;
        $offset = max(1, min(6, (int) $inputs['shadow_offset']));
        // An explicit shadow hue (the generator input) wins in both schemes;
        // otherwise light mode derives the hue from the neutral base and dark
        // mode stays on pure black, exactly as before the input existed.
        $shadowHue = Palette::normalize((string) ($inputs['shadow_hue'] ?? ''))
            ?? ($dark ? '#000000' : Palette::darken($n, 42));

        if (! $dark) {
            $tokens = [
                // Brand ramp
                'primary' => $p,
                'primary_light' => Palette::hslToHex($pH, $pS * 0.9, 95),
                'primary_dark' => Palette::hslToHex($pH, $pS, 30),
                'accent' => $a,
                'accent_dark' => Palette::darken($a, 12),
                // Surfaces (brand-hued neutrals)
                'nav_bg' => Palette::tone($p, 24, 98),
                'sidebar_bg' => Palette::tone($p, 20, 98.5),
                'sidebar_text' => Palette::readableOn(
                    Palette::tone($p, 20, 98.5),
                    [Palette::tone($p, 24, 28), Palette::tone($p, 24, 22), Palette::tone($p, 24, 16)]
                ),
                'body_bg' => Palette::tone($p, 26, 97),
                'card_bg' => '#ffffff',
                'border_color' => Palette::tone($p, 22, 90),
                'text_color' => Palette::tone($p, 30, 13),
                'muted_color' => Palette::tone($p, 16, 42),
                'footer_bg' => Palette::tone($p, 26, 96.5),
                // Public hero gradient — soft brand wash in light mode
                'hero_bg_start' => Palette::hslToHex($pH, $pS * 0.8, 97),
                'hero_bg_mid' => Palette::hslToHex($pH, $pS * 0.7, 92),
                'hero_bg_end' => Palette::hslToHex($pH, $pS * 0.65, 86),
                'welcome_accent' => $a,
                'welcome_primary' => $p,
                'welcome_secondary' => $s,
                'table_header_bg' => Palette::tone($p, 30, 96),
                // Status colours
                'success' => self::STATUS_LIGHT['success'],
                'danger' => self::STATUS_LIGHT['danger'],
                'warning' => self::STATUS_LIGHT['warning'],
                'info' => self::STATUS_LIGHT['info'],
                // Links: darkened brand for readable underlines
                'link_color' => Palette::readableOn(
                    Palette::tone($p, 26, 97),
                    [Palette::hslToHex($pH, min($pS + 10, 90), 36), Palette::hslToHex($pH, min($pS + 10, 90), 28), Palette::tone($p, 40, 20)]
                ),
                'link_hover_color' => Palette::tone($p, 45, 24),
                'heading_color' => Palette::tone($p, 34, 10),
                // Colour only: core's card_shadow token carries no offsets —
                // the theme composes the box-shadow around it. (The real
                // validator rejects offset strings here.)
                'card_shadow' => Palette::alpha($shadowHue, $strength * 0.8),
                'input_bg' => '#ffffff',
                'input_border' => Palette::tone($p, 24, 86),
                'input_focus_border' => $p,
                'badge_bg' => Palette::hslToHex($pH, $pS * 0.9, 94),
                'overlay_bg' => Palette::alpha($nd, 0.55),
            ];
        } else {
            $tokens = [
                // Brand ramp lifted for dark surfaces
                'primary' => Palette::hslToHex($pH, min($pS, 72), 56),
                'primary_light' => Palette::tone($p, 30, 17),
                'primary_dark' => Palette::hslToHex($pH, $pS, 42),
                'accent' => Palette::hslToHex($aH, $aS, 60),
                'accent_dark' => Palette::hslToHex($aH, $aS, 48),
                // Surfaces
                'nav_bg' => Palette::tone($p, 22, 10),
                'sidebar_bg' => Palette::tone($p, 22, 10),
                'sidebar_text' => Palette::tone($p, 18, 78),
                'body_bg' => Palette::tone($p, 28, 7),
                'card_bg' => Palette::tone($p, 24, 11),
                'border_color' => Palette::tone($p, 16, 20),
                'text_color' => Palette::tone($p, 16, 90),
                'muted_color' => Palette::tone($p, 12, 62),
                'footer_bg' => Palette::tone($p, 24, 9),
                // Public hero gradient — deep brand wash
                'hero_bg_start' => Palette::tone($p, 42, 10),
                'hero_bg_mid' => Palette::tone($p, 46, 14),
                'hero_bg_end' => Palette::tone($p, 50, 18),
                'welcome_accent' => Palette::hslToHex($aH, $aS, 60),
                'welcome_primary' => Palette::hslToHex($pH, $pS, 58),
                'welcome_secondary' => Palette::hslToHex($sH, min($sS, 80), 62),
                'table_header_bg' => Palette::tone($p, 20, 15),
                // Status colours, lifted one step
                'success' => self::STATUS_DARK['success'],
                'danger' => self::STATUS_DARK['danger'],
                'warning' => self::STATUS_DARK['warning'],
                'info' => self::STATUS_DARK['info'],
                'link_color' => Palette::hslToHex($pH, 70, 70),
                'link_hover_color' => Palette::hslToHex($pH, 75, 78),
                'heading_color' => Palette::tone($p, 14, 95),
                'card_shadow' => Palette::alpha($shadowHue, min(0.5, $strength * 2.4)),
                'input_bg' => Palette::tone($p, 22, 13),
                'input_border' => Palette::tone($p, 14, 24),
                'input_focus_border' => Palette::hslToHex($pH, $pS, 58),
                'badge_bg' => Palette::tone($p, 32, 18),
                'overlay_bg' => Palette::alpha('#020617', 0.65),
            ];
        }

        // Typography, spacing, radius, shadows — identical structure both modes.
        $tokens += [
            'font_family' => $bodyFont,
            'font_size_base' => '16px',
            'font_size_sm' => '14px',
            'font_size_lg' => '18px',
            'font_weight_normal' => '400',
            'font_weight_bold' => '700',
            'heading_font_family' => $headingFont,
            'line_height_base' => '1.6',
            'spacing_xs' => '4px',
            'spacing_sm' => '8px',
            'spacing_md' => '16px',
            'spacing_lg' => '24px',
            'spacing_xl' => '32px',
            'spacing_2xl' => '48px',
            'radius_sm' => max(2, (int) round($r * 0.5)).'px',
            'radius_md' => $r.'px',
            'radius_lg' => max(4, (int) round($r * 1.75)).'px',
            'radius_full' => '9999px',
            'shadow_sm' => self::shadowToken($shadowHue, $strength * 0.35, 1, 2),
            'shadow_md' => self::shadowToken($shadowHue, $strength, $offset * 2, $blur),
            'shadow_lg' => self::shadowToken($shadowHue, min(0.4, $strength * 1.6), $offset * 6, $blur * 3),
            'container_max_width' => '1240px',
        ];

        return $tokens;
    }

    /**
     * Generated tokens + per-token overrides, run through the validator so
     * nothing unsanitary can reach a style block.
     *
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    public static function resolve(array $inputs, string $mode, array $overrides = []): array
    {
        $tokens = self::generate($inputs, $mode);
        foreach ($overrides as $key => $value) {
            if (is_string($key) && isset($tokens[$key]) && is_string($value)
                && self::tokenIsValid($key, $value)) {
                $tokens[$key] = trim($value);
            }
        }

        return $tokens;
    }

    /**
     * The "Quick" brand colour: whatever the admin set as primary in the
     * current inputs, so the Overview-style summary and the builder agree.
     *
     * @param  array<string, mixed>  $inputs
     */
    public static function brandColor(array $inputs): string
    {
        return Palette::normalize((string) ($inputs['primary'] ?? '')) ?? self::INPUT_DEFAULTS['primary'];
    }

    /**
     * One combined Google Fonts URL for the chosen fonts, or '' when the
     * default system-first stack covers it (Inter is loaded by PNLCS core).
     *
     * @param  array<string, mixed>  $inputs
     */
    public static function fontsLink(array $inputs): string
    {
        $families = [];
        $body = $inputs['font_body'] ?? 'Inter';
        if ($body !== 'Inter' && isset(self::FONTS[$body])) {
            $families[] = $body;
        }
        $heading = $inputs['font_heading'] ?? 'Inter';
        if ($heading !== 'same as body' && $heading !== $body && $heading !== 'Inter' && isset(self::FONTS[$heading])) {
            $families[] = $heading;
        }
        if ($families === []) {
            return '';
        }

        $query = implode('&', array_map(
            fn ($family) => 'family='.str_replace(' ', '+', $family).':wght@400;500;600;700',
            $families
        ));

        return 'https://fonts.googleapis.com/css2?'.$query.'&display=swap';
    }

    /**
     * CSS for a resolved token set: "--theme-primary: #…;" per line. The
     * naming rule matches PNLCS core (snake_case token, kebab-case property).
     *
     * @param  array<string, string>  $tokens
     */
    public static function css(array $tokens): string
    {
        $lines = [];
        foreach (self::TOKEN_GROUPS as $group) {
            foreach ($group as $key) {
                if (! isset($tokens[$key])) {
                    continue;
                }
                $lines[] = '--theme-'.str_replace('_', '-', $key).': '.$tokens[$key].';';
            }
        }

        return implode(' ', $lines);
    }

    /**
     * Mirror of ThemeService::isValidTokenValue(): one value, printable into
     * a CSS custom property, nothing that can escape it. Colour keys must
     * actually be colours.
     */
    public static function tokenIsValid(string $key, mixed $value): bool
    {
        if (! is_string($value) || $value === '' || strlen($value) > 200) {
            return false;
        }
        // Absolute end anchor also rejects a trailing newline.
        if (! preg_match('/^[\p{L}\p{N} #%.,()\'"+*\/_-]+\z/u', $value)
            || preg_match('#/\*|\*/|url\s*\(|expression\s*\(#i', $value)
            || substr_count($value, "'") % 2 !== 0
            || substr_count($value, '"') % 2 !== 0) {
            return false;
        }
        $depth = 0;
        foreach (str_split($value) as $char) {
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')' && --$depth < 0) {
                return false;
            }
        }
        if ($depth !== 0) {
            return false;
        }
        if (in_array($key, self::COLOR_KEYS, true)) {
            return (bool) preg_match('/^(#[0-9a-fA-F]{3,4}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|[a-zA-Z]{3,20}|(rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix|var)\([A-Za-z0-9\s.,%\/#()+-]*\))\z/', $value);
        }

        return true;
    }

    /**
     * Every token key, flattened.
     *
     * @return array<int, string>
     */
    public static function allTokenKeys(): array
    {
        $keys = [];
        foreach (self::TOKEN_GROUPS as $group) {
            foreach ($group as $key) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    private static function shadowToken(string $hue, float $alpha, int $offsetY, int $blur): string
    {
        return '0 '.$offsetY.'px '.$blur.'px '.Palette::alpha($hue, round($alpha, 3));
    }

}
