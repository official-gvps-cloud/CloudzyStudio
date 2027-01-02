<?php

namespace Modules\Addons\CloudzyStudio\Http\Controllers;

use App\Models\Setting;
use App\Services\ThemeService;
use Illuminate\Http\Request;
use Modules\Addons\CloudzyStudio\CloudzyStudioModule;
use Modules\Addons\CloudzyStudio\Support\Decoration;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Style;
use Modules\Addons\CloudzyStudio\Support\Takeover;

/**
 * The Style Builder: one screen with the brand inputs, the full variable
 * editor, the layout toolbar and a live preview of the real client-area
 * styling.
 */
class StyleController
{
    /** Maximum decoded JSON bytes accepted from the ?draft= preview payload. */
    private const MAX_DRAFT_BYTES = 8192;

    /** Maximum base64 characters accepted before decoding. */
    private const MAX_DRAFT_ENCODED = 12288;
    public function index()
    {
        $style = Settings::style();

        return view('cloudzy-studio::admin.style', [
            'style' => $style,
            'generated' => [
                'light' => Style::generate($style['inputs'], 'light'),
                'dark' => Style::generate($style['inputs'], 'dark'),
            ],
            'presets' => Style::presets(),
            'groups' => Style::TOKEN_GROUPS,
            'labels' => Style::LABELS,
            'colorKeys' => Style::COLOR_KEYS,
            'fonts' => array_keys(Style::FONTS),
            'layout' => Settings::layout(),
            'decoration' => Settings::decoration(),
            'decorationChoices' => Decoration::CHOICES,
            'decorationLabels' => Decoration::LABELS,
            'darkModeEnabled' => (string) Setting::get('dark_mode_enabled', '0') === '1',
            'themeActive' => Takeover::active(),
        ]);
    }

    /**
     * The dark-mode toggle that used to be Setup → Appearance → Dark Mode.
     * It writes the core `dark_mode_enabled` setting, which the Cloudzy
     * theme reads to decide whether the client sidebar/navbar shows its
     * toggle button.
     */
    public function darkMode(Request $request)
    {
        $request->validate(['dark_mode_enabled' => ['nullable', 'boolean']]);

        Setting::set('dark_mode_enabled', $request->boolean('dark_mode_enabled') ? '1' : '0', 'appearance');
        ThemeService::clearCache();

        return back()->with('success', $request->boolean('dark_mode_enabled') ? 'Dark mode enabled.' : 'Dark mode disabled.');
    }

    /**
     * Stream the Style Builder's configuration — the style row, the layout
     * row and the background decoration — as one JSON file. Round-trips
     * through the import action below; the same values the Save button
     * persists.
     */
    public function export()
    {
        $payload = json_encode(
            Settings::exportAppearance(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        return response()->streamDownload(function () use ($payload) {
            echo $payload;
        }, 'cloudzy-style-v'.CloudzyStudioModule::ASSET_VERSION.'.json', [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Import a previously exported style configuration. The payload must
     * pass the same shape whitelist Settings::importAppearance() enforces
     * (unknown keys, wrong kinds and oversized files are rejected); on
     * success every part is saved through the exact save path the Style
     * Builder's own submit uses.
     */
    public function import(Request $request)
    {
        $request->validate([
            'import_file' => ['required', 'file', 'max:'.(int) ceil(Settings::APPEARANCE_EXPORT_LIMIT / 1024)],
        ]);

        try {
            $json = (string) $request->file('import_file')->getContent();
            $payload = json_decode($json, true, Settings::MAX_IMPORT_DEPTH);
            if (! is_array($payload) || ! Settings::importAppearance($payload)) {
                return back()->withErrors(['import_file' => 'This file is not a Cloudzy Studio style configuration export.']);
            }
        } catch (\Throwable) {
            return back()->withErrors(['import_file' => 'This file could not be read as a style configuration.']);
        }

        return back()->with('success', 'Style configuration imported.');
    }

    /**
     * Save the style and the layout toolbar in one submit.
     */
    public function save(Request $request)
    {
        $data = $request->validate([
            'preset' => ['required', 'string'],
            'inputs' => ['required', 'array'],
            'overrides' => ['nullable', 'array'],
            'layout' => ['required', 'array'],
            // Accept every stored/importable value, including the legacy swirl alias.
            'decoration' => ['required', 'string', 'in:'.implode(',', Decoration::VALUES)],
        ]);

        Settings::saveStyle(
            (string) $data['preset'],
            is_array($data['inputs'] ?? null) ? $data['inputs'] : [],
            is_array($data['overrides']['light'] ?? null) ? $data['overrides']['light'] : [],
            is_array($data['overrides']['dark'] ?? null) ? $data['overrides']['dark'] : []
        );
        Settings::saveLayout(is_array($data['layout'] ?? null) ? $data['layout'] : []);
        Settings::saveDecoration($data['decoration']);

        return back()->with('success', 'Style saved.');
    }

    public function reset()
    {
        Settings::saveStyle('clearwater', [], [], []);
        Settings::saveLayout(Settings::LAYOUT_DEFAULTS);
        Settings::saveDecoration('default');

        return back()->with('success', 'Style reset to the shipped Clearwater look.');
    }

    /**
     * Derive tokens from posted inputs — the live preview's round trip. The
     * PHP engine stays the single generator; the browser only applies what
     * this returns.
     */
    public function tokens(Request $request)
    {
        $data = $request->validate([
            'preset' => ['nullable', 'string'],
            'inputs' => ['required', 'array'],
        ]);
        $preset = (string) ($data['preset'] ?? 'clearwater');

        return response()->json([
            'light' => Style::resolve(
                array_replace(Style::presetInputs($preset), is_array($data['inputs'] ?? null) ? $data['inputs'] : []),
                'light',
                []
            ),
            'dark' => Style::resolve(
                array_replace(Style::presetInputs($preset), is_array($data['inputs'] ?? null) ? $data['inputs'] : []),
                'dark',
                []
            ),
        ]);
    }

    /**
     * Sanitize the active Style Builder's live preview payload before it is
     * sent to the theme iframe. The iframe is same-origin, but never trusts
     * raw form values as CSS custom properties.
     */
    public function previewTokens(Request $request)
    {
        $data = $request->validate([
            'tokens' => ['required', 'array'],
            'tokens.light' => ['required', 'array', 'max:56'],
            'tokens.dark' => ['required', 'array', 'max:56'],
        ]);

        return response()->json(self::sanitizeDraftSchemes($data['tokens']));
    }

    /**
     * A representative client page rendered with the SAVED style, shown in
     * the builder's iframe. The views come from the theme itself, so the
     * preview uses exactly the classes the real portal uses.
     */
    public function preview(Request $request, string $page)
    {
        if (! Takeover::active()) {
            abort(404, 'The Cloudzy theme is not active.');
        }
        // The storefront chip previews a real client page through the FULL
        // guest shell (nav/sidebar/footer visible and driven by the Layout
        // section's guest overrides); login stays the separate auth preview.
        $allowed = ['dashboard', 'services', 'invoice', 'store', 'login', 'storefront'];
        if (! in_array($page, $allowed, true)) {
            abort(404);
        }
        // A draft style may arrive as the style query parameter (JSON) from
        // the builder; otherwise the saved style is shown.
        $tokens = self::decodeDraft($request->query('draft'));
        $style = Settings::style();

        // The preview's shell branch (sidebar vs topbar) is chosen server-side,
        // so an unsaved Navigation change re-renders the frame through ?nav=.
        // Everything else keeps flowing through postMessage live. The sign-in
        // page previews the logged-out audience, so the Layout section's
        // guest overrides show up on the page they apply to. The guest
        // storefront page resolves the SAME audience — its ?nav= override
        // only kicks in when explicitly chosen, never on initial load.
        $forGuest = in_array($page, ['login', 'storefront'], true);
        $layout = Settings::layoutFor($forGuest);
        $navOverride = $request->query('nav');
        if (is_string($navOverride) && in_array($navOverride, ['sidebar', 'topbar'], true)) {
            $layout['navigation'] = $navOverride;
        }

        // The guest storefront chip renders the existing store page through
        // the full shell with the guest layout; no theme-side view is needed.
        $view = $page === 'storefront' ? 'store' : $page;

        return response()->view('cloudzy-preview.'.$view, [
            'czTokens' => $tokens ?? $style['tokens'],
            'czLayoutData' => $layout,
            'czBrand' => Settings::branding(),
            'czDecoration' => Settings::decoration(),
            'czPreviewAuth' => $page === 'login',
            // The real client layout gets this from the core ThemeComposer;
            // the preview view is an admin route, so pass it explicitly or
            // the dark-mode toggle disappears from the previewed shell.
            'darkModeEnabled' => (string) Setting::get('dark_mode_enabled', '0') === '1',
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Decode the ?draft= preview payload with explicit bounds: base64 only,
     * an 8 KB decoded cap, bounded JSON depth and a light/dark object schema
     * whose entries are string tokens. Invalid input returns null so the
     * caller falls back to the saved style.
     *
     * @return array{light: array<string, string>, dark: array<string, string>}|null
     */
    public static function decodeDraft(mixed $draft): ?array
    {
        if (! is_string($draft) || $draft === '' || strlen($draft) > self::MAX_DRAFT_ENCODED) {
            return null;
        }
        $json = base64_decode($draft, true);
        if (! is_string($json) || $json === '' || strlen($json) > self::MAX_DRAFT_BYTES) {
            return null;
        }
        $decoded = json_decode($json, true, 8);
        if (! is_array($decoded) || ! is_array($decoded['light'] ?? null) || ! is_array($decoded['dark'] ?? null)) {
            return null;
        }
        foreach (['light', 'dark'] as $scheme) {
            foreach ($decoded[$scheme] as $key => $value) {
                if (! is_string($key) || ! is_string($value)) {
                    return null;
                }
            }
        }
        $clean = self::sanitizeDraftSchemes($decoded);

        return $clean['light'] === [] && $clean['dark'] === [] ? null : $clean;
    }

    /**
     * @param  array<string, mixed>  $tokens
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public static function sanitizeDraftSchemes(array $tokens): array
    {
        return [
            'light' => self::sanitizeDraftTokens(is_array($tokens['light'] ?? null) ? $tokens['light'] : []),
            'dark' => self::sanitizeDraftTokens(is_array($tokens['dark'] ?? null) ? $tokens['dark'] : []),
        ];
    }

    /**
     * Keep draft preview tokens within the same key/value contract as saved styles.
     *
     * @param  array<array-key, mixed>  $tokens
     * @return array<string, string>
     */
    public static function sanitizeDraftTokens(array $tokens): array
    {
        $allowedKeys = Style::allTokenKeys();
        $valid = [];

        foreach ($tokens as $key => $value) {
            $tokenKey = (string) $key;
            $valueIsValid = Style::tokenIsValid($tokenKey, $value);
            if (is_string($key) && in_array($key, $allowedKeys, true) && $valueIsValid) {
                $valid[$key] = $value;
            }
        }

        return $valid;
    }
}
