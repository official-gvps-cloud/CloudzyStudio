# Cloudzy Studio (PNLCS addon)

The admin half of the **Cloudzy** theme for [PNLCS](https://pnlcs.com). Build a palette, design the homepage, manage public pages, edit email templates and save reusable styles.

Version 1.2.0 · Author GVPS · Targets PNLCS 1.40.x and PHP 8.4+ (1.37+ supported) · Requires the Cloudzy theme for live previews (the Website screen explains when its canvas is unavailable).

## Requirements

- PNLCS 1.40.x (1.40.0 reviewed). Supported range: 1.38.x–1.40.x; 1.37.x also supported.
- PHP 8.4 or later.
- The **Cloudzy** theme is required for live previews (editing works without it; the panel tells you when the theme is inactive).
- No additional database tables. Studio uses `addon_settings` alongside the existing PNLCS settings and email templates.

## Install

1. Upload the `CloudzyStudio` folder into `modules/Addons/` and the `cloudzy` theme folder into `themes/`.
2. If upgrading from an earlier build, **back up the database first**. Run `php artisan migrate --force` once as the web user. The migration moves saved Looks into encrypted `addon_settings` storage and drops the legacy `cloudzy_*` tables.
3. Activate the addon on **Configuration → Add-ons**, then open **Cloudzy Studio** (`/admin/cloudzy`).

## Screens

- **Pages** (`/admin/cloudzy/pages`) — edit About (`/about`), SSL (`/ssl`), the mail setup guide (`/guides/mail-setup`) and every legal document (`/legal/<slug>`) independently. Import PNLCS default seeds the editor with the shipped page content as an unsaved draft. Preview a draft before publishing. Each override replaces the page content, so include any instructions visitors still need. Restore the PNLCS default to return to the original translations and dynamic content, including the guide's installation-specific mail hostnames. History is separate for each page.
- **Email templates** (`/admin/cloudzy/emails`) — choose a language and an existing PNLCS template. Edit the body as visual blocks (heading, paragraph, button, divider) or as the plain-text markdown source (`## Heading`, blank line = paragraph, `[Label](https://url)` = button, `---` = divider); both views edit the same textarea. Preview with sample merge fields before saving. Changes affect the same records as the PNLCS email editor. A changed body enables custom wording. Every save that changes the subject or body keeps the wording it replaced in the template's History for one-click restore. Reset returns to the built-in body and retains the edited text. Keep merge fields appropriate to the selected message; PNLCS falls back to its original body if a field cannot be resolved. Preview never sends mail.
- **Style controls** — open the preset dropdown to compare color swatches. Filter variables by label or token name; the light/dark controls switch both the editor and its preview.

- **Style** — the builder. Toolbar: Sidebar/Topbar navigation, side, Sidebar mode (Full/Rail/Collapsed/Dual), density, condensed rhythm, footer and boxed content; the sidebar stays sticky. Quick panel: style preset + brand colours + fonts + radius base + shadow feel, plus a theme-wide background style (Default, None, Contour/Swirl, Aurora, Mesh, Orbs, Grid, Glow, Noise) stored separately from the 56 tokens. Variables panel: per-token exceptions per scheme with "modified" badges and per-token reset. Dark-mode toggle for the client area. Preview: real client pages (dashboard, services, invoice, store, guest storefront, sign-in) with desktop/mobile and light/dark toggles; **Guest storefront** previews the logged-out layout through the full shell while **Sign-in** remains the auth screen preview.
- **Website** — a live drag-and-drop canvas homepage builder (sections → columns → widgets). Drag widgets from the palette onto the canvas, reorder sections and widgets, resize columns on a 12-column grid, edit text in place, use the structure tree and inspector, undo/redo, and preview at desktop/tablet/mobile widths. The draft autosaves to a session-bound preview token; **Save homepage** publishes one JSON row in `addon_settings`. History offers revision preview and restore; deleting a revision requires confirmation, and Undo after restore returns to the previously published page as an unpublished draft. An empty/reset document falls back to PNLCS's HomepageSection loop, and the first open can seed from enabled PNLCS sections.
- The Website starter templates and section presets include live product/domain/app catalogue widgets. Imported section text, promotion prices, testimonials and stats are carried through as configured; blank starter content does not invent prices, testimonials or metrics.
- **Brand** — Studio identity (name, mark, tagline, logo) plus the PNLCS white-label fields (company name, URL, support email, copyright, remove branding), the site logo and favicon, the Hosting mega-menu promotion editor, and the **footer manager** (description, contact/support emails, website label/URL, copyright override, and Domains/Hosting/Support/GitHub/payment visibility toggles). These write the same core settings the old Appearance tabs did, so the admin bar, emails, invoices and setup checklist keep reading them.
- **Theme** — activate or download installed themes. Only full administrators can upload theme ZIPs or delete themes. Deletion requires confirmation. Activating a theme other than Cloudzy returns Setup → Appearance to PNLCS.
- **Library** — saved styles, pages and sections (apply/export/import), per-page SEO overrides for PNLCS route families, full configuration export/import, diagnostics, and the reset switch (type `RESET`).

The public Hosting/Servers mega menus are data-driven: `Support/Catalog.php` lists the real visible product groups and active products with store configure deep links (server products detected by module type or VPS/dedicated/cloud keywords), and the Hosting promo card is editable on the Brand screen (text, button label/URL, on/off; stored as `nav_promo`, included in export/import). With the addon absent the theme falls back to the core hardcoded links and promo.

While the Cloudzy theme is the active theme, Cloudzy Studio **fully replaces** Setup → Appearance: a middleware intercepts the 17 core Appearance routes (colors, homepage builder, white-label, dark mode, logo, favicon, theme CRUD) and redirects them into the matching Studio screen, and the two admin Appearance links are retargeted to `/admin/cloudzy`. Deactivating Studio or switching away from Cloudzy restores the untouched core Appearance editor.

## Storage and permissions

- Studio configuration uses JSON rows in core's `addon_settings` (encrypted at rest), keyed `cloudzy_studio.*`. Native brand settings and email templates stay in PNLCS.
- Every screen runs behind `web + admin.auth + admin.2fa + admin.permission:manage_settings`. Email templates additionally require `manage_email_templates`.
- Back up `addon_settings` and `email_templates` before resetting Studio or moving installations. The full Library export covers Studio's configuration rows and template History, but not native PNLCS email records or core white-label/logo settings; see **Backup & recovery** below.

## Backup & recovery

A full export from **Library → Full configuration → Download export** is the backup path for Studio's configuration in `addon_settings`. Keep the exported JSON (`cloudzy-studio-export-<date>.json`) outside the web root.

**Covered by the full export**

- Style and theme-wide background decoration, saved styles, layout (including guest layout overrides), Studio brand identity and logo, Hosting menu promotion, footer manager and per-page SEO.
- The published homepage document and its History revisions; the saved page and section libraries.
- Published site pages and legal overrides, including their title/description metadata, plus every page's revision History.
- Email template History for each core template.
- The list of referenced uploaded media paths under `branding/cloudzy/` (listed, not embedded).

Full exports are schema-2 JSON. Exports written by older schema-2 builds without these fields remain importable.

**Not included**

- Native PNLCS `email_templates` rows. Studio edits those core records in place, and Reset never deletes them; only Studio's template History is in the export. Back up `email_templates` separately if you also need the current template bodies.
- Core white-label settings and the PNLCS-wide site logo/favicon. They are written to PNLCS's own settings, not `addon_settings`, so Reset leaves them untouched and the Studio export does not contain them. Back them up separately when moving installations.
- Media binaries. Uploaded files are not embedded in the JSON; the export only lists referenced `branding/cloudzy/*` paths. Uploaded files are not deleted by Reset and remain on disk under `public/branding/cloudzy` (the core site logo and favicon remain under `public/branding`). Copy those files yourself when moving to another install.

**Recovery procedure (export → Reset → import)**

1. Before changing anything, open **Library** (`/admin/cloudzy/library`) → **Full configuration** → **Download export** and keep the JSON file.
2. If you are moving to another install, copy your uploaded files into `public/branding/cloudzy/` and any core logo/favicon files into `public/branding/`.
3. To reset, go to **Library** → **Reset**, type `RESET` and click **Reset everything**. The confirmation names every category it deletes and points at export/recovery. This clears `cloudzy_studio.*` rows in `addon_settings`; it does not delete native PNLCS email templates, core white-label/logo settings, or uploaded files.
4. To restore, open **Library** → **Full configuration**, choose the exported JSON under **Import configuration** and click **Import configuration**. If the import conflicts with existing saved pages, saved sections or a published homepage, Studio asks you to confirm before replacing them.
5. Check the restored style, homepage, pages, legal documents, History and email-template History. Restore core `email_templates` rows or white-label/logo settings from your own PNLCS database/file backup if those also need to be recovered.

The Style Builder's own appearance export/import is separate: it covers only the live style, layout and background decoration, not the full Studio configuration.

## Security notes

- Saved and live-preview token values are checked with the PNLCS-equivalent `Style::tokenIsValid()` rules before they are printed into a style block; the preview frame accepts messages only from its same-origin parent.
- Logo uploads (the Studio brand logo and the core site logo) are content-detected and re-encoded through `Media::prepareUpload()` before they are moved into `public/branding/cloudzy` or `public/branding`, stripping trailing bytes and EXIF metadata; filenames are generated by the addon, extensions come from the detected content, and stored paths are checked for traversal. PNG favicons go through the same re-encoder; ICO favicons keep the core-compatible upload path.
- The public Studio CSS/JS asset route is registered outside the `web` middleware group, so its `Cache-Control: public` response never carries a session or XSRF cookie. Library export download filenames are reduced to a conservative filename alphabet before they are placed in `Content-Disposition`.
- The Website screen pins the Remix Icon stylesheet with a Subresource Integrity hash and `crossorigin="anonymous"`.
- Studio admin screens follow PNLCS 1.40's opt-in dark staff theme (scoped to `html[data-app="admin"][data-theme="dark"]`); the light 1.38/1.40 admin is unchanged.
- Before deleting uploaded media or replacing a brand logo, Studio checks for references in the homepage, saved page/section libraries, homepage History, published site pages, legal overrides, site-page History and drafts from the current session. Removing the core site logo or favicon checks Studio branding, per-page SEO, the homepage and its libraries/revisions, and published site pages. Unreadable storage fails closed (the file is kept). Drafts in other sessions are outside this check.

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
Http/Controllers/*       Studio screens and public assets
resources/views/admin/*  Style, Website, Pages, Email templates, Brand, Theme, Library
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

- Targets PNLCS 1.40.x (1.40.0 reviewed) on PHP 8.4 or later; 1.38.x–1.40.x are supported and 1.37.x also works.
- If Studio is disabled or the Studio homepage is empty, Cloudzy falls back to the enabled PNLCS homepage sections.
- **SSL Nav Visibility** keeps working with the rebuilt sidebar and the topbar layout (its stylesheet covers both).
- Cloudzy Studio requires the Cloudzy theme for live previews. The theme works without the addon, and the addon works without the theme being active (preview disabled, editing enabled).
- Studio only intercepts Appearance while the Cloudzy theme is active and an admin with `manage_settings` is signed in. Switching themes or deactivating the addon restores PNLCS's core Appearance editor and routes.
- PNLCS 1.40.0 compatibility: Studio follows the new dark staff theme and the stateless asset route no longer mixes session cookies into public caching; the 1.38.0 runtime keeps the same light admin and asset behaviour.

## Changelog

### 1.2.0 - 2027-01-01

- **Data integrity**: Site page saves, resets and restores are now transactional — a failed write can no longer corrupt or delete revision history, and rollback uses the snapshot ID rather than its label. History rows are pruned by size: the oldest snapshots are trimmed to fit the 300 KB storage row instead of failing the save, and consecutive duplicate snapshots collapse. Per-key locking serializes concurrent admin saves so updates are not lost. The Pages editor now adopts the server-sanitized document after save (dropped widgets and sections appear immediately), disables Save while a save is in flight, keeps edits made during that save dirty, and clears the stuck "Saving…" state when a request fails. The publication indicator reflects empty documents, the Reset button updates without a reload, and the Website builder reports an actionable error when a homepage document is too large to store.
- **Backup and recovery**: The full configuration export now includes published site pages and legal overrides with their metadata, per-page site-page revision history, homepage History, email-template History and the list of referenced uploaded media. Existing schema-2 exports remain importable. The Reset Everything confirmation names every category it deletes and points to export/recovery, and the README now has a **Backup & recovery** section covering what the export includes and excludes and the export → Reset → import procedure.
- **Media protection**: Uploaded-image deletion and brand-logo replacement now refuse files referenced by published site pages, legal overrides or site-page History (in addition to the homepage, libraries, branding and drafts). Removing the core site logo or favicon also checks for references, and unreadable storage fails closed by keeping the file.
- **Appearance (Style Builder)**: Appearance export → import round trips again, so Studio no longer rejects its own exports. Layout values are strictly validated (invalid enums and wrongly typed booleans are rejected instead of silently coerced), partial imports merge with existing values instead of resetting omitted guest overrides, and save, import and read all use the same branding sanitizer.
- **Guest layouts and previews**: Guest layout controls now reflect the effective navigation (blank inherits the signed-in layout and responds to main-navigation changes), and a new **Guest storefront** preview chip shows navigation, sidebar and footer changes through the full shell; **Sign-in** stays the separate auth preview. A stale `?nav=` value can no longer hijack the preview's audience resolution.
- **Admin UI**: The Studio header grows when tabs wrap; sticky offsets are corrected for one-row and two-row headers across the preview, builder bar, variables bar and email-template list; stacked-preview and sticky breakpoints are unified; the pinned-preview shadow (`is-stuck`) activates; accordion-to-Variables spacing is restored; unrelated dark-mode and import controls no longer trigger the "Unsaved changes" warning; and the preview iframe minimum height is relaxed for mobile and short viewports.
- **Pages and rendering**: The legal page registry now matches PNLCS core's `published()` check (respecting `Country=TR` and Turkish legal-form settings), while saved overrides are preserved and reappear automatically when a document returns. The hosting-plans/VPS widgets render real catalogue data on managed pages (About, SSL and mail setup) and in page previews, matching the homepage. Page-editor widget defaults are keyed by widget type instead of being silently lost, the About page seed and admin preview resolve the `:company` placeholder, page preview shows a clear admin message instead of failing when the Cloudzy theme is inactive, and public rendering performs one batched settings query per request instead of about 16 per-key lookups.
- **Email templates**: Recipient locale resolution now matches PNLCS core (client `siteLocale`, including inactive-language and shop-default fallback, and the app locale when there is no client), and the application locale is always restored after capture. Added `{mailbox_list}`, `{service_end_date}`, `{expiry_reason}`, `{ssl_status}` and `{service_product}` merge fields with preview samples, so the catalogue matches core. Site-relative button links are sent as absolute URLs; separator-only copy-to input no longer errors as "too long"; the message limit is byte-safe for the database (65,000 bytes with multi-byte-safe truncation); unknown stored template types are preserved unless explicitly changed; draft previews honour unsaved type, plaintext and disabled flags; template History prunes by size, warns the admin when a change could not be recorded, and restore remains reversible.
- **Internal**: A shared storage helper now unifies encrypted chunked JSON and history-budget mechanics across the homepage, site pages and email history, and new contract tests pin Studio to PNLCS core's legal, email, locale and storage contracts.

### 1.1.0 - 2026-12-30

- **Pages screen**: individual overrides for `/about`, `/ssl`, `/guides/mail-setup` and every legal document (`/legal/<slug>`, one document per language pair) with draft preview, per-page History and reversible reset; Import PNLCS default seeds the editor from the shipped page content, the shipped PNLCS page stays live until the first save, and a disabled Studio serves the core pages again.
- **Email templates screen** (core `manage_email_templates` permission): edit the same core `email_templates` rows per language with a shared block renderer (`Support/EmailBlocks`, also used by the Cloudzy `emails/custom` view), a sandboxed, CSP-locked sample-data preview, merge-field chips, per-template History (`email_history.<templateId>` in encrypted `addon_settings`) and core's custom-flag semantics. Studio never sends mail.
- **Illustrated builder library**: sixteen hosting and agency section presets plus two full-page starters built on the original-artwork `illustration` widget — nineteen scenes from the animated banner to the checkout and rocket artwork — with scheme-aware CSS animation, reduced-motion support and schematic wireframe previews generated from the same documents.
- **Style Builder**: preset dropdown with brand swatches; searchable variable editor with pinned scheme tabs synced to the preview.
- **Brand**: explicit opt-in copies the Studio logo to an empty PNLCS site logo as an independent re-encoded file; the dashboard setup checklist points its logo step at the Site logo card.
- **Admin chrome**: a collapsed core admin sidebar no longer leaves a ghost column/gap under the top bar at any viewport width.
- **Security hardening**: scheme-lookalike `href` values are rejected without relying on `parse_url`; section background colours are palette-validated at render; remote logo URLs must be https; the site-logo copy is staged outside `public/` before re-encoding; email previews answer `Cache-Control: no-store`; omitted `disabled`/`plaintext` flags keep their stored values.

### 1.0.3 - 2026-12-26

- PNLCS 1.40.0 compatibility: admin screens follow the new dark staff theme (`html[data-app="admin"][data-theme="dark"]`) so Studio headings, tabs and helper text stay legible on the dark content area; README and Library diagnostics now name 1.40.x support.
- Security: Studio CSS/JS assets are served from a stateless route (no `web` session/XSRF cookies on a publicly cacheable response); style export filenames are sanitised before the `Content-Disposition` header; brand and core site logo uploads are re-encoded through `Media::prepareUpload()`; the Website screen's Remix Icon stylesheet carries an SRI hash and `crossorigin`.

### 1.0.2 - 2026-12-21

- Settings reads are memoized per request and invalidated on every write plus activation/deactivation/upgrade, clearing the Theme view-model cache through the same path. A deactivated Studio reports shipped defaults for the homepage, footer and promo, so Cloudzy falls back to PNLCS homepage sections.
- The legacy Looks migration merges decrypted Looks through the encrypted `AddonSetting` cast, preserves existing saved-style names (collision suffixes), does not duplicate parked Looks on retry, and drops the old tables only after the merge succeeds.
- Media deletion also scans the current session's builder drafts. Image uploads are raster-only (PNG/JPEG/WebP), detected from content, re-encoded to strip trailing bytes via GD or Imagick, and rejected when no safe processor is available.
- Promo and footer links reject protocol-relative hosts, backslashes and control characters; the footer blog link strips query/fragment and trailing slashes before joining `/blog`.
- Style preview `?draft=` payloads are length-capped, decoded strictly and schema-checked before token sanitization; `Page::url()` is public and applies the same hardened URL policy.
- Theme asset versions come from `theme.json`'s `asset_version`, independent of the release version.
- JPEG uploads without ext-exif now read EXIF orientation with a bounds-checked pure-PHP APP1/TIFF parser instead of assuming upright, and Imagick builds without `autoOrientImage` apply the known orientation explicitly; unknown orientation still proceeds unrotated.
- Promo, footer and widget URLs share one hardened helper (`Support/Url.php`) with a conservative pure-PHP IDNA fallback (Punycode, width/dot mapping, length caps) for hosts without ext-intl.

### 1.0.1 - 2026-12-19

- Cloudzy Studio fully replaces PNLCS Appearance while Cloudzy is active: `StudioOwnsAppearance` middleware intercepts all 17 core Appearance routes and redirects them into the matching Studio screen; admin Appearance links retarget to `/admin/cloudzy`; switching themes or deactivating Studio restores the core editor.
- Style Builder: compact sticky toolbar with grouped wrapping controls, accessible toggles and hints, explicit Sidebar modes (Full, Rail, Collapsed by default, Dual) with live preview shell switching, 21 built-in PNLCS palette presets, theme-wide decorations, a **Button size** preset, per-token overrides, dark-mode toggle and same-origin validated live preview.
- Website builder: live drag-and-drop canvas (role=button palette with keyboard support, drop-anywhere sections/columns, resizable 12-column grid, in-place text editing, structure tree, inspector, undo/redo, unsaved-changes guard, 60-second draft autosave and session-bound preview), revision previews, delete confirmation, undo after restore and per-page SEO controls. Starter content maps configured PNLCS homepage sections into editable widgets with live Docker app and domain pricing, a Docker catalogue preset and live commerce storefront template, leaving sample plans/testimonials/metrics empty instead of fabricating claims.
- Website preview: **Light/Dark** preview controls in the toolbar stored as isolated `localStorage` editor state (`cloudzy.studio.website.previewScheme`) that survives device/view/draft/iframe changes without marking the page dirty or changing the visitor theme; preview chrome follows the active Cloudzy tokens.
- Brand, Theme and Library: expanded Brand screen (white-label fields, site logo and favicon, Hosting mega-menu promotion editor, footer manager), new Theme screen (activate, upload, download, delete themes), Library saved styles/pages/sections, full config export/import, diagnostics and reset.
- Admin chrome: the Cloudzy admin top bar and footer use the dark nav-island surface instead of light client tokens, fixing white-on-white chrome; collapsed core sidebar admin pages no longer leave ghost/floating content gaps; white-label and site-logo fallbacks keep one brand across the admin bar, emails and setup checklist.
- Hardening: hyphenated asset filenames and the Website tab load reliably, real server error messages surface on save/reset/seed/upload failures, colour pickers and validation are visible, active Style preview tokens validate on read, iframe messages are restricted to the same-origin parent, seeded PNLCS content is normalised to plain text, and the asset-controller test is portable on Alpine/musl (no `GLOB_BRACE`).

### 1.0.0 — 2026-12-14
- Initial 1.0.0 release: complete rebuild around the style engine and the Lagom-style workflow — Style Builder generating all 56 tokens for light and dark, live preview, Website tab, Brand screen, and Library with saved styles and export/import.
