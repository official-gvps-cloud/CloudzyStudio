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
    public const VERSION = '1.4.4';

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
        return '1.4.4';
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
                'version' => '1.4.4',
                'date' => '2026-12-18',
                'changes' => [
                    'Add a Light/Dark preview color scheme selector to the Website Builder toolbar, matching the Style Builder segmented control with accessible pressed states and sun/moon icons.',
                    'Keep the website preview scheme as isolated localStorage editor state: it updates the editable canvas live, survives device/view/draft/iframe changes, and never marks the page dirty, creates history, saves a draft, or changes the public visitor preference.',
                    'Apply the scheme to same-origin editable and read-only revision previews; position the fixed website preview background on the active Cloudzy tokens and improve dark mode contrast for cards, forms, and editor chrome.',
                    'Make the Docker app catalogue easy to find in the Content widget palette while retaining its ready-made section preset.',
                ],
            ],
            [
                'version' => '1.4.3',
                'date' => '2026-12-18',
                'changes' => [
                    'Bring the Website builder starter content closer to the native PNLCS homepage: map configured section details into editable widgets, repair only untouched Docker Apps/Infrastructure import placeholders in the unsaved draft, and add live Panelica apps and domain pricing.',
                    'Add the Docker catalogue section preset and storefront page template; keep sample plan prices, testimonials and metrics empty rather than presenting fabricated commercial claims.',
                    'Refresh the Cloudzy Studio asset version for the editor updates.',
                ],
            ],
            [
                'version' => '1.4.2',
                'date' => '2026-12-17',
                'changes' => [
                    'Restyle the Style Builder layout toolbar as a compact strip: labels sit inline with their controls on one shared 36px baseline, fields are grouped (shell / density / page) as atomic wrap units so narrow screens wrap whole groups instead of stretching controls, and the bar pins to the viewport while the page scrolls so Save stays reachable.',
                    'Accessibility pass on the toolbar: aria-pressed state on the Light/Dark and Desktop/Mobile segmented controls, a visible :focus-visible indicator for buttons/selects/checkboxes, and the Topbar "sidebar only" hint moved from a title tooltip to a shared visually hidden span wired via aria-describedby.',
                    'Shorten the widest sidebar-mode option label to "Dual (rail + menu)" so the mode select stops dominating the row (stored value unchanged).',
                ],
            ],
            [
                'version' => '1.4.1',
                'date' => '2026-12-17',
                'changes' => [
                    'Rebuild the Style Builder layout toolbar: every label is grouped with its control so wrapping never splits a pair, checkbox labels keep their clickable styling, and selects/toggles gain hover states plus narrow-screen wrapping.',
                    'Line up the layout features end to end: the live preview now re-renders the sidebar/topbar shell on Navigation change (?nav=), rail is derived and sent with every layout push (Dual-from-Full engages the 3-column grid, Full-from-Dual hides the collapse button), mode Collapsed starts the preview rail collapsed, and Side/Sidebar mode are disabled with a hint while Topbar is active.',
                    'Remove the unreachable sticky-off CSS branch and preview mapping (sticky is always on by design) and add a pure-PHP layout whitelist test suite.',
                ],
            ],
            [
                'version' => '1.4.0',
                'date' => '2026-12-17',
                'changes' => [
                    'Add a Button size preset (S/M/L/XL) to the Website builder inspector: text-size presets keep scaling content only, while buttons get their own validated --czw-el-btn-fs override, scaled padding and a dedicated canvas allowlist entry.',
                ],
            ],
            [
                'version' => '1.3.2',
                'date' => '2026-12-17',
                'changes' => [
                    'Refresh the Studio asset cache-busting version for the Website canvas, revision preview, Style preview and tour fixes.',
                ],
            ],
            [
                'version' => '1.3.0',
                'date' => '2026-12-17',
                'changes' => [
                    'Add per-page SEO controls to the Library using the existing PNLCS route-family map and sanitized addon_settings storage.',
                    'Add session-bound revision previews, confirmation before revision deletion, and an Undo step back to the previously published page after restore.',
                    'Validate active Style preview tokens through the server token validator and accept preview messages only from the same-origin parent.',
                    'Bust the Website canvas preview URL after draft changes, show a clear inactive-theme preview state, make Style reset clear layout with the Style defaults, and align Library copy with actual draft behavior.',
                    'Fix the CTA renderer fallback to match the registered plain/box variants and keep the tour connector visible above the spotlight.',
                ],
            ],
            [
                'version' => '1.2.0',
                'date' => '2026-12-17',
                'changes' => [
                    'Add built-in PNLCS palette presets, Full/Rail/Collapsed/Dual sidebar modes, and theme-wide decorations.',
                    'Expand Brand, Theme and Library tooling; complete the Cloudzy-only Appearance takeover and footer/promotion managers.',
                    'Add the freeform Website canvas, templates, session-bound drafts, revisions, media library and page/section Library handoff.',
                ],
            ],
            [
                'version' => '1.1.0',
                'date' => '2026-12-15',
                'changes' => [
                    'Fix the Website tab not loading: the asset route now accepts hyphenated filenames (page-builder.js), the Website Blade parse error is resolved, and save/reset/seed/upload errors show the real server message.',
                    'Cloudzy Studio now fully owns PNLCS Appearance while the Cloudzy theme is active: a middleware intercepts all 17 core Appearance routes and redirects them into Studio; the admin Appearance links are retargeted to Studio.',
                    'New Theme screen (activate, upload, download, delete themes) and an expanded Brand screen covering white-label, site logo and favicon; dark-mode toggle moved to Style. Activating another theme or deactivating Studio restores the core Appearance editor.',
                    'Website builder becomes a live drag-and-drop canvas: widget palette, drop-anywhere sections and columns, resizable 12-column grid, in-place text editing, structure tree, undo/redo, unsaved-changes guard, 60-second draft autosave and session-bound draft preview. The published homepage still renders the same sanitised document and falls back to PNLCS sections when empty.',
                    'Fix white-on-white admin chrome: Cloudzy ships light client-nav tokens while PNLCS core paints the admin top bar and footer from them with hardcoded white text. An admin-head shim re-points the two chrome backgrounds at the dark nav-island surface on admin requests only; the client portal and content cards are unchanged.',
                    'Hosting/Servers mega menus now list the real visible product groups and active products (Catalog support) with store configure deep links instead of four hardcoded generic links; the mega menu is redesigned as product cards. The promo card text, button label/URL and on/off switch are editable on the Brand screen (nav_promo setting, included in export/import).',
                    'New footer manager: the public footer is now a theme override that links real products, honours white-label contact/website/copyright (and stops seeded pnlcs.com demo content from overriding the operator brand), fixes the doubled copyright marker, and adds a Studio Brand editor for description, emails, website/URL, copyright and column/element visibility toggles (footer setting, export/import included).',
                    'Fix low-contrast navigation links on the constant dark nav island in both light and dark client schemes: the active/hover accent was the raw light-surface brand blue; it is now a WCAG-AA lightened tint derived from the brand color (Palette lighten ladder + readableOn), keeping brand hue while reaching at least 4.5:1 on the island surface.',
                    'Fix white-on-white admin data-table headers (Clients, Orders, Invoices, etc.): core forces white header text on var(--theme-table-header-bg), but the Cloudzy light palette sets that token near-white. The admin chrome shim now re-points it at the dark island surface for admin requests only; client/public tables keep the light header.',
                    'Expand the Style Builder preset library from 5 to 21: all 16 built-in PNLCS theme palettes (Arctic, Aurora, Coral, Ember, Flavor, Forest, Midnight, Mint, Neon, Ocean, Panelica, Royal, Slate, Starter, Sunset, Terra) are generated from their theme.json over the starter merge, adapted to Cloudzy brand inputs, and listed as "PNLCS <Name>" presets under pnlcs-<slug> keys. Generated Support/theme-presets.php + Style::themePresetMap(); save whitelist and the existing picker UI need no change; every preset is validated across all 56 tokens in both schemes by the test suite.',
                    'Add explicit client Sidebar modes to the Style toolbar — Full sidebar, Collapsible rail, Collapsed by default, and Dual (icon/label rail plus a contextual section column) — replacing the single Rail checkbox. New layout.mode setting (full|rail|collapsed|dual) with legacy rail-boolean migration and a derived rail flag; the pre-paint script honors the saved default while still letting each visitor toggle/override via the cloudzy_sidebar cookie; data-cz-mode is printed on <html>. Dual adds partials/context.blade.php, a three-area shell grid (sidebar/context/main) with right-side flip and responsive collapse below 1180/1024px, and forces the primary rail expanded; adapted from the pre-1.0 contextual sidebar.',
                    'Fix unreadable text on standalone auth pages (login/register/forgot/reset/2fa): scope Cloudzy auth styles to a data-cz-auth marker set only on those routes, add a branded aurora backdrop, and pin a high-contrast light surface in both color schemes so dark token flips no longer produce white-on-white agreement/label text.',
                    'Fix the large empty gap / ghost sidebar on CloudzyStudio admin pages when the core sidebar was collapsed (pnlcs_sidebar_collapsed=1): the core .collapsed rule zeroed width and removed the content margin but left floated child content overflowing. The admin chrome shim now makes both states coherent at >=1275px — collapsed fully hides the box/overflow with full-width content, expanded restores the 195px float + content margin — and keeps the floating toggle reachable.',
                    'Fix the flaky client topbar account dropdown (avatar → Profile/Funds/Sign Out): bridge the 8px trigger-to-menu hover gap with an invisible ::before, stop :hover from independently toggling against the click/.open state, stop trigger click propagation, and make the outside-click handler ignore in-nav presses. Bump theme assets to 1.1.2.',
                ],
            ],
            [
                'version' => '1.0.2',
                'date' => '2026-12-15',
                'changes' => [
                    'When the Cloudzy theme is active, hide PNLCS Appearance Colors, Homepage Builder and Dark Mode tabs and route those hashes into Cloudzy Studio.',
                    'Fix Style Builder colour pickers and surface validation errors so style edits actually save.',
                    'Replace the Website tab with a freeform section/column/widget homepage builder stored in addon_settings; empty document falls back to PNLCS sections.',
                ],
            ],
            [
                'version' => '1.0.1',
                'date' => '2026-12-15',
                'changes' => [
                    'Make the asset-controller test portable on the official Alpine/musl runtime image, where PHP does not define the GLOB_BRACE constant; application routes and behaviour are unchanged.',
                    'Align the asset cache-busting version and module version with the 1.0.1 release. Pairs with the Cloudzy theme 1.0.1 client-area fixes.',
                ],
            ],
            [
                'version' => '1.0.0',
                'date' => '2026-12-14',
                'changes' => [
                    'Initial 1.0.0 release. The Style Builder generates all 56 PNLCS tokens — light and dark — from a handful of brand inputs (colours, fonts, radius, shadows), with manual per-token overrides on top.',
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
        return ['success' => true, 'message' => 'Cloudzy Studio activated.'];
    }

    public function deactivate(): array
    {
        return ['success' => true, 'message' => 'Cloudzy Studio deactivated. The theme keeps its shipped defaults.'];
    }

    public function upgrade(string $fromVersion): array
    {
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
