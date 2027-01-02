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
 * whole design from a handful of brand inputs, website and email editors,
 * brand identity fields and a style library. The theme renders;
 * this addon decides what to render — and both ship separately, so a PNLCS
 * install can run the theme without the addon.
 *
 * Studio uses addon_settings and the corresponding PNLCS records for native
 * settings and email templates. The addon owns no database tables.
 */
class CloudzyStudioModule implements AddonModuleInterface, AdminMenuProvider
{
    /** Cache-busting version for the asset route. Keep in step with getVersion(). */
    public const VERSION = '1.2.0';
    public const ASSET_VERSION = self::VERSION.'-1';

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
        return 'Design the Cloudzy website, manage pages and style email templates.';
    }

    public function getVersion(): string
    {
        return '1.2.0';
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
                'version' => '1.2.0',
                'date' => '2027-01-01',
                'changes' => [
                    'Data safety: site page saves, resets and restores are transactional with ID-based rollback, History prunes by size instead of failing a save, identical snapshots collapse, and concurrent admin saves are serialized per page — a failed write can no longer corrupt or delete revision history.',
                    'Pages editor: saves adopt the sanitized document the server returns (dropped widgets become visible immediately), the Save button is disabled in flight, edits made during a save keep the page dirty, network failures no longer leave a stuck "Saving…", and the publication indicator plus Reset button always reflect reality.',
                    'Backup: the full configuration export now includes published site pages and legal overrides with their metadata, per-page History, homepage History, email template History and the referenced-media list; older exports keep importing; Reset Everything names every category it deletes, and the README documents the export → Reset → import recovery procedure.',
                    'Media protection: uploaded images, the Studio brand logo and the core site logo/favicon can no longer be deleted while referenced by published site pages, legal overrides or page History; unreadable storage fails closed and keeps the file.',
                    'Style Builder: appearance exports import again (the round trip is fixed), layout values are strictly validated instead of silently coerced, partial imports keep guest overrides, and branding save/import/read share one sanitizer.',
                    'Guest previews: the Layout section\'s guest controls follow the effective navigation (blank inherits the signed-in layout), and a new Guest storefront chip previews navigation, sidebar and footer changes through the full shell; Sign-in remains the separate auth preview.',
                    'Admin UI: the Studio header grows when its tabs wrap, sticky offsets are correct for one-row and two-row headers across the preview, builder bar, variables bar and email-template list, the stacked preview switches at the same breakpoint, the pinned-preview shadow activates, the accordion meets the Variables card, unrelated dark-mode/import controls no longer trigger the unsaved-changes warning, and the preview iframe shrinks sensibly on small viewports.',
                    'Pages and rendering: the legal page registry follows PNLCS core\'s published documents (country/Turkish legal-form settings included, saved overrides preserved), hosting-plans and VPS widgets render live catalogue data on managed pages and previews, widget defaults are no longer silently lost, the About seed resolves the :company placeholder, preview degrades to a clear message when the Cloudzy theme is inactive, and public pages read their settings in one batched query instead of one per page.',
                    'Email templates: recipient locale matches PNLCS core (active language, shop default, no-client fallback) and the application locale is always restored; {mailbox_list}, {service_end_date}, {expiry_reason}, {ssl_status} and {service_product} merge fields are available with samples; site-relative button links are sent as absolute URLs; separator-only copy-to input no longer errors as too long; the message limit is byte-safe for the database; unknown stored template types are preserved unless changed; draft previews honor unsaved type/plaintext/disabled; template History prunes by size and tells the admin when a change could not be recorded.',
                    'Internal: one shared storage helper now powers the homepage, site-page and email-history stores (encrypted chunked JSON, history budgets, transactional revisions), and new contract tests pin Studio to core\'s legal, email and locale behaviour.',
                ],
            ],
            [
                'version' => '1.1.0',
                'date' => '2026-12-30',
                'changes' => [
                    'New Pages screen: individual overrides for /about, /ssl and /guides/mail-setup with draft preview, per-page History (12 snapshots), reversible reset, and the shipped PNLCS page staying live until the first save. Disabling Studio serves the core pages again, including the installation-derived host names on the mail guide.',
                    'Pages registry widened to every legal document: one legal/<slug> entry per served document (core DOCUMENTS plus the theme.json legal block), a theme override stub for the core legal view, and Import PNLCS default — the shipped page content is converted into an unsaved draft (headings plus allowlisted rich text, tables included) to edit before any save.',
                    'The illustrated builder library grows: thirteen new original-artwork illustration scenes (cloud servers, VPS rack, SSL shield, domain globe, database, security scan, CDN, backup, monitoring, team, rocket, mail, checkout) beside the six launch scenes, seven new section presets (stat band, FAQ accordion, pricing table, newsletter invite, contact split, reviews wall, team grid) and fuller starter templates.',
                    'Style Builder background choices gain Waves and Corner blobs — pure CSS layers for whole pages (body layers in theme.css/auth.css) and per section (website.css) alongside the existing nine choices.',
                    'The rich-text widget keeps allowlisted tables and inline code so legal and setup content keeps its shape; scripts, handlers and styles are still stripped.',
                    'New Email templates screen behind the core manage_email_templates permission: edits the SAME core email_templates rows per language, with a sandboxed, CSP-locked preview filled from sample merge data, merge-field chips, and the same custom-flag rule the core screen applies. Nothing is ever sent from Studio.',
                    'Website builder: the illustrated library adds hosting and agency section presets plus two full-page starter templates built on the new original-artwork illustration widget (animated banner, control panel, WordPress split, migration scene, support desk, studio banner) with scheme-aware CSS animation, reduced-motion support, and schematic wireframe previews generated from the same documents.',
                    'Style Builder: the preset selector is a compact dropdown with brand swatches, and the variable editor gained a name/token filter, live counts and pinned scheme tabs kept in sync with the preview scheme.',
                    'Brand: an explicit opt-in can copy the Studio brand logo to an empty PNLCS site logo as an independent re-encoded file; the dashboard setup checklist now points its logo step at the Brand screen, Site logo card.',
                    'Admin chrome fix: a collapsed core admin sidebar no longer leaves a ghost column/gap under the top bar at any viewport width.',
                    'Security hardening: scheme-lookalike hrefs (javascript:// and friends) are rejected without relying on parse_url, section background colours are palette-validated at render, remote logo URLs must be https, the logo copy is staged outside public/ before re-encoding, email previews answer no-store, and omitted disabled/plaintext flags keep their stored values.',
                ],
            ],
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
