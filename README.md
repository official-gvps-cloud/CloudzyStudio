# Cloudzy Studio (PNLCS addon)

The admin half of the **Cloudzy** theme for [PNLCS](https://pnlcs.com): a Style Builder that generates the whole design from brand inputs, a homepage builder, brand identity fields and a style library — modeled on the workflow of [Lagom's Style Builder](https://lagom.rsstudio.net/style-builder/).

Version 1.4.4 · Author GVPS · Runs inside PNLCS 1.37+ · Requires the Cloudzy theme for live previews (the Website screen explains when its canvas is unavailable).

## Requirements

- PNLCS 1.37.x
- The **Cloudzy** theme for the live preview (editing works without it; the panel tells you when the theme is inactive)
- No database tables: everything lives in PNLCS's `addon_settings` table

## Install

1. Upload the `CloudzyStudio` folder into `modules/Addons/` and the `cloudzy` theme folder into `themes/`.
2. If an earlier Cloudzy Studio build was installed before, run `php artisan migrate --force` once as the web user — it flattens the old tables and carries your saved Looks and brand over.
3. Activate the addon on **Configuration → Add-ons**, then open **Cloudzy Studio** (`/admin/cloudzy`).

## Screens

- **Style** — the builder. Toolbar: Sidebar/Topbar navigation, side, Sidebar mode (Full/Rail/Collapsed/Dual), density, condensed rhythm, footer and boxed content; the sidebar stays sticky. Quick panel: style preset + brand colours + fonts + radius base + shadow feel, plus a theme-wide background style (Default, None, Contour/Swirl, Aurora, Mesh, Orbs, Grid, Glow, Noise) stored separately from the 56 tokens. Variables panel: per-token exceptions per scheme with "modified" badges and per-token reset. Dark-mode toggle for the client area. Preview: real client pages (dashboard, services, invoice, store, sign-in) with desktop/mobile and light/dark toggles.
- **Website** — a live drag-and-drop canvas homepage builder (sections → columns → widgets). Drag widgets from the palette onto the canvas, reorder sections and widgets, resize columns on a 12-column grid, edit text in place, use the structure tree and inspector, undo/redo, and preview at desktop/tablet/mobile widths. The draft autosaves to a session-bound preview token; **Save homepage** publishes one JSON row in `addon_settings`. History offers revision preview and restore; deleting a revision requires confirmation, and Undo after restore returns to the previously published page as an unpublished draft. An empty/reset document falls back to PNLCS's HomepageSection loop, and the first open can seed from enabled PNLCS sections.
- The Website starter templates and section presets include live product/domain/app catalogue widgets. Imported section text, promotion prices, testimonials and stats are carried through as configured; blank starter content does not invent prices, testimonials or metrics.
- **Brand** — Studio identity (name, mark, tagline, logo) plus the PNLCS white-label fields (company name, URL, support email, copyright, remove branding), the site logo and favicon, the Hosting mega-menu promotion editor, and the **footer manager** (description, contact/support emails, website label/URL, copyright override, and Domains/Hosting/Support/GitHub/payment visibility toggles). These write the same core settings the old Appearance tabs did, so the admin bar, emails, invoices and setup checklist keep reading them.
- **Theme** — installed themes: activate, upload a theme ZIP (full administrator only), download or delete. Activating a theme other than Cloudzy returns Setup → Appearance to PNLCS.
- **Library** — saved styles, pages and sections (apply/export/import), per-page SEO overrides for PNLCS route families, full configuration export/import, diagnostics, and the reset switch (type `RESET`).

The public Hosting/Servers mega menus are data-driven: `Support/Catalog.php` lists the real visible product groups and active products with store configure deep links (server products detected by module type or VPS/dedicated/cloud keywords), and the Hosting promo card is editable on the Brand screen (text, button label/URL, on/off; stored as `nav_promo`, included in export/import). With the addon absent the theme falls back to the core hardcoded links and promo.

While the Cloudzy theme is the active theme, Cloudzy Studio **fully replaces** Setup → Appearance: a middleware intercepts the 17 core Appearance routes (colors, homepage builder, white-label, dark mode, logo, favicon, theme CRUD) and redirects them into the matching Studio screen, and the two admin Appearance links are retargeted to `/admin/cloudzy`. Deactivating Studio or switching away from Cloudzy restores the untouched core Appearance editor.

## Storage and permissions

- All settings are JSON rows in core's `addon_settings` (encrypted at rest), keyed `cloudzy_studio.*`.
- Every screen runs behind `web + admin.auth + admin.2fa + admin.permission:manage_settings` — the same guards as the admin area.

## Security notes

- Saved and live-preview token values are checked with the PNLCS-equivalent `Style::tokenIsValid()` rules before they are printed into a style block; the preview frame accepts messages only from its same-origin parent.
- Logo uploads are name-randomised, extension-whitelisted and only served from the `branding/cloudzy` folder; stored paths are checked for traversal.

## Upgrade from an earlier build

The first read after the upgrade converts your old `appearance`, `layout` and `branding` settings: the old preset maps onto its closest new style, your brand colours become engine inputs, and any hand-edited token that still differs from the generated value is preserved as an override. `dual` becomes the sidebar layout, the old "collapsed" mode becomes the rail, and saved Looks reappear in the Library. The old `cloudzy_*` tables are dropped by the bundled migration.

## Files

```
Support/Style.php        the design engine (inputs → 56 tokens, both schemes)
Support/Decoration.php   fixed, non-token theme-wide background choices
Support/Palette.php      colour math (HSL, contrast)
Support/Page.php         freeform homepage document sanitiser + seeder
Support/Pages.php        PNLCS route families for per-page SEO
Support/Widgets.php      widget registry, fields and variants
Support/Draft.php        session-bound Website canvas draft tokens
Support/Settings.php     schema-2 storage, legacy migration, view model
Support/Takeover.php     single "Cloudzy owns Appearance" route/hash map
Support/Theme.php        the single doorway the theme reads
Support/Head.php         prints the resolved tokens + webfont link
Http/Middleware/*        StudioOwnsAppearance: intercepts core Appearance routes
Http/Controllers/*       Style, Website, Brand, Theme, Library, Asset
resources/views/admin/*  the five screens (Style, Website, Brand, Theme, Library)
assets/css/admin.css     the studio skin + three-pane builder layout
assets/css/page-canvas.css  canvas edit-mode chrome (iframe only)
assets/js/builder.js     Style Builder behaviour
assets/js/page-builder-state.js  pure editor history/save helpers
assets/js/page-builder-tour.js   five-step first-run tour
assets/js/page-template-operations.js safe template append/replace
assets/js/page-builder.js Website builder parent (palette, outline, inspector, history)
assets/js/page-canvas-style.js  canvas-only style allowlist
assets/js/page-canvas.js Website canvas iframe (selection, drag/drop, inline edit, resize)
database/migrations/*    schema-2 flattening of the old tables
tests/                   unit tests for engines, sanitizers, page state, and integration maps
hooks.php                client/admin head/footer assets and Appearance navigation retarget
```

## Compatibility

- **SSL Nav Visibility** keeps working with the rebuilt sidebar and the topbar layout (its stylesheet covers both).
- The theme works without the addon, and the addon works without the theme being active (preview disabled, editing enabled).
- Studio only intercepts Appearance while the Cloudzy theme is active and an admin with `manage_settings` is signed in. Switching themes or deactivating the addon restores PNLCS's core Appearance editor and routes.

## Changelog

### 1.4.4 — 2026-12-18

- Add **Light** and **Dark** preview controls to the Website Builder toolbar. The scheme switches live inside the canvas, applies to both edit and preview views at every device width, survives iframe reloads and revision previews, and is remembered in `localStorage` as `cloudzy.studio.website.previewScheme`.
- Preview scheme is editor-only state: switching it does not mark the homepage dirty, add undo history, autosave a draft, modify published settings, or alter a visitor's theme.
- The website preview template no longer hardcodes a white background; it follows the active Cloudzy theme tokens with dedicated dark-mode styling for forms, cards, Docker app marks, and editor placeholders.

### 1.4.3 — 2026-12-18

- Map known native homepage sections into editable Studio widgets, including configured hero details, plan promotions, FAQs, testimonials, metrics and CTAs; unknown native sections remain skipped.
- Repair only untouched imported Docker Apps/Infrastructure heading placeholders in the editor draft, without publishing or modifying other page content.
- Add live Docker app and domain pricing support, plus a Docker catalogue section preset and live commerce storefront template.
- Refresh the Cloudzy Studio asset version.

### 1.4.2 — 2026-12-17

- Restyle the Style toolbar as a compact strip: inline labels, one 36px control baseline, grouped fields that wrap as whole units on narrow screens, and a sticky bar that keeps **Save style** reachable while the page scrolls.
- Accessibility pass: `aria-pressed` on the scheme/device toggles, `:focus-visible` outlines on every toolbar control, and the Topbar-only hint served through a visually hidden span via `aria-describedby`.
- Trim the sidebar-mode option label to "Dual (rail + menu)".

### 1.4.1 — 2026-12-17

- Regroup the Style toolbar so labels stay with their controls when the row wraps; checkbox labels keep their clickable styling and controls gain hover states.
- Live preview now switches the sidebar/topbar shell on Navigation change, receives the derived rail flag with every layout push, and starts the rail collapsed for the Collapsed-by-default mode. Side/Sidebar mode are disabled with a hint while Topbar is active.
- Remove the unreachable sticky-off CSS/preview branches and add a layout whitelist test suite.

### 1.4.0 — 2026-12-17

- Add a **Button size** preset (S/M/L/XL) to the inspector Style tab. Text size still scales content text only; button size is the dedicated control for action buttons, with em-based padding so the whole control scales.

### 1.3.2 — 2026-12-17

- Fix palette-to-canvas dragging: Chromium never starts a native drag from a `<button>` even with `draggable="true"`, so the widget palette items are now role="button" divs with Enter/Space keyboard support.

### 1.3.1 — 2026-12-17

- Bust cached Studio assets for the Website canvas, revision preview, Style preview and tour fixes.

### 1.3.0 — 2026-12-17

- Add per-page SEO controls, revision previews, delete confirmation, and undo history after restoring a revision.
- Validate active Style preview tokens on the server and restrict iframe messages to the same-origin parent.
- Refresh the Website canvas with a cache-busted session URL; clarify the inactive-theme preview state and correct Library/Style reset copy.

### 1.2.0 — 2026-12-17

- Add PNLCS palette presets, explicit sidebar modes, theme-wide decorations, the footer/promotion managers, and expanded Library/Website tools.

### 1.1.0 — 2026-12-15

- Fix the Website tab not loading: the asset route now accepts hyphenated filenames (`page-builder.js`), a Blade parse error (`Undefined variable $pageJson`) is resolved, and save/reset/seed/upload failures show the real server message and HTTP status.
- Cloudzy Studio fully replaces PNLCS Appearance while Cloudzy is active: `StudioOwnsAppearance` middleware intercepts all 17 core Appearance routes and redirects them to the matching Studio screen; the two hard-coded admin Appearance links are retargeted to `/admin/cloudzy`. No core file is edited.
- New **Theme** screen (activate, upload ZIP, download, delete) and an expanded **Brand** screen covering white-label fields, site logo and favicon; the dark-mode toggle moves to Style. Studio mirror controllers write the same core settings/keys the old tabs did and reuse core `ThemeManager` logic and the full-admin theme-install check.
- Website builder becomes a live drag-and-drop canvas: widget palette, drop-anywhere sections/columns, resizable 12-column grid, in-place text editing, structure tree, inspector, undo/redo, unsaved-changes guard, 60-second draft autosave and session-bound draft preview. The published page renders the same sanitised document; empty/reset still falls back to PNLCS sections. Seeded PNLCS content is normalised to plain text so inline HTML no longer renders as literal tags.
- Fix white-on-white admin chrome: Cloudzy's light client-nav tokens (`nav_bg`, `footer_bg`) are read by PNLCS core's admin top bar/footer, which hardcodes white text. `Head::adminChromeCss()` re-points those two chrome backgrounds at the dark nav-island surface via `AdminAreaHeadOutput`, admin requests only; it returns nothing unless Cloudzy is the active theme, and the client portal is unchanged.

### 1.0.2 — 2026-12-15

- When Cloudzy is the active theme, hide PNLCS Appearance Colors, Homepage Builder and Dark Mode; redirect those hashes into Studio.
- Fix Style Builder colour pickers and show validation errors so saves are visible when they fail.
- Website tab is a freeform section/column/widget builder (`cloudzy_studio.page`); reset returns the homepage to PNLCS sections.

### 1.0.1 — 2026-12-15

- Make the asset-controller test portable on the official Alpine/musl runtime image, where PHP does not define the `GLOB_BRACE` constant; application routes and behaviour are unchanged.
- Align the asset cache-busting version and module version with the 1.0.1 release. Pairs with the Cloudzy theme 1.0.1 client-area fixes.

### 1.0.0 — 2026-12-14
- Initial 1.0.0 release: complete rebuild around the style engine and the Lagom-style workflow — Style Builder generating all 56 tokens for light and dark, live preview, Website tab, Brand screen, and Library with saved styles and export/import.
