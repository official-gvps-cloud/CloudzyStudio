<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Models\AddonSetting;
use App\Services\AddonManager;
use App\Services\ThemeService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Everything Cloudzy Studio persists, in core's encrypted addon_settings
 * table. No addon-owned database tables: the style, saved styles, layout,
 * branding and per-page SEO are JSON rows that travel with the addon and
 * need no migration to exist.
 *
 * Schema 2 (the current rebuild):
 *   style    {schema, preset, inputs, overrides{light,dark}}
 *   styles   {name: {inputs, overrides{light,dark}, saved_at}}
 *   layout   {navigation, side, mode, rail, density, condensed, sticky, footer, boxed,
 *             guest_navigation, guest_mode, guest_footer}
 *   branding {name, mark, tagline, logo}
 *   seo      {pageKey: {title, description, image}}
 *   page     {schema, sections[]} — freeform homepage document (absent/empty = PNLCS loop)
 *   page_library / section_library — named, sanitised snapshots of pages and sections
 *
 * A schema-1 install (an earlier addon build) kept appearance/layout/branding in
 * different shapes plus three database tables. The first read after the
 * upgrade converts the old JSON in place (migrateLegacy) — the current
 * brand survives, `dual` collapses to the sidebar layout, and token edits
 * that still differ from the new generator are kept as overrides.
 */
final class Settings
{
    public const ADDON = 'cloudzy_studio';

    public const SCHEMA = 2;

    private const KEY_STYLE = 'style';

    private const KEY_DECORATION = 'decoration';

    private const KEY_STYLES = 'styles';

    private const KEY_LAYOUT = 'layout';

    private const KEY_BRANDING = 'branding';

    private const KEY_SEO = 'seo';

    private const KEY_PAGE = 'page';

    private const KEY_PAGE_REVISIONS = 'page_revisions';

    private const KEY_PAGE_LIBRARY = 'page_library';

    private const KEY_SECTION_LIBRARY = 'section_library';

    /** How many saved-page snapshots are kept for the History popover. */
    public const MAX_PAGE_REVISIONS = 20;

    public const MAX_IMPORT_BYTES = 8 * 1024 * 1024;

    /** Upper bound for the Style Builder's own appearance export/import. */
    public const APPEARANCE_EXPORT_LIMIT = 256 * 1024;

    private const MAX_LIBRARY_STORAGE_BYTES = 32 * 1024 * 1024;

    public const MAX_IMPORT_DEPTH = 64;

    private const MAX_JSON_CHUNKS = 1200;

    private const KEY_NAV_PROMO = 'nav_promo';

    private const KEY_FOOTER = 'footer';

    private const KEY_LEGACY = 'legacy_v1_migrated';

    /**
     * Request-scoped memo of Settings' decrypted addon_settings map. Large
     * site-page and email-history families are read through their own bounded
     * stores; writes invalidate this memo and the Theme view-model cache.
     *
     * @var \WeakMap<object, array<string, mixed>>|null
     */
    private static ?\WeakMap $settingsByRequest = null;

    /**
     * Invalidate every request-scoped read after a write (or when the addon is
     * activated/deactivated/upgraded).
     */
    public static function clearCache(): void
    {
        if (app()->bound('request') && is_object(request())) {
            if (self::$settingsByRequest !== null) {
                unset(self::$settingsByRequest[request()]);
            }
        }
        Theme::clearCache();
    }

    /**
     * The decrypted settings map for the current request. Reads are memoized
     * per Request object, so a fresh request (or clearCache()) sees new rows.
     *
     * @return array<string, mixed>
     */
    private static function settings(): array
    {
        $request = app()->bound('request') && is_object(request()) ? request() : null;
        if ($request !== null) {
            self::$settingsByRequest ??= new \WeakMap();
            if (isset(self::$settingsByRequest[$request])) {
                return self::$settingsByRequest[$request];
            }
        }
        try {
            $settings = self::settingsMap();
        } catch (\Throwable) {
            $settings = [];
        }
        if ($request !== null) {
            self::$settingsByRequest[$request] = $settings;
        }

        return $settings;
    }

    /**
     * Settings' own JSON map deliberately omits the large page/history families.
     * SitePages and EmailHistory read those rows through their bounded stores,
     * so public theme reads never decrypt or materialize email/page histories.
     *
     * @return array<string, mixed>
     */
    private static function settingsMap(): array
    {
        try {
            $query = AddonSetting::where('addon', self::ADDON);
            foreach (['site_page.', 'site_page_history.', EmailHistory::KEY_PREFIX] as $prefix) {
                $query->whereRaw('substr(setting, 1, ?) <> ?', [strlen($prefix), $prefix]);
            }

            return $query->get()->pluck('value', 'setting')->toArray();
        } catch (\Throwable) {
            // Match AddonSetting::getForAddon(): an unmigrated table is empty.
            return [];
        }
    }

    /**
     * Whether the addon is active. Unknown in CLI/migration contexts (no
     * AddonManager): keep stored settings then instead of hiding them.
     */
    private static function addonActive(): bool
    {
        try {
            return app(AddonManager::class)->isActive(self::ADDON);
        } catch (\Throwable) {
            return true;
        }
    }

    /** The one layout model. One navigation layout, chosen once. */
    public const LAYOUT_DEFAULTS = [
        'navigation' => 'sidebar',   // sidebar | topbar
        'side' => 'left',            // left | right (sidebar layout)
        'mode' => 'full',            // full | rail | collapsed | dual (sidebar layout)
        'rail' => false,             // derived from mode (full = off); kept for back-compat
        'density' => 'comfortable',  // comfortable | compact
        'condensed' => false,        // tighter vertical rhythm
        'sticky' => true,            // sidebar stays in view while scrolling
        'footer' => 'standard',      // standard | minimal
        'boxed' => false,            // cap the content column width
        // Per-audience overrides for logged-out visitors. null = inherit the
        // main value above; the Style Builder's Layout section edits these.
        'guest_navigation' => null,  // null | sidebar | topbar
        'guest_mode' => null,        // null | full | rail | collapsed | dual (sidebar layout)
        'guest_footer' => null,      // null | standard | minimal
    ];

    public const BRANDING_DEFAULTS = [
        'name' => '',
        'mark' => '',
        'tagline' => '',
        'logo' => '',
    ];

    /**
     * The promotion card shown at the foot of the Hosting mega menu. The
     * defaults reproduce the text the core nav partial hardcodes, so an
     * install that never opens the editor looks unchanged.
     */
    public const NAV_PROMO_DEFAULTS = [
        'enabled' => true,
        'text' => 'Get 50% off your first hosting plan!',
        'button_label' => 'Claim Now',
        'button_url' => '/client/register',
    ];

    /**
     * Footer manager defaults. Text/contact fields are override-only: an empty
     * value means "fall through to the PNLCS homepage footer content, then the
     * white-label settings, then the core default". The visibility toggles are
     * explicit and default to showing everything, matching the core footer.
     *
     * @var array<string, mixed>
     */
    public const FOOTER_DEFAULTS = [
        'description' => '',
        'email' => '',
        'support_email' => '',
        'website' => '',
        'url' => '',
        'copyright' => '',
        'show_domains' => true,
        'show_hosting' => true,
        'show_support' => true,
        'show_github' => true,
        'show_payments' => true,
        // Selected payment badge ids; resolved against Catalog in footer()
        // because constants cannot call Catalog::defaultPayments(). Empty
        // array in a stored row means the admin explicitly chose none.
        'payments' => [],
    ];

    /**
     * The resolved style: chosen preset, sanitized inputs, per-scheme
     * overrides, and the fully resolved 56-token sets for both schemes.
     *
     * @return array{schema: int, preset: string, inputs: array<string, mixed>, overrides: array{light: array<string, string>, dark: array<string, string>}, tokens: array{light: array<string, string>, dark: array<string, string>}}
     */
    public static function style(): array
    {
        $raw = self::readJson(self::KEY_STYLE);
        if (($raw['schema'] ?? null) !== self::SCHEMA) {
            $raw = self::migrateLegacy()['style'];
        }

        return self::resolveStyle($raw);
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @param  array<string, string>  $overridesLight
     * @param  array<string, string>  $overridesDark
     */
    public static function saveStyle(string $preset, array $inputs, array $overridesLight, array $overridesDark): void
    {
        $presets = Style::presets();
        $preset = isset($presets[$preset]) ? $preset : 'clearwater';
        self::writeJson(self::KEY_STYLE, [
            'schema' => self::SCHEMA,
            'preset' => $preset,
            'inputs' => Style::sanitizeInputs(array_replace(Style::presetInputs($preset), $inputs)),
            'overrides' => [
                'light' => self::sanitizeOverrides($overridesLight),
                'dark' => self::sanitizeOverrides($overridesDark),
            ],
        ]);
    }

    /** The theme-wide background choice is deliberately separate from tokens. */
    public static function decoration(): string
    {
        return Decoration::resolve(self::readJson(self::KEY_DECORATION))['decoration'];
    }

    public static function saveDecoration(mixed $decoration): void
    {
        self::writeJson(self::KEY_DECORATION, Decoration::resolve(['decoration' => $decoration]));
    }

    /**
     * Saved styles from the Library. Each is an inputs+overrides snapshot —
     * NOT a copy of resolved tokens — so applying one re-derives from the
     * engine and never carries stale generated values.
     *
     * Styles parked here by the schema-2 migration (rows of the dropped
     * cloudzy_looks table) are converted on first read through the new
     * engine, then the parking row is removed.
     *
     * @return array<string, array{inputs: array<string, mixed>, overrides: array{light: array<string, string>, dark: array<string, string>}, saved_at: string}>
     */
    public static function styles(): array
    {
        $raw = self::readJson(self::KEY_STYLES);
        $styles = is_array($raw['styles'] ?? null) ? $raw['styles'] : [];

        $parked = self::readJson('legacy_looks');
        $pending = is_array($parked['legacy'] ?? null) ? $parked['legacy'] : [];
        if ($pending !== []) {
            foreach ($pending as $item) {
                $converted = self::convertLegacyLook(is_array($item) ? $item : []);
                if ($converted === null) {
                    continue;
                }
                $styles[self::uniqueStyleName($styles, $converted['name'])] = $converted['style'];
            }
            // Persist the styles and clear the parked row atomically, so a
            // failed cleanup cannot leave already-converted Looks pending.
            self::writeStylesAndClearLegacy($styles);
        }

        return $styles;
    }

    /**
     * Keep existing saved-style names; a parked Look that collides gets the
     * first free " (n)" suffix that still fits the 60-character key limit.
     *
     * @param  array<string, mixed>  $styles
     */
    private static function uniqueStyleName(array $styles, string $name): string
    {
        $name = mb_substr(trim($name), 0, 60);
        if ($name === '') {
            $name = 'Saved style';
        }
        if (! isset($styles[$name])) {
            return $name;
        }
        for ($suffix = 2; $suffix < 1000; $suffix++) {
            $tail = ' ('.$suffix.')';
            $candidate = mb_substr($name, 0, 60 - mb_strlen($tail)).$tail;
            if (! isset($styles[$candidate])) {
                return $candidate;
            }
        }

        return mb_substr($name, 0, 49).' '.bin2hex(random_bytes(4));
    }

    /**
     * Merge converted Looks and remove their parking row in one transaction.
     * A failed cleanup therefore rolls the styles write back too, so every
     * retry starts from the same pending list instead of duplicating names.
     *
     * @param  array<string, mixed>  $styles
     */
    private static function writeStylesAndClearLegacy(array $styles): void
    {
        DB::transaction(function () use ($styles): void {
            self::writeJson(self::KEY_STYLES, ['schema' => self::SCHEMA, 'styles' => $styles]);
            // An empty value deletes the row (AddonSetting::setSetting).
            self::deleteJson('legacy_looks');
        });
    }

    public static function saveStyleToLibrary(string $name): bool
    {
        $name = mb_substr(trim($name), 0, 60);
        if ($name === '') {
            return false;
        }
        $current = self::style();
        $styles = self::styles();
        $styles[$name] = [
            'inputs' => $current['inputs'],
            'overrides' => $current['overrides'],
            'saved_at' => date('c'),
        ];
        self::writeJson(self::KEY_STYLES, ['schema' => self::SCHEMA, 'styles' => $styles]);

        return true;
    }

    public static function applyStyleFromLibrary(string $name): bool
    {
        $styles = self::styles();
        if (! isset($styles[$name]['inputs'])) {
            return false;
        }
        $saved = $styles[$name];
        $presets = Style::presets();
        // A saved style keeps whichever preset its inputs came from; the
        // first preset whose inputs match wins as the label.
        $preset = 'clearwater';
        foreach ($presets as $key => $presetDef) {
            $same = true;
            foreach ($presetDef['inputs'] as $inputKey => $inputValue) {
                if (($saved['inputs'][$inputKey] ?? null) !== $inputValue) {
                    $same = false;
                    break;
                }
            }
            if ($same) {
                $preset = $key;
                break;
            }
        }
        self::saveStyle(
            $preset,
            is_array($saved['inputs'] ?? null) ? $saved['inputs'] : [],
            $saved['overrides']['light'] ?? [],
            $saved['overrides']['dark'] ?? []
        );

        return true;
    }

    public static function deleteStyleFromLibrary(string $name): bool
    {
        $styles = self::styles();
        if (! isset($styles[$name])) {
            return false;
        }
        unset($styles[$name]);
        self::writeJson(self::KEY_STYLES, ['schema' => self::SCHEMA, 'styles' => $styles]);

        return true;
    }

    /**
     * @return array{inputs: array<string, mixed>, overrides: array{light: array<string, string>, dark: array<string, string>}}|null
     */
    public static function exportStyle(string $name): ?array
    {
        $styles = self::styles();
        if (! isset($styles[$name])) {
            return null;
        }

        return [
            'addon' => self::ADDON,
            'kind' => 'cloudzy-style',
            'schema' => self::SCHEMA,
            'name' => $name,
            'inputs' => $styles[$name]['inputs'],
            'overrides' => $styles[$name]['overrides'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function importStyle(string $name, array $payload): bool
    {
        if (! self::payloadWithinLimits($payload, 1024 * 1024)
            || ($payload['addon'] ?? null) !== self::ADDON
            || ($payload['kind'] ?? null) !== 'cloudzy-style'
            || (array_key_exists('schema', $payload) && $payload['schema'] !== self::SCHEMA)
            || ! is_array($payload['inputs'] ?? null)
            || (array_key_exists('overrides', $payload) && ! is_array($payload['overrides']))
            || (is_array($payload['overrides'] ?? null) && array_key_exists('light', $payload['overrides']) && ! is_array($payload['overrides']['light']))
            || (is_array($payload['overrides'] ?? null) && array_key_exists('dark', $payload['overrides']) && ! is_array($payload['overrides']['dark']))) {
            return false;
        }
        $name = mb_substr(trim($name !== '' ? $name : (string) ($payload['name'] ?? '')), 0, 60);
        if ($name === '') {
            return false;
        }
        $styles = self::styles();
        $styles[$name] = [
            'inputs' => Style::sanitizeInputs($payload['inputs']),
            'overrides' => [
                'light' => self::sanitizeOverrides(is_array($payload['overrides']['light'] ?? null) ? $payload['overrides']['light'] : []),
                'dark' => self::sanitizeOverrides(is_array($payload['overrides']['dark'] ?? null) ? $payload['overrides']['dark'] : []),
            ],
            'saved_at' => date('c'),
        ];
        self::writeJson(self::KEY_STYLES, ['schema' => self::SCHEMA, 'styles' => $styles]);

        return true;
    }

    /**
     * The Style Builder's own configuration export: the live style row
     * (preset, inputs, per-scheme overrides), the stored layout row and the
     * background decoration — everything the Style screen's Save button
     * writes, and nothing more. Distinct kind from the named library style
     * ('cloudzy-style') so the two import paths cannot be confused.
     *
     * @return array<string, mixed>
     */
    public static function exportAppearance(): array
    {
        $style = self::style();

        return [
            'addon' => self::ADDON,
            'kind' => 'cloudzy-appearance',
            'schema' => self::SCHEMA,
            'exported_at' => date('c'),
            'style' => [
                'preset' => $style['preset'],
                'inputs' => $style['inputs'],
                'overrides' => $style['overrides'],
            ],
            'layout' => self::readJson(self::KEY_LAYOUT),
            'decoration' => self::decoration(),
        ];
    }

    /**
     * Shape check for the appearance export. Mirrors what the save path
     * accepts and additionally rejects unknown keys, so a typo'd or
     * foreign file can never silently skip the whitelists.
     *
     * @param  array<string, mixed>  $data
     */
    public static function isValidAppearanceExport(array $data): bool
    {
        if (! self::payloadWithinLimits($data, self::APPEARANCE_EXPORT_LIMIT)
            || ($data['addon'] ?? null) !== self::ADDON
            || ($data['kind'] ?? null) !== 'cloudzy-appearance'
            || ($data['schema'] ?? null) !== self::SCHEMA
            || ! is_array($data['style'] ?? null)
            || (array_key_exists('layout', $data) && ! is_array($data['layout']))
            || (array_key_exists('decoration', $data) && ! is_string($data['decoration']))) {
            return false;
        }
        foreach (array_keys($data) as $key) {
            if (! in_array($key, ['addon', 'kind', 'schema', 'exported_at', 'style', 'layout', 'decoration'], true)) {
                return false;
            }
        }

        // Style: preset string, inputs and overrides limited to the keys the
        // generator and the save path know.
        $style = $data['style'];
        foreach (array_keys($style) as $key) {
            if (! in_array($key, ['preset', 'inputs', 'overrides'], true)) {
                return false;
            }
        }
        if (array_key_exists('preset', $style) && ! is_string($style['preset'])) {
            return false;
        }
        if (array_key_exists('inputs', $style)) {
            if (! is_array($style['inputs'])) {
                return false;
            }
            foreach (array_keys($style['inputs']) as $key) {
                if (! in_array($key, Style::INPUT_KEYS, true)) {
                    return false;
                }
            }
        }
        if (array_key_exists('overrides', $style)) {
            if (! is_array($style['overrides'])) {
                return false;
            }
            foreach (['light', 'dark'] as $scheme) {
                if (! array_key_exists($scheme, $style['overrides'])) {
                    continue;
                }
                if (! is_array($style['overrides'][$scheme])) {
                    return false;
                }
                foreach (array_keys($style['overrides'][$scheme]) as $key) {
                    if (! in_array($key, Style::allTokenKeys(), true)) {
                        return false;
                    }
                }
            }
        }

        // Layout: only keys the layout whitelist resolves (main + guest), and
        // every value strictly inside its enum/boolean type. The stored row
        // carries 'schema' (saveLayout writes it), so schema===SCHEMA is
        // accepted exactly like validLayoutPayload() does and an export
        // round-trips through its own import. Invalid values are rejected
        // here rather than silently coerced at resolve time.
        if (isset($data['layout']) && is_array($data['layout'])) {
            if (! self::validLayoutPayload($data['layout'])) {
                return false;
            }
            foreach (array_keys($data['layout']) as $key) {
                // 'schema' is not a LAYOUT_DEFAULTS key: validLayoutPayload()
                // above already checked it against the current schema.
                if ($key !== 'schema' && ! array_key_exists($key, self::LAYOUT_DEFAULTS)) {
                    return false;
                }
            }
            foreach ([
                'guest_navigation' => ['sidebar', 'topbar'],
                'guest_mode' => ['full', 'rail', 'collapsed', 'dual'],
                'guest_footer' => ['standard', 'minimal'],
            ] as $key => $allowed) {
                $value = $data['layout'][$key] ?? null;
                if ($value !== null && ! in_array($value, $allowed, true)) {
                    return false;
                }
            }
        }

        // Decoration: one of the stored values, legacy alias included.
        if (isset($data['decoration']) && is_string($data['decoration'])
            && ! in_array($data['decoration'], Decoration::VALUES, true)) {
            return false;
        }

        return true;
    }

    /**
     * Apply a validated appearance export through the exact save path the
     * Style Builder's own submit uses, so every value lands sanitized
     * regardless of what the shape check saw.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function importAppearance(array $payload): bool
    {
        if (! self::isValidAppearanceExport($payload)) {
            return false;
        }
        $style = $payload['style'];
        if ($style !== []) {
            $overrides = is_array($style['overrides'] ?? null) ? $style['overrides'] : [];
            self::saveStyle(
                (string) ($style['preset'] ?? 'clearwater'),
                is_array($style['inputs'] ?? null) ? $style['inputs'] : [],
                is_array($overrides['light'] ?? null) ? $overrides['light'] : [],
                is_array($overrides['dark'] ?? null) ? $overrides['dark'] : []
            );
        }
        if (is_array($payload['layout'] ?? null)) {
            // Merge over the CURRENT stored layout (importAll semantics): a
            // partial layout section may not carry the guest_* keys, and
            // saving it raw would silently reset those overrides to null.
            self::saveLayout(array_replace(self::layout(), $payload['layout']));
        }
        if (isset($payload['decoration']) && is_string($payload['decoration'])) {
            self::saveDecoration($payload['decoration']);
        }

        return true;
    }

    /**
     * The global layout. One whitelist, used for both reading and writing.
     *
     * Returns the main (signed-in) layout: guest overrides stay in their own
     * guest_* keys and `audience` reports 'client'. For a request-dependent
     * resolved layout (logged-out visitors) use layoutFor() — the theme's
     * view model decides which one a page needs.
     *
     * @return array{navigation: string, side: string, mode: string, rail: bool, density: string, condensed: bool, sticky: bool, footer: string, boxed: bool, guest_navigation: string|null, guest_mode: string|null, guest_footer: string|null, audience: string}
     */
    public static function layout(): array
    {
        return self::layoutFor(false);
    }

    /**
     * The global layout resolved for one audience. With $guest the
     * non-empty guest overrides replace navigation/mode/footer so the theme
     * shell can render the logged-out variant, and `audience` reports which
     * variant this array describes.
     *
     * @return array{navigation: string, side: string, mode: string, rail: bool, density: string, condensed: bool, sticky: bool, footer: string, boxed: bool, guest_navigation: string|null, guest_mode: string|null, guest_footer: string|null, audience: string}
     */
    public static function layoutFor(bool $guest): array
    {
        $raw = self::readJson(self::KEY_LAYOUT);
        if (($raw['schema'] ?? null) !== self::SCHEMA) {
            self::migrateLegacy();
            $raw = self::readJson(self::KEY_LAYOUT);
        }

        return self::resolveLayout($raw, $guest);
    }

    /**
     * @param  array<string, mixed>  $layout
     */
    public static function saveLayout(array $layout): void
    {
        $resolved = self::resolveLayout($layout);
        // audience is request state, never a stored value: the guest_*
        // inputs are what persists.
        unset($resolved['audience']);
        self::writeJson(self::KEY_LAYOUT, ['schema' => self::SCHEMA] + $resolved);
    }

    /**
     * @return array{name: string, mark: string, tagline: string, logo: string, logo_url: string}
     */
    public static function branding(): array
    {
        $raw = self::readJson(self::KEY_BRANDING);
        if (($raw['schema'] ?? null) !== self::SCHEMA) {
            self::migrateLegacy();
            $raw = self::readJson(self::KEY_BRANDING);
        }

        return self::resolveBranding($raw);
    }

    /**
     * @param  array<string, mixed>  $branding
     */
    public static function saveBranding(array $branding): void
    {
        self::writeJson(self::KEY_BRANDING, ['schema' => self::SCHEMA] + self::resolveBranding($branding));
    }

    /**
     * The Hosting mega-menu promotion card. Always returns all four keys with
     * safe defaults so the theme partial can render without isset checks.
     *
     * @return array{enabled: bool, text: string, button_label: string, button_url: string}
     */
    public static function navPromo(): array
    {
        if (! self::addonActive()) {
            return self::NAV_PROMO_DEFAULTS;
        }
        $raw = self::readJson(self::KEY_NAV_PROMO);
        $stored = is_array($raw['nav_promo'] ?? null) ? $raw['nav_promo'] : null;

        // No row yet (fresh install / never saved): ship the core's hardcoded
        // promo copy so the menu looks unchanged. Once an admin saves the form,
        // the row exists and explicit empty text/label means "hide the card".
        if ($stored === null) {
            return self::NAV_PROMO_DEFAULTS;
        }

        return self::sanitizeNavPromo($stored);
    }

    /**
     * @param  array<string, mixed>  $promo
     */
    public static function saveNavPromo(array $promo): void
    {
        self::writeJson(self::KEY_NAV_PROMO, [
            'schema' => self::SCHEMA,
            'nav_promo' => self::sanitizeNavPromo($promo),
        ]);
    }

    /**
     * @param  array<string, mixed>  $promo
     * @return array{enabled: bool, text: string, button_label: string, button_url: string}
     */
    private static function sanitizeNavPromo(array $promo): array
    {
        $defaults = self::NAV_PROMO_DEFAULTS;

        $text = is_scalar($promo['text'] ?? null) ? trim((string) $promo['text']) : '';
        $label = is_scalar($promo['button_label'] ?? null) ? trim((string) $promo['button_label']) : '';
        $url = is_scalar($promo['button_url'] ?? null) ? (string) $promo['button_url'] : '';

        // An empty text or label hides the card regardless of the toggle.
        $enabled = array_key_exists('enabled', $promo)
            ? filter_var($promo['enabled'], FILTER_VALIDATE_BOOLEAN)
            : $defaults['enabled'];

        if ($url === '') {
            $url = $defaults['button_url'];
        } else {
            $url = self::sanitizeLinkUrl($url) ?? $defaults['button_url'];
        }

        // An empty text or label is an explicit "hide the card" for a stored
        // row; the fresh-install defaults are supplied by navPromo().
        return [
            'enabled' => $enabled && $text !== '' && $label !== '',
            'text' => mb_substr($text, 0, 160),
            'button_label' => mb_substr($label, 0, 60),
            'button_url' => mb_substr($url, 0, 500),
        ];
    }

    /**
     * Footer manager settings. Always returns every key with a safe default.
     * Text/contact overrides are empty by default (meaning fall through to
     * homepage footer content, white-label settings and core defaults); the
     * column/element visibility toggles are explicit booleans defaulting on.
     *
     * @return array<string, mixed>
     */
    public static function footer(): array
    {
        if (! self::addonActive()) {
            return self::sanitizeFooter([]);
        }
        $raw = self::readJson(self::KEY_FOOTER);
        $stored = is_array($raw['footer'] ?? null) ? $raw['footer'] : [];

        return self::sanitizeFooter($stored);
    }

    /**
     * @param  array<string, mixed>  $footer
     */
    public static function saveFooter(array $footer): void
    {
        self::writeJson(self::KEY_FOOTER, [
            'schema' => self::SCHEMA,
            'footer' => self::sanitizeFooter($footer),
        ]);
    }

    /**
     * @param  array<string, mixed>  $footer
     * @return array<string, mixed>
     */
    private static function sanitizeFooter(array $footer): array
    {
        $d = self::FOOTER_DEFAULTS;

        $text = static fn (string $key, int $max): string => is_scalar($footer[$key] ?? null)
            ? mb_substr(trim((string) $footer[$key]), 0, $max)
            : '';

        $bool = static function (string $key) use ($footer, $d): bool {
            if (! array_key_exists($key, $footer)) {
                return (bool) $d[$key];
            }

            return filter_var($footer[$key], FILTER_VALIDATE_BOOLEAN);
        };

        $url = is_scalar($footer['url'] ?? null) ? (string) $footer['url'] : '';
        $url = $url === '' ? '' : (self::sanitizeLinkUrl($url) ?? '');

        // Legacy footer rows (saved before badge selection existed) have no
        // payments key: show the full default set. A posted form always passes
        // the key (possibly [] when every box is unticked), which is respected
        // as an explicit "show none".
        if (array_key_exists('payments', $footer)) {
            $payments = Catalog::sanitizePayments($footer['payments']);
        } else {
            $payments = Catalog::defaultPayments();
        }

        return [
            'description' => $text('description', 400),
            'email' => $text('email', 160),
            'support_email' => $text('support_email', 160),
            'website' => $text('website', 160),
            'url' => $url,
            'copyright' => $text('copyright', 200),
            'show_domains' => $bool('show_domains'),
            'show_hosting' => $bool('show_hosting'),
            'show_support' => $bool('show_support'),
            'show_github' => $bool('show_github'),
            'show_payments' => $bool('show_payments'),
            'payments' => $payments,
        ];
    }

    /**
     * One URL policy for promo/footer links: an anchor, a root-relative
     * single-slash path, or a valid http(s) URL. Unicode paths, IDN hosts and
     * literal spaces in the path are preserved; protocol-relative //host,
     * backslashes, control characters and unsafe schemes are always rejected.
     */
    private static function sanitizeLinkUrl(string $url): ?string
    {
        if (preg_match('/\p{Cc}/u', $url) !== 0 || str_contains($url, '\\')) {
            return null;
        }
        $url = trim($url, ' ');
        if ($url === '' || str_starts_with($url, '//')) {
            return null;
        }
        if (str_starts_with($url, '#') || str_starts_with($url, '/')) {
            return mb_substr($url, 0, 500);
        }

        return Url::isSafeHttpUrl($url) ? mb_substr($url, 0, 500) : null;
    }

    /**
     * Per-page SEO overrides, keyed by page-family key.
     *
     * @return array<string, array{title: string, description: string, image: string}>
     */
    public static function seoAll(): array
    {
        $raw = self::readJson(self::KEY_SEO);
        $seo = is_array($raw['seo'] ?? null) ? $raw['seo'] : [];
        $clean = [];
        foreach ($seo as $key => $fields) {
            if (! is_string($key) || $key === '' || ! is_array($fields)) {
                continue;
            }
            $entry = self::sanitizeSeoFields($fields);
            if ($entry !== []) {
                $clean[$key] = $entry;
            }
        }

        return $clean;
    }

    /**
     * @return array{title: string, description: string, image: string}|null
     */
    public static function seoForRoute(?string $routeName): ?array
    {
        $entry = Pages::forRoute($routeName);
        if ($entry === null) {
            return null;
        }
        $seo = self::seoAll()[$entry['key']] ?? null;

        return $seo ?? null;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public static function saveSeo(string $pageKey, array $fields): bool
    {
        if (Pages::find($pageKey) === null) {
            return false;
        }
        $seo = self::seoAll();
        $entry = self::sanitizeSeoFields($fields);
        if ($entry === []) {
            unset($seo[$pageKey]);
        } else {
            $seo[$pageKey] = $entry;
        }
        self::writeJson(self::KEY_SEO, ['schema' => self::SCHEMA, 'seo' => $seo]);

        return true;
    }

    /**
     * The freeform homepage document. An empty / missing document means the
     * theme should keep rendering PNLCS's HomepageSection loop.
     *
     * The public read never throws: a corrupted or incomplete stored row
     * (a chunk or manifest damaged outside the addon) is treated exactly
     * like an absent row — the PNLCS default sections render. A staff log
     * marks the degradation, but no exception reaches the theme.
     *
     * @return array{schema: int, sections: array<int, array<string, mixed>>}
     */
    public static function page(): array
    {
        if (! self::addonActive()) {
            return Page::empty();
        }
        try {
            $raw = self::readJson(self::KEY_PAGE);
        } catch (\Throwable $exception) {
            self::reportUnreadablePage($exception);

            return Page::empty();
        }
        if ($raw === [] || ! isset($raw['sections'])) {
            return Page::empty();
        }

        return Page::sanitize($raw);
    }

    /**
     * Staff-visible signal that the stored homepage could not be read and
     * the public read degraded. Laravel's log is the cheapest channel —
     * no schema, no user-facing surface — and a corrupt row would otherwise
     * log on every homepage render, so the report is rate-limited to once
     * per 30 minutes. Best effort: without a working cache or logger the
     * degrade above has already answered.
     */
    private static function reportUnreadablePage(\Throwable $exception): void
    {
        try {
            if (Cache::add('cloudzy_studio_page_read_degraded', 1, now()->addMinutes(30))) {
                Log::warning('Cloudzy Studio stored homepage is unreadable and was ignored; the PNLCS default homepage renders instead.', [
                    'key' => self::KEY_PAGE,
                    'error' => $exception->getMessage(),
                ]);
            }
        } catch (\Throwable) {
        }
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public static function savePage(array $document): void
    {
        self::replacePage($document, 'Before save');
    }

    /**
     * Replace or clear the published page while atomically preserving its
     * outgoing state in History (including the empty PNLCS fallback state).
     */
    public static function replacePage(?array $document, string $label = 'Before save'): void
    {
        DB::transaction(function () use ($document, $label): void {
            self::pushPageRevision(self::page(), $label);
            if ($document === null) {
                self::deleteJson(self::KEY_PAGE);
            } else {
                self::writeJson(self::KEY_PAGE, Page::sanitize($document));
            }
        });
        ThemeService::clearCache();
        self::clearCache();
    }

    /**
     * Clear the freeform page so the homepage falls back to PNLCS sections.
     */
    public static function resetPage(): void
    {
        self::replacePage(null, 'Before reset');
    }

    /* ── Page revisions (History popover) ────────────────────────────── */

    /**
     * Snapshot the current page before it is replaced. Newest first, capped.
     *
     * @return array<int, array{id: string, at: string, label: string, document: array<string, mixed>}>
     */
    public static function pageRevisions(): array
    {
        $raw = self::readJson(self::KEY_PAGE_REVISIONS);
        $rows = is_array($raw['items'] ?? null) ? $raw['items'] : [];
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_array($row['document'] ?? null)) {
                continue;
            }
            $out[] = [
                'id' => (string) ($row['id'] ?? ''),
                'at' => (string) ($row['at'] ?? ''),
                'label' => (string) ($row['label'] ?? 'Saved page'),
                'document' => Page::sanitize($row['document']),
            ];
        }

        return array_slice($out, 0, self::MAX_PAGE_REVISIONS);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public static function pushPageRevision(array $document, string $label = 'Saved page'): void
    {
        DB::transaction(function () use ($document, $label): void {
            $document = Page::sanitize($document);
            $rows = self::pageRevisions();
            $encoded = json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            foreach ($rows as $index => $row) {
                if (json_encode($row['document'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) === $encoded) {
                    array_splice($rows, $index, 1);
                    break;
                }
            }
            array_unshift($rows, [
                'id' => bin2hex(random_bytes(6)),
                'at' => date('c'),
                'label' => mb_substr($label, 0, 60),
                'document' => $document,
            ]);
            self::writeJson(self::KEY_PAGE_REVISIONS, ['schema' => 1, 'items' => array_slice($rows, 0, self::MAX_PAGE_REVISIONS)]);
        });
    }

    public static function deletePageRevision(string $id): void
    {
        $rows = array_values(array_filter(
            self::pageRevisions(),
            static fn (array $row): bool => $row['id'] !== $id
        ));
        self::writeJson(self::KEY_PAGE_REVISIONS, ['schema' => 1, 'items' => $rows]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function pageRevision(string $id): ?array
    {
        foreach (self::pageRevisions() as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    /* ── Saved pages (Library) ──────────────────────────────────────── */

    /**
     * @return array<string, array{label: string, saved_at: string, document: array<string, mixed>}>
     */
    public static function pageLibrary(): array
    {
        $raw = self::readJson(self::KEY_PAGE_LIBRARY);
        $out = [];
        foreach ($raw as $name => $row) {
            if (! is_array($row) || ! is_array($row['document'] ?? null)) {
                continue;
            }
            $out[(string) $name] = [
                'label' => (string) ($row['label'] ?? $name),
                'saved_at' => (string) ($row['saved_at'] ?? ''),
                'document' => Page::sanitize($row['document']),
            ];
        }

        return $out;
    }

    public static function savePageToLibrary(string $name, array $document): void
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 60) {
            throw new \InvalidArgumentException('Saved page names must contain 1–60 characters.');
        }
        $document = Page::sanitize($document);
        DB::transaction(function () use ($name, $document): void {
            $library = self::pageLibrary();
            $library[$name] = ['label' => $name, 'saved_at' => date('c'), 'document' => $document];
            self::writeJson(self::KEY_PAGE_LIBRARY, $library);
        });
    }

    /**
     * Save one sanitised section without replacing or publishing the homepage.
     *
     * @param  array<string, mixed>  $section
     */
    public static function saveSectionToLibrary(string $name, array $section): void
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 60) {
            throw new \InvalidArgumentException('Saved section names must contain 1–60 characters.');
        }
        $section = self::sanitizeLibrarySection($section);
        if ($section === null) {
            throw new \InvalidArgumentException('The section is empty or invalid.');
        }
        DB::transaction(function () use ($name, $section): void {
            $library = self::sectionLibrary();
            $library[$name] = ['label' => $name, 'saved_at' => date('c'), 'section' => $section];
            self::writeJson(self::KEY_SECTION_LIBRARY, $library);
        });
    }

    /** @return array<string, array{label: string, saved_at: string, section: array<string, mixed>}> */
    public static function sectionLibrary(): array
    {
        $raw = self::readJson(self::KEY_SECTION_LIBRARY);
        $out = [];
        foreach ($raw as $name => $row) {
            if (! is_string($name) || ! is_array($row) || ! is_array($row['section'] ?? null)) {
                continue;
            }
            $section = self::sanitizeLibrarySection($row['section']);
            if ($section === null) {
                continue;
            }
            $out[$name] = [
                'label' => (string) ($row['label'] ?? $name),
                'saved_at' => (string) ($row['saved_at'] ?? ''),
                'section' => $section,
            ];
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public static function sectionFromLibrary(string $name): ?array
    {
        return self::sectionLibrary()[$name]['section'] ?? null;
    }

    public static function deleteSectionFromLibrary(string $name): void
    {
        $library = self::sectionLibrary();
        unset($library[$name]);
        self::writeJson(self::KEY_SECTION_LIBRARY, $library);
    }

    public static function applyPageFromLibrary(string $name): bool
    {
        return self::pageFromLibrary($name) !== null;
    }

    public static function deletePageFromLibrary(string $name): void
    {
        $library = self::pageLibrary();
        unset($library[$name]);
        self::writeJson(self::KEY_PAGE_LIBRARY, $library);
    }

    /** @param array<string, mixed> $section
     *  @return array<string, mixed>|null
     */
    private static function sanitizeLibrarySection(array $section): ?array
    {
        $document = Page::sanitize(['sections' => [$section]]);

        return $document['sections'][0] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function pageFromLibrary(string $name): ?array
    {
        $library = self::pageLibrary();

        return $library[$name]['document'] ?? null;
    }

    /**
     * Everything an export needs, in one document.
     *
     * Site-page coverage (schema-2 exports before these keys existed stay
     * importable — every new key is optional in isValidFullExport):
     *   site_pages     published site_page.* overrides (title/description + document)
     *   site_page_history  each page's snapshot list (site_page_history.*)
     *   page_revisions is the homepage revision list, already part of the document
     *   email_history  per-template snapshot lists (email_history.*)
     * Media binaries are not inlined: the referenced branding/cloudzy files
     * stay outside the JSON, and the import confirm screen names them.
     *
     * @return array<string, mixed>
     */
    public static function exportAll(): array
    {
        return [
            'schema' => self::SCHEMA,
            'addon' => self::ADDON,
            'kind' => 'cloudzy-studio',
            'exported_at' => date('c'),
            'style' => self::style(),
            'decoration' => ['schema' => self::SCHEMA, 'decoration' => self::decoration()],
            'styles' => self::readJson(self::KEY_STYLES),
            'layout' => self::readJson(self::KEY_LAYOUT),
            'branding' => self::readJson(self::KEY_BRANDING),
            'seo' => self::readJson(self::KEY_SEO),
            'page' => self::page(),
            'page_revisions' => self::pageRevisionExport(),
            'page_library' => self::pageLibrary(),
            'section_library' => self::sectionLibrary(),
            'nav_promo' => self::readJson(self::KEY_NAV_PROMO),
            'footer' => self::readJson(self::KEY_FOOTER),
            'site_pages' => self::sitePageExport(),
            'site_page_history' => self::sitePageHistoryExport(),
            'email_history' => self::emailHistoryExport(),
            'media' => self::mediaExport(),
        ];
    }

    /**
     * Published site pages for the export: every managed key with a stored
     * override, in its stored (sanitized-on-write) form including title and
     * description metadata. Read through SitePages so chunked rows decode.
     */
    private static function sitePageExport(): array
    {
        $out = [];
        try {
            foreach (SitePages::storageKeys() as $key) {
                $payload = SitePages::storedPayload($key);
                if ($payload !== null) {
                    $out[$key] = $payload;
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    /**
     * Per-page snapshot lists for the export, newest first, keyed by page
     * key. Rows are exported as stored (each with id/at/label/payload).
     */
    private static function sitePageHistoryExport(): array
    {
        $out = [];
        try {
            foreach (SitePages::storageKeys() as $key) {
                $rows = SitePages::historyEntries($key);
                if ($rows === []) {
                    continue;
                }
                $out[$key] = $rows;
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    /**
     * Email template history for the export, keyed by template id. The
     * snapshots carry subject and message wording; the templates themselves
     * are core rows the reset never touches, so only the history needs to
     * travel.
     */
    private static function emailHistoryExport(): array
    {
        $out = [];
        try {
            foreach (AddonSetting::where('addon', self::ADDON)
                ->whereRaw('substr(setting, 1, ?) = ?', [strlen('email_history.'), 'email_history.'])
                ->pluck('setting') as $setting) {
                $templateId = (int) substr((string) $setting, strlen('email_history.'));
                if ($templateId < 1 || isset($out[$templateId])) {
                    continue;
                }
                $snapshots = EmailHistory::snapshots($templateId);
                if ($snapshots !== []) {
                    $out[$templateId] = $snapshots;
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    /**
     * The homepage revision list as stored (schema-1 rows with id/at/label/
     * document), so a full backup restores the History popover exactly.
     * Re-exported through pageRevisions for sanitization consistency.
     */
    private static function pageRevisionExport(): array
    {
        try {
            $rows = self::pageRevisions();
        } catch (\Throwable) {
            return [];
        }

        return ['schema' => self::SCHEMA, 'items' => $rows];
    }

    /**
     * Referenced uploaded media, listed (not inlined) so the import confirm
     * screen can tell the admin which branding/cloudzy files a full backup
     * expects to find in the target install. Full exports stay JSON-only.
     *
     * @return array<int, string>
     */
    private static function mediaExport(): array
    {
        $paths = [];
        try {
            foreach ([
                self::page(),
                self::pageLibrary(),
                self::sectionLibrary(),
                self::pageRevisions(),
                self::branding(),
                self::readJson(self::KEY_SEO),
                self::sitePageExport(),
                self::sitePageHistoryExport(),
            ] as $source) {
                self::collectMediaPaths($source, $paths);
            }
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_unique($paths));
    }

    /**
     * Walk a payload for branding/cloudzy/* string values (the same upload
     * folder Media's library lists) and collect them.
     *
     * @param  array<int, string>  $out
     */
    private static function collectMediaPaths(mixed $value, array &$out): void
    {
        if (is_string($value)) {
            $candidate = trim(str_replace('\\', '/', $value));
            if (str_contains($candidate, 'branding/cloudzy/')) {
                $slash = strrpos($candidate, 'branding/cloudzy/');
                $path = substr($candidate, (int) $slash);
                if (preg_match('#^branding/cloudzy/[A-Za-z0-9._-]+$#', $path) === 1) {
                    $out[] = $path;
                }
            }

            return;
        }
        if (! is_array($value)) {
            return;
        }
        foreach ($value as $child) {
            self::collectMediaPaths($child, $out);
        }
    }

    public static function isValidPageExport(array $data): bool
    {        if (! self::payloadWithinLimits($data, self::MAX_IMPORT_BYTES)
            || ($data['addon'] ?? null) !== self::ADDON
            || ($data['kind'] ?? null) !== 'cloudzy-page'
            || ($data['schema'] ?? null) !== 1
            || ! is_string($data['name'] ?? null)
            || trim($data['name']) === ''
            || mb_strlen(trim($data['name'])) > 60
            || ! is_array($data['page'] ?? null)
            || (array_key_exists('schema', $data['page']) && $data['page']['schema'] !== Page::SCHEMA)
            || ! is_array($data['page']['sections'] ?? null)
            || count($data['page']['sections']) > 40) {
            return false;
        }
        foreach ($data['page']['sections'] as $section) {
            if (! is_array($section)) {
                return false;
            }
        }

        return true;
    }

    public static function isValidSectionExport(array $data): bool
    {
        if (! self::payloadWithinLimits($data, self::MAX_IMPORT_BYTES)
            || ($data['addon'] ?? null) !== self::ADDON
            || ($data['kind'] ?? null) !== 'cloudzy-section'
            || ($data['schema'] ?? null) !== 1
            || ! is_string($data['name'] ?? null)
            || trim($data['name']) === ''
            || mb_strlen(trim($data['name'])) > 60
            || ! is_array($data['section'] ?? null)) {
            return false;
        }

        $section = $data['section'];
        if (! is_string($section['layout'] ?? null)
            || ! in_array($section['layout'], Page::LAYOUTS, true)
            || ! is_array($section['columns'] ?? null)) {
            return false;
        }

        return self::sanitizeLibrarySection($section) !== null;
    }

    /** @return array<string, array{label: string, saved_at: string, document: array<string, mixed>}>|null */
    private static function sanitizePageLibraryPayload(mixed $payload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }
        $out = [];
        foreach ($payload as $name => $row) {
            if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 60
                || ! is_array($row) || ! is_array($row['document'] ?? null)) {
                return null;
            }
            $document = $row['document'];
            if ((array_key_exists('schema', $document) && $document['schema'] !== Page::SCHEMA)
                || ! is_array($document['sections'] ?? null) || count($document['sections']) > 40) {
                return null;
            }
            $out[$name] = [
                'label' => mb_substr((string) ($row['label'] ?? $name), 0, 60),
                'saved_at' => is_string($row['saved_at'] ?? null) ? $row['saved_at'] : date('c'),
                'document' => Page::sanitize($document),
            ];
        }

        return $out;
    }

    /** @return array<string, array{label: string, saved_at: string, section: array<string, mixed>}>|null */
    private static function sanitizeSectionLibraryPayload(mixed $payload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }
        $out = [];
        foreach ($payload as $name => $row) {
            if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 60
                || ! is_array($row) || ! is_array($row['section'] ?? null)) {
                return null;
            }
            $rawSection = $row['section'];
            if (! is_string($rawSection['layout'] ?? null)
                || ! in_array($rawSection['layout'], Page::LAYOUTS, true)
                || ! is_array($rawSection['columns'] ?? null)) {
                return null;
            }
            $section = self::sanitizeLibrarySection($rawSection);
            if ($section === null) {
                return null;
            }
            $out[$name] = [
                'label' => mb_substr((string) ($row['label'] ?? $name), 0, 60),
                'saved_at' => is_string($row['saved_at'] ?? null) ? $row['saved_at'] : date('c'),
                'section' => $section,
            ];
        }

        return $out;
    }

    public static function isValidFullExport(array $data): bool
    {
        if (! self::payloadWithinLimits($data, self::MAX_IMPORT_BYTES)
            || ($data['addon'] ?? null) !== self::ADDON
            || ($data['schema'] ?? null) !== self::SCHEMA
            || (array_key_exists('kind', $data) && $data['kind'] !== 'cloudzy-studio')
            || ! is_array($data['style'] ?? null)) {
            return false;
        }
        $presentSettings = 0;
        foreach (['styles', 'layout', 'branding', 'seo', 'page'] as $key) {
            if (array_key_exists($key, $data)) {
                $presentSettings++;
                if (! is_array($data[$key])) {
                    return false;
                }
            }
        }
        if ($presentSettings < 2) {
            return false;
        }
        if (array_key_exists('page_library', $data) && self::sanitizePageLibraryPayload($data['page_library']) === null) {
            return false;
        }
        if (array_key_exists('section_library', $data) && self::sanitizeSectionLibraryPayload($data['section_library']) === null) {
            return false;
        }
        if ($data['style'] !== [] && ((array_key_exists('schema', $data['style']) && $data['style']['schema'] !== self::SCHEMA)
            || ! is_string($data['style']['preset'] ?? null)
            || ! isset(Style::presets()[$data['style']['preset']])
            || ! is_array($data['style']['inputs'] ?? null)
            || ! is_array($data['style']['overrides']['light'] ?? null)
            || ! is_array($data['style']['overrides']['dark'] ?? null))) {
            return false;
        }
        if (array_key_exists('decoration', $data)
            && (! is_array($data['decoration'])
                || (array_key_exists('schema', $data['decoration']) && $data['decoration']['schema'] !== self::SCHEMA)
                || ! in_array($data['decoration']['decoration'] ?? null, Decoration::VALUES, true))) {
            return false;
        }
        if (isset($data['page']) && $data['page'] !== []) {
            if ((array_key_exists('schema', $data['page']) && $data['page']['schema'] !== Page::empty()['schema'])
                || ! is_array($data['page']['sections'] ?? null)
                || count($data['page']['sections']) > 40) {
                return false;
            }
            foreach ($data['page']['sections'] as $section) {
                if (! is_array($section)) {
                    return false;
                }
            }
        }
        if (isset($data['layout']) && $data['layout'] !== [] && ! self::validLayoutPayload($data['layout'])) {
            return false;
        }
        if (array_key_exists('styles', $data)) {
            if (array_key_exists('schema', $data['styles']) && $data['styles']['schema'] !== self::SCHEMA) {
                return false;
            }
            $savedStyles = $data['styles']['styles'] ?? $data['styles'];
            if (! is_array($savedStyles)) {
                return false;
            }
            foreach ($savedStyles as $name => $saved) {
                if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 60
                    || ! is_array($saved) || ! is_array($saved['inputs'] ?? null)
                    || (array_key_exists('overrides', $saved) && ! is_array($saved['overrides']))
                    || (is_array($saved['overrides'] ?? null) && array_key_exists('light', $saved['overrides']) && ! is_array($saved['overrides']['light']))
                    || (is_array($saved['overrides'] ?? null) && array_key_exists('dark', $saved['overrides']) && ! is_array($saved['overrides']['dark']))) {
                    return false;
                }
            }
        }
        if (array_key_exists('seo', $data)) {
            if (array_key_exists('schema', $data['seo']) && $data['seo']['schema'] !== self::SCHEMA) {
                return false;
            }
            if (array_key_exists('seo', $data['seo'])) {
                if (! is_array($data['seo']['seo'])) {
                    return false;
                }
                foreach ($data['seo']['seo'] as $fields) {
                    if (! is_array($fields)) {
                        return false;
                    }
                }
            }
        }
        foreach (['nav_promo', 'footer'] as $key) {
            if (array_key_exists($key, $data) && ! is_array($data[$key])) {
                return false;
            }
        }
        // Site-page coverage (site_pages, site_page_history, page_revisions,
        // email_history, media) is OPTIONAL: exports written before the
        // addon covered pages and email history stay importable. Present
        // keys must have their documented shapes.
        foreach (['site_page_history', 'email_history', 'media'] as $key) {
            if (array_key_exists($key, $data) && ! is_array($data[$key])) {
                return false;
            }
        }
        if (array_key_exists('page_revisions', $data)
            && (! is_array($data['page_revisions'])
                || (array_key_exists('schema', $data['page_revisions']) && $data['page_revisions']['schema'] !== self::SCHEMA)
                || ! is_array($data['page_revisions']['items'] ?? null))) {
            return false;
        }
        if (array_key_exists('site_pages', $data)) {
            if (! is_array($data['site_pages'])) {
                return false;
            }
            foreach ($data['site_pages'] as $key => $payload) {
                if (! is_string($key) || ! SitePages::isStorageKey($key) || trim($key) === '' || mb_strlen($key) > 80 || ! is_array($payload)) {
                    return false;
                }
                if (is_array($payload['document'] ?? null)) {
                    if (! is_array($payload['document']['sections'] ?? null)
                        || count($payload['document']['sections']) > 40) {
                        return false;
                    }
                    foreach ($payload['document']['sections'] as $section) {
                        if (! is_array($section)) {
                            return false;
                        }
                    }
                } elseif (($payload['document'] ?? null) !== null) {
                    return false;
                }
            }
        }
        if (array_key_exists('site_page_history', $data)) {
            foreach ($data['site_page_history'] as $key => $rows) {
                if (! is_string($key) || ! SitePages::isStorageKey($key) || trim($key) === '' || mb_strlen($key) > 80 || ! is_array($rows)) {
                    return false;
                }
                foreach ($rows as $row) {
                    // A null payload records the "no override yet" state and
                    // is a valid snapshot.
                    if (! is_array($row) || ! is_string($row['id'] ?? null)) {
                        return false;
                    }
                    if (is_array($row['payload'] ?? null)
                        && ! is_array($row['payload']['document'] ?? null)) {
                        return false;
                    }
                    if (($row['payload'] ?? null) !== null && ! is_array($row['payload'])) {
                        return false;
                    }
                }
            }
        }
        if (array_key_exists('email_history', $data)) {
            foreach ($data['email_history'] as $templateId => $snapshots) {
                if (! is_numeric($templateId) || preg_match('/^[1-9][0-9]*$/', (string) $templateId) !== 1 || (int) $templateId < 1 || ! is_array($snapshots)) {
                    return false;
                }
                foreach ($snapshots as $snapshot) {
                    if (! is_array($snapshot)
                        || ! is_string($snapshot['id'] ?? null)
                        || ! is_string($snapshot['subject'] ?? null)
                        || ! is_string($snapshot['message'] ?? null)) {
                        return false;
                    }
                }
            }
        }
        if (array_key_exists('media', $data)) {
            foreach ($data['media'] as $path) {
                if (! is_string($path) || preg_match('#^branding/cloudzy/[A-Za-z0-9._-]+$#', $path) !== 1) {
                    return false;
                }
            }
        }
        return true;
    }

    /** Apply supplied settings atomically; omitted fields remain unchanged. */
    public static function importAll(array $data): bool
    {
        if (! self::isValidFullExport($data)) {
            return false;
        }
        SitePages::withLockedKeys(self::sitePageLockKeys($data), static function () use ($data): void {
            DB::transaction(function () use ($data): void {
            $style = $data['style'];
            if ($style !== []) {
                $current = self::style();
                self::saveStyle(
                    (string) ($style['preset'] ?? $current['preset']),
                    array_replace($current['inputs'], $style['inputs'] ?? []),
                    array_replace($current['overrides']['light'], $style['overrides']['light'] ?? []),
                    array_replace($current['overrides']['dark'], $style['overrides']['dark'] ?? [])
                );
            }
            if (array_key_exists('decoration', $data)) {
                self::saveDecoration($data['decoration']['decoration'] ?? 'default');
            }
            if (array_key_exists('styles', $data)) {
                $styles = $data['styles']['styles'] ?? $data['styles'];
                $clean = [];
                foreach ($styles as $name => $saved) {
                    $clean[mb_substr($name, 0, 60)] = [
                        'inputs' => Style::sanitizeInputs($saved['inputs']),
                        'overrides' => [
                            'light' => self::sanitizeOverrides(is_array($saved['overrides']['light'] ?? null) ? $saved['overrides']['light'] : []),
                            'dark' => self::sanitizeOverrides(is_array($saved['overrides']['dark'] ?? null) ? $saved['overrides']['dark'] : []),
                        ],
                        'saved_at' => is_string($saved['saved_at'] ?? null) ? $saved['saved_at'] : date('c'),
                    ];
                }
                self::writeJson(self::KEY_STYLES, ['schema' => self::SCHEMA, 'styles' => $clean]);
            }
            if (array_key_exists('layout', $data)) {
                self::saveLayout($data['layout'] === [] ? [] : array_replace(self::layout(), $data['layout']));
            }
            if (array_key_exists('branding', $data)) {
                self::saveBranding($data['branding'] === [] ? [] : array_replace(self::branding(), $data['branding']));
            }
            if (array_key_exists('seo', $data)) {
                $seo = is_array($data['seo']['seo'] ?? null) ? $data['seo']['seo'] : [];
                $cleanSeo = [];
                foreach ($seo as $key => $fields) {
                    if (is_string($key) && Pages::find($key) !== null && is_array($fields)) {
                        $entry = self::sanitizeSeoFields($fields);
                        if ($entry !== []) {
                            $cleanSeo[$key] = $entry;
                        }
                    }
                }
                self::writeJson(self::KEY_SEO, ['schema' => self::SCHEMA, 'seo' => $cleanSeo]);
            }
            if (array_key_exists('page', $data)) {
                self::replacePage($data['page'], 'Saved before configuration import');
            }
            if (array_key_exists('page_revisions', $data)) {
                $rows = [];
                foreach ((array) ($data['page_revisions']['items'] ?? []) as $row) {
                    if (! is_array($row) || ! is_array($row['document'] ?? null)) {
                        continue;
                    }
                    $rows[] = [
                        'id' => preg_match('/^[a-f0-9]{12}$/', (string) ($row['id'] ?? '')) === 1
                            ? (string) $row['id'] : bin2hex(random_bytes(6)),
                        'at' => is_string($row['at'] ?? null) ? $row['at'] : date('c'),
                        'label' => mb_substr((string) ($row['label'] ?? 'Saved page'), 0, 60),
                        'document' => Page::sanitize($row['document']),
                    ];
                }
                self::writeJson(self::KEY_PAGE_REVISIONS, ['schema' => self::SCHEMA, 'items' => array_slice($rows, 0, self::MAX_PAGE_REVISIONS)]);
            }
            if (array_key_exists('site_pages', $data)) {
                foreach ($data['site_pages'] as $pageKey => $payload) {
                    if (! is_string($pageKey) || ! SitePages::isStorageKey($pageKey) || ! is_array($payload)) {
                        continue;
                    }
                    if (! is_array($payload['document'] ?? null)) {
                        // A null document records the reset state: drop the override.
                        SitePages::reset($pageKey);
                        continue;
                    }
                    SitePages::save($pageKey, [
                        'title' => $payload['title'] ?? '',
                        'description' => $payload['description'] ?? '',
                        'document' => $payload['document'],
                    ]);
                }
            }
            if (array_key_exists('site_page_history', $data)) {
                foreach ($data['site_page_history'] as $pageKey => $rows) {
                    if (! is_string($pageKey) || ! SitePages::isStorageKey($pageKey) || ! is_array($rows)) {
                        continue;
                    }
                    self::importSitePageHistory($pageKey, $rows);
                }
            }
            if (array_key_exists('email_history', $data)) {
                foreach ($data['email_history'] as $templateId => $snapshots) {
                    if (! is_numeric($templateId) || ! is_array($snapshots)) {
                        continue;
                    }
                    self::importEmailHistory((int) $templateId, $snapshots);
                }
            }
            if (array_key_exists('page_library', $data)) {
                self::writeJson(self::KEY_PAGE_LIBRARY, self::sanitizePageLibraryPayload($data['page_library']) ?? []);
            }
            if (array_key_exists('section_library', $data)) {
                self::writeJson(self::KEY_SECTION_LIBRARY, self::sanitizeSectionLibraryPayload($data['section_library']) ?? []);
            }
            if (array_key_exists('nav_promo', $data)) {
                $rawPromo = $data['nav_promo'];
                $promo = array_key_exists('nav_promo', $rawPromo) ? $rawPromo['nav_promo'] : array_diff_key($rawPromo, ['schema' => true]);
                if (is_array($promo) && $promo !== []) {
                    self::saveNavPromo($promo);
                } else {
                    // An empty export section means the shipped defaults, not a hidden card.
                    self::deleteJson(self::KEY_NAV_PROMO);
                }
            }
            if (array_key_exists('footer', $data)) {
                $rawFooter = $data['footer'];
                $footer = array_key_exists('footer', $rawFooter) ? $rawFooter['footer'] : $rawFooter;
                self::saveFooter(is_array($footer) ? $footer : []);
            }
            SitePages::refreshHeldLocks();
            });
        });
        ThemeService::clearCache();
        self::clearCache();
        return true;
    }

    /** @return array<int, string> */
    private static function sitePageLockKeys(array $data): array
    {
        $keys = [];
        foreach (['site_pages', 'site_page_history'] as $section) {
            $rows = is_array($data[$section] ?? null) ? $data[$section] : [];
            foreach (array_keys($rows) as $key) {
                if (is_string($key) && SitePages::isStorageKey($key)) {
                    $keys[] = $key;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * Restore one site page's snapshot list from an export. Rows are
     * re-sanitized and re-capped through SitePages::revisions()'s shape;
     * anything malformed is dropped rather than poisoning the row.
     *
     * @param  array<int, mixed>  $rows
     */
    private static function importSitePageHistory(string $pageKey, array $rows): void
    {
        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $payload = array_key_exists('payload', $row) && is_array($row['payload'])
                ? SitePages::sanitize($row['payload'])
                : null;
            $items[] = [
                'id' => preg_match('/^[a-f0-9]{12}$/', (string) ($row['id'] ?? '')) === 1
                    ? (string) $row['id'] : bin2hex(random_bytes(6)),
                'at' => is_string($row['at'] ?? null) ? $row['at'] : date('c'),
                'label' => mb_substr((string) ($row['label'] ?? 'Saved page'), 0, 60),
                'payload' => $payload,
            ];
            if (count($items) >= SitePages::MAX_HISTORY) {
                break;
            }
        }
        if ($items === []) {
            return;
        }
        SitePages::restoreHistoryItems($pageKey, $items);
    }

    /**
     * Restore one template's exact history through EmailHistory's own limits
     * and chunked writer. Any rejected row/storage failure aborts the enclosing
     * Settings transaction instead of silently leaving a partial backup.
     *
     * @param array<int, mixed> $snapshots
     */
    private static function importEmailHistory(int $templateId, array $snapshots): void
    {
        if ($templateId < 1) {
            throw new \DomainException('The email history template ID is invalid; no configuration changes were committed.');
        }
        try {
            EmailHistory::restoreSnapshots($templateId, $snapshots);
        } catch (\InvalidArgumentException|\LengthException $exception) {
            throw new \DomainException(
                'Email history for template #'.$templateId.' could not be restored: '.$exception->getMessage().' No configuration changes were committed.',
                0,
                $exception
            );
        } catch (\Throwable $exception) {
            throw new \DomainException(
                'Email history for template #'.$templateId.' could not be stored; no configuration changes were committed.',
                0,
                $exception
            );
        }
    }

    public static function resetAll(): void
    {
        AddonSetting::where('addon', self::ADDON)->delete();
        ThemeService::clearCache();
        self::clearCache();
    }

    /**
     * What the admin screens report about the installation.
     *
     * @return array<int, array{label: string, ok: bool, detail: string}>
     */
    public static function diagnostics(): array
    {
        $slug = '';
        try {
            $slug = app(\App\Services\ThemeManager::class)->getActiveSlug();
        } catch (\Throwable) {
        }
        $style = self::style();
        $presets = Style::presets();
        $modified = count($style['overrides']['light']) + count($style['overrides']['dark']);
        $settingsReadable = false;
        try {
            $settingsReadable = AddonSetting::where('addon', self::ADDON)->exists();
        } catch (\Throwable) {
        }

        return [
            ['label' => 'Cloudzy theme active', 'ok' => $slug === 'cloudzy', 'detail' => $slug !== '' ? $slug : 'unknown'],
            ['label' => 'Active style', 'ok' => true, 'detail' => ($presets[$style['preset']]['name'] ?? $style['preset']).($modified > 0 ? ' · '.$modified.' token overrides' : '')],
            ['label' => 'Settings readable', 'ok' => $settingsReadable, 'detail' => 'addon_settings'],
            ['label' => 'Target PNLCS release', 'ok' => true, 'detail' => '1.38.x–1.40.x (1.40.0 reviewed; theme declares >=1.37 <2)'],
        ];
    }

    // ── internals ────────────────────────────────────────────────────────

    /**
     * Keep an old token override only when it still differs from what the
     * engine now generates — otherwise it would fight the generator or be
     * a no-op. This is what makes an upgraded install keep the admin's
     * hand-tuned colours.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, string>  $generated
     * @return array<string, string>
     */
    private static function carryOver(array $old, array $generated): array
    {
        $kept = [];
        foreach ($old as $key => $value) {
            if (! is_string($key) || ! is_string($value) || ! isset($generated[$key])) {
                continue;
            }
            if (Style::tokenIsValid($key, $value) && trim($value) !== $generated[$key]) {
                $kept[$key] = trim($value);
            }
        }

        return $kept;
    }

    /**
     * A row of the old cloudzy_looks table, converted into a schema-2 saved
     * style. Old token edits are carried over when they still differ from
     * the engine's output, exactly like the settings migration.
     *
     * @param  array<string, mixed>  $item
     * @return array{name: string, style: array{inputs: array<string, mixed>, overrides: array{light: array<string, string>, dark: array<string, string>}, saved_at: string}}|null
     */
    private static function convertLegacyLook(array $item): ?array
    {
        $name = mb_substr(trim((string) ($item['name'] ?? '')), 0, 60);
        $payload = is_array($item['payload'] ?? null) ? $item['payload'] : [];
        $appearance = is_array($payload['appearance'] ?? null) ? $payload['appearance'] : [];
        if ($name === '' || $appearance === []) {
            return null;
        }

        $oldPreset = is_string($appearance['preset'] ?? null) ? $appearance['preset'] : 'cumulus';
        $preset = Style::OLD_PRESET_MAP[$oldPreset] ?? 'clearwater';
        $inputs = Style::presetInputs($preset);
        $oldLight = is_array($appearance['overrides'] ?? null) ? $appearance['overrides'] : [];
        foreach (['primary', 'accent'] as $key) {
            if (is_string($oldLight[$key] ?? null) && Palette::normalize($oldLight[$key]) !== null) {
                $inputs[$key] = Palette::normalize($oldLight[$key]);
            }
        }

        return [
            'name' => $name,
            'style' => [
                'inputs' => Style::sanitizeInputs($inputs),
                'overrides' => [
                    'light' => self::carryOver($oldLight, Style::generate($inputs, 'light')),
                    'dark' => self::carryOver(
                        is_array($appearance['dark_overrides'] ?? null) ? $appearance['dark_overrides'] : [],
                        Style::generate($inputs, 'dark')
                    ),
                ],
                'saved_at' => is_string($item['saved_at'] ?? null) ? $item['saved_at'] : date('c'),
            ],
        ];
    }

    /**
     * @return array{schema: int, preset: string, inputs: array<string, mixed>, overrides: array{light: array<string, string>, dark: array<string, string>}, tokens: array{light: array<string, string>, dark: array<string, string>}}
     */
    private static function resolveStyle(array $raw): array
    {
        $presets = Style::presets();
        $preset = isset($presets[$raw['preset'] ?? null]) ? (string) $raw['preset'] : 'clearwater';
        $inputs = Style::sanitizeInputs(array_replace(Style::presetInputs($preset), is_array($raw['inputs'] ?? null) ? $raw['inputs'] : []));
        $overrides = [
            'light' => self::sanitizeOverrides(is_array($raw['overrides']['light'] ?? null) ? $raw['overrides']['light'] : []),
            'dark' => self::sanitizeOverrides(is_array($raw['overrides']['dark'] ?? null) ? $raw['overrides']['dark'] : []),
        ];

        return [
            'schema' => self::SCHEMA,
            'preset' => $preset,
            'inputs' => $inputs,
            'overrides' => $overrides,
            'tokens' => [
                'light' => Style::resolve($inputs, 'light', $overrides['light']),
                'dark' => Style::resolve($inputs, 'dark', $overrides['dark']),
            ],
        ];
    }

    /**
     * Normalise a raw layout payload against the whitelist. rail is always
     * DERIVED from the sidebar mode (full = off), and sticky is always on:
     * the toggle was removed, the key survives for back-compat with old
     * stored rows and full exports.
     *
     * The three guest_* overrides are validated like the main enums and
     * default to null (inherit the main value). With $guest the non-empty
     * ones replace the main navigation/mode/footer, rail is re-derived, and
     * `audience` names the variant ('guest'|'client'). Legacy rows without
     * the guest keys resolve unchanged — they simply inherit everything.
     *
     * @param  array<string, mixed>  $raw
     * @return array{navigation: string, side: string, mode: string, rail: bool, density: string, condensed: bool, sticky: bool, footer: string, boxed: bool, guest_navigation: string|null, guest_mode: string|null, guest_footer: string|null, audience: string}
     */
    public static function resolveLayout(array $raw, bool $guest = false): array
    {
        $layout = self::LAYOUT_DEFAULTS;
        $layout['navigation'] = in_array($raw['navigation'] ?? '', ['sidebar', 'topbar'], true) ? $raw['navigation'] : 'sidebar';
        $layout['side'] = in_array($raw['side'] ?? '', ['left', 'right'], true) ? $raw['side'] : 'left';

        // Sidebar mode. New explicit `mode` wins; legacy installs only have the
        // `rail` boolean, so map rail=off -> full (no collapse control),
        // rail=on -> rail (collapsible, starts expanded). `collapsed` starts
        // the visitor on the slim rail. `dual` is the icon rail plus a
        // contextual second column (the old pre-1.0 dual sidebar). When
        // neither key is present (a fresh/empty save) fall through to the
        // documented default instead of assuming a legacy rail existed.
        $mode = $raw['mode'] ?? null;
        if (! in_array($mode, ['full', 'rail', 'collapsed', 'dual'], true)) {
            $mode = array_key_exists('rail', $raw)
                ? ((bool) $raw['rail'] ? 'rail' : 'full')
                : self::LAYOUT_DEFAULTS['mode'];
        }
        $layout['mode'] = $mode;
        // Derived boolean consumed by the existing data-cz-rail / CSS contract:
        // full = no rail behaviour; rail/collapsed/dual enable the slim rail.
        $layout['rail'] = $mode !== 'full';

        $layout['density'] = in_array($raw['density'] ?? '', ['comfortable', 'compact'], true) ? $raw['density'] : 'comfortable';
        $layout['condensed'] = array_key_exists('condensed', $raw) ? (bool) $raw['condensed'] : false;
        // Sticky sidebar is core Cloudzy behavior and no longer an admin toggle;
        // force it on regardless of any previously-saved value. The key is kept
        // in the schema for back-compat with old stored rows/exports.
        $layout['sticky'] = true;
        $layout['footer'] = in_array($raw['footer'] ?? '', ['standard', 'minimal'], true) ? $raw['footer'] : 'standard';
        $layout['boxed'] = array_key_exists('boxed', $raw) ? (bool) $raw['boxed'] : false;

        // Per-audience overrides, validated against the same enums as the
        // main keys; anything else falls back to null (inherit the main).
        $layout['guest_navigation'] = in_array($raw['guest_navigation'] ?? '', ['sidebar', 'topbar'], true)
            ? $raw['guest_navigation'] : null;
        $layout['guest_mode'] = in_array($raw['guest_mode'] ?? '', ['full', 'rail', 'collapsed', 'dual'], true)
            ? $raw['guest_mode'] : null;
        $layout['guest_footer'] = in_array($raw['guest_footer'] ?? '', ['standard', 'minimal'], true)
            ? $raw['guest_footer'] : null;

        if ($guest) {
            if ($layout['guest_navigation'] !== null) {
                $layout['navigation'] = $layout['guest_navigation'];
            }
            if ($layout['guest_mode'] !== null) {
                $layout['mode'] = $layout['guest_mode'];
                $layout['rail'] = $layout['mode'] !== 'full';
            }
            if ($layout['guest_footer'] !== null) {
                $layout['footer'] = $layout['guest_footer'];
            }
        }
        $layout['audience'] = $guest ? 'guest' : 'client';

        return $layout;
    }

    /**
     * @return array{name: string, mark: string, tagline: string, logo: string, logo_url: string}
     */
    private static function resolveBranding(array $raw): array
    {
        // One sanitizer for save, import and read: Branding::sanitize() keeps
        // the four known fields, collapses whitespace, and only stores an
        // https logo URL or a path inside the upload folder (Brand controller
        // uploads). The derived first-letter mark and the public logo URL are
        // layered on top.
        $clean = Branding::sanitize($raw);
        $name = $clean['name'];
        $mark = $clean['mark'];
        if ($mark === '' && $name !== '') {
            $mark = mb_substr($name, 0, 1);
        }
        $logo = $clean['logo'];

        return [
            'name' => $name,
            'mark' => $mark,
            'tagline' => $clean['tagline'],
            'logo' => $logo,
            'logo_url' => $logo !== '' ? Branding::assetUrl($logo) : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{title: string, description: string, image: string}|array{}
     */
    public static function sanitizeSeoFields(array $fields): array
    {
        $entry = ['title' => '', 'description' => '', 'image' => ''];
        $title = is_scalar($fields['title'] ?? null) ? trim((string) $fields['title']) : '';
        $description = is_scalar($fields['description'] ?? null) ? trim((string) $fields['description']) : '';
        $image = is_scalar($fields['image'] ?? null) ? trim((string) $fields['image']) : '';
        if ($title !== '') {
            $entry['title'] = mb_substr($title, 0, 160);
        }
        if ($description !== '') {
            $entry['description'] = mb_substr($description, 0, 300);
        }
        $isHttpImage = preg_match('#^https?://#i', $image) === 1;
        $isLocalImage = str_starts_with($image, '/') && ! str_starts_with($image, '//');
        if ($image !== '' && ($isHttpImage || $isLocalImage)) {
            $entry['image'] = mb_substr($image, 0, 500);
        }
        if ($entry['title'] === '' && $entry['description'] === '' && $entry['image'] === '') {
            return [];
        }

        return $entry;
    }

    /**
     * Keep only known keys with values the validator accepts.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, string>
     */
    private static function sanitizeOverrides(array $overrides): array
    {
        $clean = [];
        foreach (Style::allTokenKeys() as $key) {
            if (isset($overrides[$key]) && is_string($overrides[$key]) && Style::tokenIsValid($key, $overrides[$key])) {
                $clean[$key] = trim($overrides[$key]);
            }
        }

        return $clean;
    }

    /**
     * One-time conversion of a schema-1 install. Reads the old appearance /
     * layout / branding rows, maps them into the schema-2 keys and marks the
     * work done. The old rows are left in place so a rollback can still read
     * them. Runs at most once: the marker short-circuits every later call.
     *
     * @return array{style: array<string, mixed>}
     */
    private static function migrateLegacy(): array
    {
        $all = self::settingsMap();
        $rawStyle = self::decode($all[self::KEY_STYLE] ?? null);
        if (($rawStyle['schema'] ?? null) === self::SCHEMA || ($all[self::KEY_LEGACY] ?? null) === '1') {
            return ['style' => $rawStyle ?: []];
        }

        $legacyAppearance = self::decode($all['appearance'] ?? null);
        $legacyLayout = self::decode($all['layout'] ?? null);
        $legacyBranding = self::decode($all['branding'] ?? null);
        $hasLegacy = $legacyAppearance !== [] || $legacyLayout !== [] || $legacyBranding !== [];

        // Style: map the old preset, adopt its brand colours as inputs, and
        // keep every old override that still differs from the new generator.
        $oldPreset = is_string($legacyAppearance['preset'] ?? null) ? $legacyAppearance['preset'] : 'cumulus';
        $preset = Style::OLD_PRESET_MAP[$oldPreset] ?? 'clearwater';
        $inputs = Style::presetInputs($preset);
        $oldLight = is_array($legacyAppearance['overrides'] ?? null) ? $legacyAppearance['overrides'] : [];
        $oldDark = is_array($legacyAppearance['dark_overrides'] ?? null) ? $legacyAppearance['dark_overrides'] : [];
        foreach (['primary', 'accent'] as $key) {
            if (is_string($oldLight[$key] ?? null) && Palette::normalize($oldLight[$key]) !== null) {
                $inputs[$key] = Palette::normalize($oldLight[$key]);
            }
        }
        if (is_string($legacyAppearance['brand_color'] ?? null) && Palette::normalize($legacyAppearance['brand_color']) !== null) {
            $inputs['primary'] = Palette::normalize($legacyAppearance['brand_color']);
        }

        $newLight = Style::generate($inputs, 'light');
        $newDark = Style::generate($inputs, 'dark');

        $style = [
            'schema' => self::SCHEMA,
            'preset' => $preset,
            'inputs' => Style::sanitizeInputs($inputs),
            'overrides' => [
                'light' => self::carryOver($oldLight, $newLight),
                'dark' => self::carryOver($oldDark, $newDark),
            ],
        ];

        // Layout: legacy rail collapse maps to the collapsible rail mode.
        $layout = ['schema' => self::SCHEMA] + self::LAYOUT_DEFAULTS;
        $layout['navigation'] = 'sidebar';
        $layout['density'] = ($legacyLayout['density'] ?? null) === 'compact' ? 'compact' : 'comfortable';
        $layout['side'] = ($legacyLayout['position'] ?? null) === 'right' ? 'right' : 'left';
        // Sticky is always-on core Cloudzy behavior (toggle removed).
        $layout['sticky'] = true;
        $layout['footer'] = ($legacyLayout['footer'] ?? null) === 'minimal' ? 'minimal' : 'standard';
        $layout['boxed'] = ($legacyLayout['content_width'] ?? null) === 'boxed';
        $layout['condensed'] = ($legacyLayout['header'] ?? null) === 'minimal';
        $layout['mode'] = 'rail';
        $layout['rail'] = true; // rail collapse is always available

        // Branding: same four fields survive, context extras are dropped.
        $branding = ['schema' => self::SCHEMA];
        foreach (['name', 'mark', 'tagline', 'logo'] as $key) {
            if (isset($legacyBranding[$key]) && is_scalar($legacyBranding[$key])) {
                $branding[$key] = trim((string) $legacyBranding[$key]);
            }
        }

        self::writeJson(self::KEY_STYLE, $style);
        self::writeJson(self::KEY_LAYOUT, $layout);
        self::writeJson(self::KEY_BRANDING, $branding);
        if (! $hasLegacy) {
            // Fresh install: write the defaults so the marker row exists and
            // this pass never runs again.
            self::writeJson(self::KEY_LAYOUT, ['schema' => self::SCHEMA] + self::LAYOUT_DEFAULTS);
            self::writeJson(self::KEY_BRANDING, ['schema' => self::SCHEMA] + self::BRANDING_DEFAULTS);
        }
        try {
            AddonSetting::setSetting(self::ADDON, self::KEY_LEGACY, '1');
        } catch (\Throwable) {
        }

        return ['style' => $style];
    }

    /** @return array<string, mixed> */
    private static function readJson(string $key): array
    {
        $storageLimit = $key === self::KEY_PAGE ? self::MAX_IMPORT_BYTES : self::MAX_LIBRARY_STORAGE_BYTES;

        return StoredJson::readFromMap(
            $key,
            self::settings(),
            StoredJson::CHUNK_SUFFIX,
            StoredJson::CHUNK_MANIFEST,
            $storageLimit,
            self::MAX_JSON_CHUNKS,
            self::MAX_IMPORT_DEPTH,
            true,
            [
                'manifest' => 'Cloudzy Studio stored document manifest is invalid.',
                'incomplete' => 'Cloudzy Studio stored document is incomplete.',
                'exceeds' => 'Cloudzy Studio stored document exceeds its limit.',
                'integrity' => 'Cloudzy Studio stored document failed integrity validation.',
                'json' => 'Cloudzy Studio stored document is not valid JSON.',
            ]
        );
    }

    /** @return array<string, mixed> */
    private static function decode(mixed $raw): array
    {
        if (! is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true, self::MAX_IMPORT_DEPTH);
        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, mixed> $value */
    private static function writeJson(string $key, array $value): void
    {
        $json = StoredJson::encode($value, self::MAX_IMPORT_DEPTH, 'Cloudzy Studio data cannot be encoded as bounded JSON.');
        $chunkable = in_array($key, [self::KEY_STYLE, self::KEY_STYLES, self::KEY_PAGE, self::KEY_PAGE_REVISIONS, self::KEY_PAGE_LIBRARY, self::KEY_SECTION_LIBRARY], true);
        $storageLimit = $key === self::KEY_PAGE ? self::MAX_IMPORT_BYTES : self::MAX_LIBRARY_STORAGE_BYTES;
        if (strlen($json) > $storageLimit) {
            throw new \LengthException('Cloudzy Studio document exceeds the storage limit.');
        }

        StoredJson::write(
            self::ADDON,
            $key,
            $json,
            StoredJson::CHUNK_SUFFIX,
            StoredJson::CHUNK_MANIFEST,
            StoredJson::CHUNK_BYTES,
            StoredJson::MAX_ENCRYPTED_BYTES,
            $chunkable,
            'Cloudzy Studio value exceeds the encrypted addon_settings TEXT limit.',
            'Cloudzy Studio document could not be chunked safely.',
            'Cloudzy Studio value exceeds the encrypted addon_settings TEXT limit.'
        );
        ThemeService::clearCache();
        self::clearCache();
    }

    private static function deleteJson(string $key): void
    {
        StoredJson::delete(self::ADDON, $key, StoredJson::CHUNK_SUFFIX);
        ThemeService::clearCache();
        self::clearCache();
    }

    private static function payloadWithinLimits(array $payload, int $maxBytes): bool
    {
        try {
            $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR, self::MAX_IMPORT_DEPTH);
        } catch (\JsonException) {
            return false;
        }
        return strlen($encoded) <= $maxBytes;
    }

    /** @param array<string, mixed> $layout */
    private static function validLayoutPayload(array $layout): bool
    {
        if (array_key_exists('schema', $layout) && $layout['schema'] !== self::SCHEMA) {
            return false;
        }
        foreach ([
            'navigation' => ['sidebar', 'topbar'],
            'side' => ['left', 'right'],
            'mode' => ['full', 'rail', 'collapsed', 'dual'],
            'density' => ['comfortable', 'compact'],
            'footer' => ['standard', 'minimal'],
        ] as $key => $allowed) {
            if (array_key_exists($key, $layout) && ! in_array($layout[$key], $allowed, true)) {
                return false;
            }
        }
        foreach (['rail', 'condensed', 'sticky', 'boxed'] as $key) {
            if (array_key_exists($key, $layout) && ! is_bool($layout[$key])) {
                return false;
            }
        }
        return true;
    }
}
