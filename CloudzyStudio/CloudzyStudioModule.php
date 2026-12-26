<?php

namespace Modules\Addons\CloudzyStudio;

use App\Contracts\AddonModuleInterface;
use App\Contracts\AdminMenuProvider;
use Illuminate\Http\Request;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Style;

/**
 * Cloudzy Studio.
 *
 * The admin half of the Cloudzy theme: a Style Builder that generates the
 * whole design from a handful of brand inputs, a Website tab for the public
 * homepage, brand identity fields and a style library. The theme renders;
 * this addon decides what to render — and both ship separately, so a PNLCS
 * install can run the theme without the addon.
 *
 * Everything is stored in PNLCS's own addon_settings table; the addon owns
 * no database tables.
 */
class CloudzyStudioModule implements AddonModuleInterface, AdminMenuProvider
{
    /** Cache-busting version for the asset route. Keep in step with getVersion(). */
    public const VERSION = '1.0.3';

    public function getName(): string
    {
        return 'cloudzy_studio';
    }

    public function getDisplayName(): string
    {
        return 'Cloudzy Studio';
    }

    public function getDescription(): string
    {
        return 'Style Builder, layout and homepage builder for the Cloudzy theme.';
    }

    public function getVersion(): string
    {
        return '1.0.3';
    }

    public function getAuthor(): string
    {
        return 'GVPS';
    }

    /**
     * @return array<int, array{version: string, date: string, changes: array<int, string>}>
     */
    public function changelog(): array
    {
        return [
            [
                'version' => '1.0.3',
                'date' => '2026-12-26',
                'changes' => [
                    'PNLCS 1.40.0 compatibility: admin screens follow the opt-in dark staff theme (html[data-app="admin"][data-theme="dark"]) so Studio headings, tabs and helper text stay legible on the dark content area; the light 1.38/1.40 admin is unchanged.',
                    'Security: Studio CSS/JS assets are served from a stateless route, so no web session/XSRF cookies ride on the publicly cacheable response, and style export filenames are sanitised before the Content-Disposition header.',
                    'Security: brand and core site logo uploads are re-encoded through Media::prepareUpload() (content-detected, size-capped, GD or Imagick re-encode, failing closed when no safe processor exists), and the Website screen\'s Remix Icon stylesheet is pinned with an SRI integrity hash and crossorigin.',
                    'README and Library diagnostics name PNLCS 1.38.x–1.40.x support (1.40.0 reviewed; 1.37.x also supported). Pairs with the matching Cloudzy theme update: the page-builder contact-form widget posts the 1.40 form-spam-guard fields and the hosting-plans widget shows the option-priced starting price.',
                ],
            ],
            [
                'version' => '1.0.2',
                'date' => '2026-12-21',
                'changes' => [
                    'Settings reads are memoized per request and invalidated on every write, activation, deactivation and upgrade; the Theme view-model cache is cleared through the same path. Deactivated Studio returns shipped defaults for the homepage, footer and promo, so the theme falls back to PNLCS sections.',
                    'Legacy Looks migration parks decrypted Looks without duplicating them on retry, preserves existing saved-style names with collision suffixes, and only drops the old tables after the merge succeeds.',
                    'Media deletion also checks the current session\'s builder drafts; image uploads are raster-only, detected from content, re-encoded (GD or Imagick) and rejected when no safe processor exists.',
                    'Promo and footer URLs reject protocol-relative hosts, backslashes and control characters; the footer blog link drops query/fragment and trailing slashes before joining /blog.',
                    'Style preview draft payloads are length-capped and schema-checked before token sanitization; widget URLs use the same hardened policy as the rest of the builder.',
                    'Theme asset versions come from the theme manifest\'s asset_version (independent of the release version) in Head and the preview shells.',
                    'JPEG uploads without ext-exif now read EXIF orientation with a bounds-checked pure-PHP APP1/TIFF parser instead of assuming upright, and Imagick builds without autoOrientImage apply the known orientation explicitly; unknown orientation still proceeds unrotated.',
                    'Promo, footer and widget URLs share one hardened helper (Support/Url.php) with a conservative pure-PHP IDNA fallback (Punycode, width/dot mapping, length caps) for hosts without ext-intl.',
                ],
            ],
            [
                'version' => '1.0.1',
                'date' => '2026-12-19',
                'changes' => [
                    'Cloudzy Studio fully replaces PNLCS Appearance while Cloudzy is active: StudioOwnsAppearance middleware intercepts the 17 core Appearance routes, admin Appearance links retarget to /admin/cloudzy, and switching themes or deactivating Studio restores the core editor.',
                    'Style Builder: compact sticky toolbar with accessible controls, explicit Sidebar modes (Full, Rail, Collapsed by default, Dual) with live preview shell switching, 21 built-in PNLCS palette presets, theme-wide decorations, a Button size preset, per-token overrides, dark-mode toggle and same-origin validated live preview.',
                    'Website builder: live drag-and-drop canvas with palette, drop zones, resizable 12-column grid, inline text editing, structure tree, inspector, undo/redo, unsaved-changes guard, draft autosave and session-bound preview, plus revision previews, delete confirmation, undo after restore and per-page SEO controls.',
                    'Website starter content maps configured PNLCS homepage sections into editable widgets with live Docker app and domain pricing, a Docker catalogue preset and commerce storefront template without fabricated prices or claims.',
                    'Website preview Light/Dark controls stored as isolated editor state, following active Cloudzy tokens across device, draft, revision and iframe changes without marking the page dirty.',
                    'Expanded Brand, Theme and Library screens: white-label fields, site logo and favicon, Hosting mega-menu promotion editor, footer manager, theme activate/upload/download/delete, saved styles/pages/sections, config export/import, diagnostics and reset.',
                    'Admin chrome uses the dark nav-island surface for the top bar and footer to fix white-on-white chrome, collapsed core sidebar admin pages no longer leave ghost content gaps, and white-label/site-logo fallbacks keep one brand across admin bar, emails and setup checklist.',
                    'Hardening: reliable hyphenated assets and Website tab, visible save/reset/seed/upload errors and validation, server-validated preview tokens, same-origin iframe messages, plain-text seeded PNLCS content, and a portable asset-controller test for Alpine/musl.',
                ],
            ],
            [
                'version' => '1.0.0',
                'date' => '2026-12-14',
                'changes' => [
                    'Initial 1.0.0 release. The Style Builder generates all 56 PNLCS tokens (light and dark) from a handful of brand inputs (colours, fonts, radius, shadows), with manual per-token overrides on top.',
                    'Live preview panel: representative client pages rendered with the theme\'s own classes, desktop/mobile and light/dark toggles.',
                    'One client layout setting: Sidebar or Topbar, left or right, collapsible rail, comfortable/compact density, condensed rhythm.',
                    'Website tab: build the public homepage from PNLCS\'s own homepage sections, with four new Cloudzy section types.',
                    'Brand screen (name, mark, tagline, logo) and Library (saved styles, export/import, diagnostics, reset).',
                    'All settings live in PNLCS\'s addon_settings table; no addon-owned database tables. An install from an earlier build keeps its brand and saved Looks through the bundled migration.',
                ],
            ],
        ];
    }

    public function activate(): array
    {
        Settings::clearCache();
        return ['success' => true, 'message' => 'Cloudzy Studio activated.'];
    }

    public function deactivate(): array
    {
        Settings::clearCache();
        return ['success' => true, 'message' => 'Cloudzy Studio deactivated. The theme keeps its shipped defaults.'];
    }

    public function upgrade(string $fromVersion): array
    {
        Settings::clearCache();
        return ['success' => true, 'message' => 'Cloudzy Studio upgraded from '.$fromVersion.'.'];
    }

    /**
     * The small card on the generic addon page: a status line and the way
     * into the studio.
     */
    public function output(Request $request): string
    {
        $style = Settings::style();
        $presets = Style::presets();
        $presetName = $presets[$style['preset']]['name'] ?? $style['preset'];
        $modified = count($style['overrides']['light']) + count($style['overrides']['dark']);

        return '<div style="display:flex;flex-direction:column;gap:10px;">'
            .'<div style="font-size:13.5px;">Active style: <strong>'.e($presetName).'</strong>'
            .($modified > 0 ? ' · '.$modified.' token override'.($modified === 1 ? '' : 's') : '')
            .'</div>'
            .'<div><a href="'.e(route('cloudzy.admin.overview')).'" style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;background:var(--primary,#2062c4);color:#fff;text-decoration:none;font-size:13px;font-weight:600;">Open Cloudzy Studio</a></div>'
            .'</div>';
    }

    /**
     * Legacy Extensions-screen entry. Required by the contract even though
     * adminMenu() supersedes it for navigation: PNLCS 1.37 declares
     * sidebar() abstract on AddonModuleInterface, so omitting it is a
     * fatal class-compile error.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sidebar(): array
    {
        return [[
            'label' => 'Cloudzy Studio',
            'icon' => 'palette',
            'url' => '/admin/cloudzy',
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function adminMenu(): array
    {
        return [[
            'location' => 'extensions',
            'label' => 'Cloudzy Studio',
            'route' => 'cloudzy.admin.overview',
            'permission' => 'manage_settings',
            'order' => 40,
        ]];
    }

    /**
     * Settings are edited in the Studio screens, not in the addon's generic
     * settings form.
     *
     * @return array<int, array<string, mixed>>
     */
    public function config(): array
    {
        return [];
    }
}
