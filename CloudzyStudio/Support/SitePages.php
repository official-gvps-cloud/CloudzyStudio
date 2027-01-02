<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Models\AddonSetting;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Individual public pages managed by Cloudzy Studio.
 *
 * PNLCS serves a handful of corporate pages from views (`pages.about`,
 * `pages.ssl`, `pages.mail-setup`), the same way the legal documents live
 * in the repository. This class lets an admin replace the CONTENT of those
 * pages — and, one `legal/<slug>` entry per served legal document, the
 * legal documents themselves — with a Cloudzy page document (sections →
 * columns → widgets, the same shape the homepage builder produces) while
 * keeping the default: the theme renders the Studio document only when one
 * is published and delegates to the untouched core view otherwise, so the
 * shipped text exists exactly once. A legal override is one document for
 * both locales, never per-language.
 *
 * Storage follows the addon's convention: no addon-owned tables. Each page
 * override is one JSON row of PNLCS's encrypted `addon_settings` keyed
 * `site_page.<key>`, with a capped per-page history row
 * `site_page_history.<key>` for preview and restore. Values that outgrow a
 * single encrypted cell are chunked the same way Settings does.
 */
final class SitePages
{
    /** Matches Settings::ADDON; kept literal so this file stands alone. */
    public const ADDON = 'cloudzy_studio';

    public const SCHEMA = 1;

    private const KEY_PREFIX = 'site_page.';

    private const HISTORY_PREFIX = 'site_page_history.';

    private const MAX_JSON_CHUNKS = 1200;

    /** Largest JSON body accepted for one stored row (payload or history). */
    public const MAX_ROW_BYTES = 300000;

    /** How many per-page snapshots History keeps (newest first). */
    public const MAX_HISTORY = 12;

    /**
     * Seconds a page's read-modify-write lock may be held. An admin save
     * decodes one stored row and writes two; anything longer is a stuck
     * request, and the waiting save then answers instead of hanging.
     */
    public const LOCK_TTL = 10;

    /** Longer lease for an all-or-nothing configuration import. */
    private const IMPORT_LOCK_TTL = 1200;

    public const MAX_IMPORT_DEPTH = 64;

    /** The three corporate pages that are not legal documents, in list order. */
    public const BASE_KEYS = ['about', 'ssl', 'mail-setup'];

    /** @var array<int, string>|null */
    private static ?array $keys = null;

    /** @var array<string, true> Keys protected by a surrounding multi-key import lock. */
    private static array $heldKeyLocks = [];

    /** @var array<string, object> Active lock leases for the current import. */
    private static array $heldLocks = [];

    /**
     * Request-scoped memo of the published payloads. The theme asks for the
     * same page once per request; the decrypted settings map is read whole
     * (one query) and reused for every key.
     *
     * @var \WeakMap<object, array<string, array<string, mixed>>|false>|null
     */
    private static ?\WeakMap $publishedByRequest = null;

    /**
     * The pages an admin can replace, in list order: the three corporate
     * pages, then every legal document the merged core registry serves.
     * `title_key` and `description_key` name the core translations the
     * shipped page uses; the theme views fall back to them when the override
     * leaves the field empty. Legal documents have no such translations —
     * their keys stay empty and the theme falls back to the document's own
     * metadata (`seed_description`). `core_view` is the core file the theme
     * delegates to when no override is published; legal bodies are
     * per-locale core views, so those entries carry `core_kind: 'legal'`
     * instead and the theme's legal document stub acts on it.
     *
     * @return array<int, array<string, string>>
     */
    public static function all(): array
    {
        return [
            [
                'key' => 'about',
                'label' => 'About',
                'path' => '/about',
                'route' => 'pages.about',
                'title_key' => 'client.pages.about_title',
                'description_key' => 'client.pages.about_description',
                'summary' => 'Replace the About page with your own story, team and company story widgets.',
                'core_kind' => 'view',
                'core_view' => 'pages/about.blade.php',
            ],
            [
                'key' => 'ssl',
                'label' => 'SSL certificates',
                'path' => '/ssl',
                'route' => 'pages.ssl',
                'title_key' => 'client.pages.ssl.title',
                'description_key' => 'client.pages.ssl.description',
                'summary' => 'Replace the SSL feature page with your own certificate story.',
                'core_kind' => 'view',
                'core_view' => 'pages/ssl.blade.php',
            ],
            [
                'key' => 'mail-setup',
                'label' => 'Mail setup guide',
                'path' => '/guides/mail-setup',
                'route' => 'pages.mail-setup',
                'title_key' => 'client.pages.mail_setup.title',
                'description_key' => 'client.pages.mail_setup.description',
                'summary' => 'Replace the mail client setup guide with your own step-by-step content.',
                'core_kind' => 'view',
                'core_view' => 'pages/mail-setup.blade.php',
            ],
            ...self::legalEntries(),
        ];
    }

    /** @return array<string, string>|null */
    public static function find(string $key): ?array
    {
        foreach (self::all() as $entry) {
            if ($entry['key'] === $key) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Every managed key: the base pages plus one `legal/<slug>` entry per
     * served legal document. The old flat `KEYS` const could not hold the
     * derived legal slugs (they depend on core classes at runtime), so it is
     * a computed, memoized list now; `isValidKey` and the storage readers go
     * through it.
     *
     * @return array<int, string>
     */
    public static function keys(): array
    {
        if (self::$keys === null) {
            $out = self::BASE_KEYS;
            foreach (self::legalEntries() as $entry) {
                $out[] = $entry['key'];
            }
            self::$keys = $out;
        }

        return self::$keys;
    }

    public static function isValidKey(string $key): bool
    {
        return in_array($key, self::keys(), true);
    }

    /**
     * Keys that can have stored overrides, including legal slugs currently
     * hidden by the core Turkish-only publication filter. Storage/export/media
     * scans use this set; public routing continues to use keys().
     *
     * @return array<int, string>
     */
    public static function storageKeys(): array
    {
        $keys = self::BASE_KEYS;
        foreach (self::legalEntries(true) as $entry) {
            $keys[] = $entry['key'];
        }

        // Keep overrides for a legal slug whose core registry entry was later
        // removed as well: otherwise a settings change/update could orphan the
        // only copy of its stored page or revision history.
        $prefixes = [self::KEY_PREFIX, self::HISTORY_PREFIX];
        try {
            $settings = AddonSetting::where('addon', self::ADDON)
                ->where(static function ($query) use ($prefixes): void {
                    foreach ($prefixes as $index => $prefix) {
                        $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                        $query->{$method}('substr(setting, 1, ?) = ?', [strlen($prefix), $prefix]);
                    }
                })
                ->pluck('setting');
            foreach ($settings as $setting) {
                $setting = (string) $setting;
                foreach ($prefixes as $prefix) {
                    if (! str_starts_with($setting, $prefix)) {
                        continue;
                    }
                    $key = substr($setting, strlen($prefix));
                    if (preg_match('/^(.*)\.chunk\.[0-9]+$/', $key, $match) === 1) {
                        $key = $match[1];
                    }
                    if (self::isStorageKey($key)) {
                        $keys[] = $key;
                    }
                    break;
                }
            }
        } catch (\Throwable) {
            // Core registry keys remain available when storage cannot be read.
        }

        return array_values(array_unique($keys));
    }

    /** A syntactically safe storage key, whether or not core publishes it now. */
    public static function isStorageKey(string $key): bool
    {
        return in_array($key, self::BASE_KEYS, true)
            || preg_match('/^legal\/[a-z0-9-]{1,40}$/', $key) === 1;
    }

    /**
     * The route name whose SEO family matches a managed page, or null.
     * The Studio per-page SEO registry (Support/Pages.php) does not list
     * these routes; the override carries its own title/description, so the
     * theme view feeds the head directly without touching that registry.
     */
    public static function routeFor(string $key): ?string
    {
        return self::find($key)['route'] ?? null;
    }

    /**
     * One entry per legal document, taken from the SAME merged registry the
     * core controller serves (`LegalController::DOCUMENTS` extended by the
     * active theme's `legal` block). Wrapped in guards so a missing or
     * renamed core class degrades to the three base pages — the module must
     * never throw at the theme or the admin, matching the conventions of the
     * rest of this file.
     *
     * Legal documents are versioned core views: one Studio document replaces
     * the document for BOTH locales (a single stored body, not per-language),
     * which the summary says so admins are not surprised by the Turkish
     * reader seeing the same override. `seed_description` carries the full
     * English meta description for the "Import PNLCS default" seeder.
     *
     * @return array<int, array<string, string>>
     */
    private static function legalEntries(bool $includeUnavailable = false): array
    {
        if (! class_exists(\App\Http\Controllers\LegalController::class)
            || ! class_exists(\App\Support\LegalDocuments::class)) {
            return [];
        }
        try {
            $documents = \App\Support\LegalDocuments::merge(
                \App\Http\Controllers\LegalController::DOCUMENTS,
                \App\Support\LegalDocuments::theme()
            );
        } catch (\Throwable) {
            return [];
        }
        if (! is_array($documents)) {
            return [];
        }
        if (! $includeUnavailable) {
            // Core serves a slug through LegalController::published(), which
            // drops the tr_only statutory forms unless the shop's country is
            // Turkey or TurkishLegalForms is switched on. Public registry keys
            // must use the same filter; storage scans deliberately do not.
            $turkish = false;
            try {
                $turkish = strtoupper(trim((string) \App\Models\Setting::get('Country', ''))) === 'TR'
                    || (string) \App\Models\Setting::get('TurkishLegalForms', '0') === '1';
            } catch (\Throwable) {
                // Settings unreadable (bare container): core's own published()
                // would throw too, so keep the full list rather than guessing.
                $turkish = true;
            }
            $documents = array_filter($documents, static fn (array $meta): bool => empty($meta['tr_only']) || $turkish);
        }

        $out = [];
        foreach ($documents as $slug => $meta) {
            if (! is_string($slug) || preg_match('/^[a-z0-9-]{1,40}$/', $slug) !== 1 || ! is_array($meta)) {
                continue;
            }
            $title = self::legalMetaTitle($meta);
            if ($title === '') {
                continue;
            }
            $description = self::legalMetaDescription($meta);
            $out[] = [
                'key' => 'legal/'.$slug,
                'label' => $title,
                'path' => '/legal/'.$slug,
                'route' => 'legal.show',
                'title_key' => '',
                'description_key' => '',
                'summary' => mb_substr($description, 0, 140).($description !== '' ? ' Applies to every language.' : ''),
                'seed_description' => mb_substr($description, 0, 300),
                'core_kind' => 'legal',
            ];
        }

        return $out;
    }

    /**
     * The document's English title, falling back to the Turkish one (the
     * statutory forms are Turkish-only in tone but carry an English entry
     * too). No title, no entry — an unnamed document cannot be managed.
     *
     * @param  array<string, mixed>  $meta
     */
    private static function legalMetaTitle(array $meta): string
    {
        foreach (['en', 'tr'] as $locale) {
            $entry = is_array($meta[$locale] ?? null) ? $meta[$locale] : null;
            if (is_string($entry[0] ?? null) && trim($entry[0]) !== '') {
                return trim($entry[0]);
            }
        }

        return '';
    }

    /**
     * The document's English description, falling back to Turkish.
     *
     * @param  array<string, mixed>  $meta
     */
    private static function legalMetaDescription(array $meta): string
    {
        foreach (['en', 'tr'] as $locale) {
            $entry = is_array($meta[$locale] ?? null) ? $meta[$locale] : null;
            if (is_string($entry[1] ?? null) && trim($entry[1]) !== '') {
                return trim($entry[1]);
            }
        }

        return '';
    }

    /* ── Public read (theme side) ──────────────────────────────────────── */

    /**
     * The published override for a page, or null when the shipped PNLCS
     * page should render. Never throws at the theme: a missing row, a
     * disabled addon or unreadable storage all mean "keep the default".
     * The returned payload is re-sanitized on the way out, so a theme view
     * can feed it straight into the page renderer.
     *
     * @return array{title: string, description: string, document: array<string, mixed>, updated_at: string}|null
     */
    public static function published(string $key): ?array
    {
        if (! self::isValidKey($key)) {
            return null;
        }
        try {
            $all = self::publishedAll();
        } catch (\Throwable) {
            return null;
        }
        $payload = $all[$key] ?? null;
        if (! is_array($payload) || ! self::isActive($payload)) {
            return null;
        }

        return $payload;
    }

    /**
     * Whether a payload drives the public page: at least one section.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public static function isActive(?array $payload): bool
    {
        if ($payload === null) {
            return false;
        }
        $sections = $payload['document']['sections'] ?? null;

        return is_array($sections) && $sections !== [];
    }

    /**
     * Every published payload, keyed by page key. One settings read per
     * request, memoized the same way Settings does.
     *
     * @return array<string, array{title: string, description: string, document: array<string, mixed>, updated_at: string}>
     */
    public static function publishedAll(): array
    {
        // A deactivated addon must never keep serving stored page overrides:
        // the theme returns to the untouched PNLCS views when Studio is off.
        if (! self::addonActive()) {
            return [];
        }
        $request = app()->bound('request') && is_object(request()) ? request() : null;
        if ($request !== null) {
            self::$publishedByRequest ??= new \WeakMap();
            if (isset(self::$publishedByRequest[$request])) {
                $memo = self::$publishedByRequest[$request];

                return $memo === false ? [] : $memo;
            }
        }
        $out = [];
        try {
            // Fetch only site_page.* rows and their chunks in one query. The
            // broader addon map contains email and site-page histories, which
            // public reads never need to decrypt or materialize.
            $rawMap = AddonSetting::where('addon', self::ADDON)
                ->whereRaw('substr(setting, 1, ?) = ?', [strlen(self::KEY_PREFIX), self::KEY_PREFIX])
                ->get()
                ->pluck('value', 'setting')
                ->toArray();
            foreach (self::keys() as $key) {
                try {
                    $decoded = self::readJsonFromMap(self::KEY_PREFIX.$key, is_array($rawMap) ? $rawMap : []);
                } catch (\Throwable) {
                    continue;
                }
                $payload = self::decodePayload($decoded);
                if ($payload !== null) {
                    $out[$key] = $payload;
                }
            }
        } catch (\Throwable) {
            $out = [];
        }
        if ($request !== null) {
            self::$publishedByRequest ??= new \WeakMap();
            self::$publishedByRequest[$request] = $out === [] ? false : $out;
        }

        return $out;
    }

    /* ── Admin writes ──────────────────────────────────────────────────── */

    /**
     * Validate and normalise a posted payload: plain-text title and
     * description, document through Page::sanitize.
     *
     * @param  array<string, mixed>  $payload
     * @return array{title: string, description: string, document: array<string, mixed>}
     */
    public static function sanitize(array $payload): array
    {
        $title = is_scalar($payload['title'] ?? null) ? trim((string) $payload['title']) : '';
        $description = is_scalar($payload['description'] ?? null) ? trim((string) $payload['description']) : '';
        $document = is_array($payload['document'] ?? null)
            ? Page::sanitize($payload['document'])
            : Page::empty();

        return [
            'title' => mb_substr($title, 0, 160),
            'description' => mb_substr($description, 0, 300),
            'document' => $document,
        ];
    }

    /**
     * Publish a page override. The outgoing state — including "no override
     * yet" — is preserved in History first, exactly like the homepage save
     * does, so every publish stays reversible. The history push and the page
     * write share one DB transaction (the Settings::replacePage pattern), so
     * a failed write can never leave a dangling snapshot: the insert rolls
     * back with it.
     *
     * @param  array<string, mixed>  $payload
     * @return array{title: string, description: string, document: array<string, mixed>, updated_at: string}
     */
    public static function save(string $key, array $payload): array
    {
        if (! self::isStorageKey($key)) {
            throw new \InvalidArgumentException('Unknown page.');
        }
        $payload = self::sanitize($payload);
        self::withKeyLock($key, static function () use ($key, $payload): void {
            DB::transaction(static function () use ($key, $payload): void {
                self::pushHistory($key, self::storedPayload($key), 'Before save');
                $row = $payload + ['schema' => self::SCHEMA, 'updated_at' => date('c')];
                self::writeJson(self::KEY_PREFIX.$key, $row);
            });
        });
        self::clearCache();

        return $payload;
    }

    /**
     * Drop a page override so the shipped PNLCS page renders again. The
     * dropped document is preserved in History (and the absence itself is
     * recorded as a restorable state), so Reset is reversible. One
     * transaction covers the snapshot and the delete.
     */
    public static function reset(string $key): void
    {
        if (! self::isStorageKey($key)) {
            throw new \InvalidArgumentException('Unknown page.');
        }
        self::withKeyLock($key, static function () use ($key): void {
            DB::transaction(static function () use ($key): void {
                self::pushHistory($key, self::storedPayload($key), 'Before reset');
                self::deleteJson(self::KEY_PREFIX.$key);
            });
        });
        self::clearCache();
    }

    /**
     * The stored payload exactly as saved (already sanitized on write), or
     * null when the page has no override. Read without the public
     * active-section requirement: the editor shows a saved-but-empty page.
     *
     * @return array<string, mixed>|null
     */
    public static function storedPayload(string $key): ?array
    {
        if (! self::isStorageKey($key)) {
            return null;
        }
        try {
            return self::decodePayload(self::readJson(self::KEY_PREFIX.$key));
        } catch (\Throwable) {
            return null;
        }
    }

    /* ── Per-page history ──────────────────────────────────────────────── */

    /**
     * @return array<int, array{id: string, at: string, label: string, empty: bool}>
     */
    public static function revisions(string $key): array
    {
        $out = [];
        foreach (self::historyRows($key) as $row) {
            $out[] = [
                'id' => $row['id'],
                'at' => $row['at'],
                'label' => $row['label'],
                'empty' => $row['payload'] === null,
            ];
        }

        return $out;
    }

    /**
     * The stored payloads of a page's history, for media reference scans.
     * Read through SitePages (not raw rows) so chunked manifests decode; the
     * page's current payload is already part of publishedAll(). Unreadable
     * storage answers nothing — Media's caller treats that as "keep the
     * file".
     *
     * @return array<int, array<string, mixed>>
     */
    public static function historyDocuments(string $key): array
    {
        $out = [];
        foreach (self::historyEntries($key) as $row) {
            if (is_array($row['payload'])) {
                $out[] = $row['payload'];
            }
        }

        return $out;
    }

    /**
     * Full history rows (id/at/label/payload, newest first) for the
     * configuration export; revisions() is the editor's lighter projection
     * and drops the payloads the backup needs.
     *
     * @return array<int, array{id: string, at: string, label: string, payload: array<string, mixed>|null}>
     */
    public static function historyEntries(string $key): array
    {
        return self::historyRows($key);
    }

    /**
     * Replace a page's whole history list with restored rows (configuration
     * import). Rows arrive in SitePages::revisions()'s shape already
     * sanitized by the importer; ids and timestamps survive the round trip.
     * Throws when storage is unusable so the import can leave the existing
     * history intact.
     *
     * @param  array<int, array{id: string, at: string, label: string, payload: array<string, mixed>}>  $items
     */
    public static function restoreHistoryItems(string $key, array $items): void
    {
        if (! self::isStorageKey($key)) {
            throw new \InvalidArgumentException('Unknown page.');
        }
        $rows = [];
        foreach ($items as $row) {
            if (! is_array($row) || ! is_string($row['id'] ?? null)) {
                continue;
            }
            $rows[] = [
                'id' => preg_match('/^[a-f0-9]{12}$/', $row['id']) === 1 ? $row['id'] : bin2hex(random_bytes(6)),
                'at' => is_string($row['at'] ?? null) ? $row['at'] : date('c'),
                'label' => mb_substr(is_string($row['label'] ?? null) ? $row['label'] : 'Saved page', 0, 60),
                'payload' => is_array($row['payload'] ?? null) ? self::sanitize($row['payload']) : null,
            ];
            if (count($rows) >= self::MAX_HISTORY) {
                break;
            }
        }
        if ($rows === []) {
            return;
        }
        self::withKeyLock($key, static function () use ($key, $rows): void {
            DB::transaction(static function () use ($key, $rows): void {
                self::writeJson(self::HISTORY_PREFIX.$key, ['schema' => self::SCHEMA, 'items' => $rows]);
            });
        });
        self::clearCache();
    }

    /**
     * Restore one snapshot as the current override. A snapshot of the
     * "no override" state re-applies the reset (drops the override again).
     * The state being replaced is pushed to History first, so the action
     * itself is reversible. One transaction covers the snapshot and the
     * restore write.
     *
     * @return array<string, mixed>|null the restored payload (null = default page restored)
     */
    public static function restoreRevision(string $key, string $id): ?array
    {
        $target = null;
        foreach (self::historyRows($key) as $row) {
            if ($row['id'] === $id) {
                $target = $row;
                break;
            }
        }
        if ($target === null) {
            throw new \InvalidArgumentException('That revision no longer exists.');
        }
        self::withKeyLock($key, static function () use ($key, $target): void {
            DB::transaction(static function () use ($key, $target): void {
                self::pushHistory($key, self::storedPayload($key), 'Before restore');
                if ($target['payload'] === null) {
                    self::deleteJson(self::KEY_PREFIX.$key);

                    return;
                }
                self::writeJson(self::KEY_PREFIX.$key, $target['payload'] + ['schema' => self::SCHEMA, 'updated_at' => date('c')]);
            });
        });
        self::clearCache();

        return $target['payload'];
    }

    public static function deleteRevision(string $key, string $id): bool
    {
        $deleted = self::withKeyLock($key, static function () use ($key, $id): bool {
            return DB::transaction(static function () use ($key, $id): bool {
                $rows = self::historyRows($key);
                $kept = array_values(array_filter($rows, static fn (array $row): bool => $row['id'] !== $id));
                if (count($kept) === count($rows)) {
                    return false;
                }
                self::writeJson(self::HISTORY_PREFIX.$key, ['schema' => self::SCHEMA, 'items' => $kept]);

                return true;
            });
        });
        if ($deleted) {
            self::clearCache();
        }

        return $deleted;
    }

    /**
     * @return array<int, array{id: string, at: string, label: string, payload: array<string, mixed>|null}>
     */
    private static function historyRows(string $key): array
    {
        if (! self::isStorageKey($key)) {
            return [];
        }
        try {
            $raw = self::readJson(self::HISTORY_PREFIX.$key);
        } catch (\Throwable) {
            // Unreadable storage (disabled DB, bare CLI container) means no
            // snapshots, never a broken admin screen.
            return [];
        }
        $rows = is_array($raw['items'] ?? null) ? $raw['items'] : [];
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['id'] ?? null)) {
                continue;
            }
            $payload = is_array($row['payload'] ?? null) ? self::sanitize($row['payload']) : null;
            $out[] = [
                'id' => $row['id'],
                'at' => is_string($row['at'] ?? null) ? $row['at'] : date('c'),
                'label' => mb_substr(is_string($row['label'] ?? null) ? $row['label'] : 'Saved page', 0, 60),
                'payload' => $payload,
            ];
        }

        return array_slice($out, 0, self::MAX_HISTORY);
    }

    /**
     * Snapshot the current state at the top of the page's history. Newest
     * first, identical states collapse (compared on the sanitized form of
     * both sides, so an incoming payload equals a stored one even though
     * only the stored row carries an updated_at), capped.
     *
     * A snapshot row lives in the same 300 000-byte cell as the page, so an
     * over-sized row is pruned instead of rejected: the OLDEST snapshots are
     * dropped until the new one fits. Only a single snapshot that alone
     * exceeds MAX_ROW_BYTES throws — that is a real storage failure, not a
     * fullness the page can recover from.
     *
     * Callers run this inside their DB transaction; the returned row id is
     * not needed for rollback (the transaction rolls the insert back) but
     * the "did the push actually write" answer matters to tests.
     *
     * @param  array<string, mixed>|null  $payload
     * @return string|null the inserted snapshot's id, null when nothing was written
     */
    private static function pushHistory(string $key, ?array $payload, string $label): ?string
    {
        $payload = $payload === null ? null : self::sanitize($payload);
        $rows = self::historyRows($key);
        $incoming = self::encodedPayload($payload);
        // Identical states collapse: drop the stored twin so the new
        // snapshot replaces it instead of stacking a duplicate.
        foreach ($rows as $index => $row) {
            if (self::encodedPayload($row['payload']) === $incoming) {
                array_splice($rows, $index, 1);
                break;
            }
        }
        $rows = array_slice($rows, 0, self::MAX_HISTORY - 1);
        $newRow = [
            'id' => bin2hex(random_bytes(6)),
            'at' => date('c'),
            'label' => mb_substr($label, 0, 60),
            'payload' => $payload,
        ];
        // Size-aware pruning: one history cell, MAX_ROW_BYTES total. Keep
        // dropping the oldest snapshots while the newest still overflows;
        // a lone snapshot above the cap is a genuine failure.
        $attempt = [$newRow, ...$rows];
        while (count($attempt) > 1 && self::historyBytes($attempt) > self::MAX_ROW_BYTES) {
            array_pop($attempt);
        }
        if (self::historyBytes($attempt) > self::MAX_ROW_BYTES) {
            throw new \LengthException('The page snapshot exceeds the '.self::MAX_ROW_BYTES.'-byte storage limit. Shorten the page content.');
        }
        self::writeJson(self::HISTORY_PREFIX.$key, ['schema' => self::SCHEMA, 'items' => $attempt]);

        return $newRow['id'];
    }

    /**
     * The canonical comparison/size form of a snapshot payload. sanitize()
     * on both sides removes the stored/passed asymmetry that let duplicate
     * detection miss every real match.
     *
     * @param  array<string, mixed>|null  $payload
     */
    private static function encodedPayload(?array $payload): string
    {
        return $payload === null
            ? 'null'
            : (string) json_encode(self::sanitize($payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Total JSON size a history list occupies in its storage row. */
    private static function historyBytes(array $rows): int
    {
        // Unencodable content reports one byte beyond the row budget, so the
        // same oldest-first pruning / single-row failure policy still applies.
        return StoredJson::byteLength(
            ['schema' => self::SCHEMA, 'items' => $rows],
            self::MAX_IMPORT_DEPTH,
            self::MAX_ROW_BYTES + 1
        );
    }

    /**
     * Acquire every affected page lock in stable key order before an import
     * opens its transaction. The same page lock protects both the page row and
     * its history row, and it remains owned until the callback has committed.
     * Lock failures are closed: the callback is never run without a lock.
     *
     * @template TReturn
     * @param array<int, string> $keys
     * @param callable(): TReturn $callback
     * @return TReturn
     */
    public static function withLockedKeys(array $keys, callable $callback)
    {
        foreach ($keys as $key) {
            if (! is_string($key) || ! self::isStorageKey($key)) {
                throw new \DomainException('The configuration import contains an invalid site-page lock key; no settings were changed.');
            }
        }
        $keys = array_values(array_unique($keys));
        sort($keys, SORT_STRING);
        $previousHeld = self::$heldKeyLocks;
        $previousLocks = self::$heldLocks;
        $toAcquire = array_values(array_filter($keys, static fn (string $key): bool => ! isset(self::$heldKeyLocks[$key])));
        if ($previousHeld !== [] && $toAcquire !== []) {
            $heldKeys = array_keys($previousHeld);
            sort($heldKeys, SORT_STRING);
            if ($toAcquire[0] < $heldKeys[count($heldKeys) - 1]) {
                throw new \DomainException('The configuration import requested site-page locks out of order; no settings were changed.');
            }
        }

        $locks = [];
        try {
            foreach ($toAcquire as $key) {
                $name = 'cloudzy_studio:site_page_lock.'.md5($key);
                try {
                    // The longer lease covers the full bounded import while
                    // retaining expiry recovery if the PHP process dies.
                    $lock = Cache::lock($name, self::IMPORT_LOCK_TTL);
                    $lock->block(self::LOCK_TTL);
                } catch (LockTimeoutException $exception) {
                    throw new \DomainException('Another update to page "'.$key.'" is still being saved; retry the configuration import.', 0, $exception);
                } catch (\Throwable $exception) {
                    throw new \DomainException('Could not safely lock page "'.$key.'"; no configuration changes were made.', 0, $exception);
                }
                $locks[] = $lock;
                self::$heldKeyLocks[$key] = true;
                self::$heldLocks[$key] = $lock;
            }

            return $callback();
        } finally {
            foreach (array_reverse($locks) as $lock) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                }
            }
            self::$heldKeyLocks = $previousHeld;
            self::$heldLocks = $previousLocks;
        }
    }

    /**
     * Renew every lock held by a surrounding import. If a store cannot renew
     * an owned lease, the open transaction must fail before it can commit.
     */
    public static function refreshHeldLocks(): void
    {
        foreach (self::$heldLocks as $key => $lock) {
            try {
                if (! method_exists($lock, 'refresh') || ! $lock->refresh(self::IMPORT_LOCK_TTL)) {
                    throw new \RuntimeException('The lock lease is no longer owned.');
                }
            } catch (\Throwable $exception) {
                throw new \DomainException('Could not renew the lock for page "'.$key.'"; no configuration changes were committed.', 0, $exception);
            }
        }
    }

    /**
     * Serialize a page/history read-modify-write cycle behind the same lock
     * used by all-page imports. Lock errors must never become an unprotected
     * write.
     *
     * @template TReturn
     * @param callable(): TReturn $callback
     * @return TReturn
     */
    private static function withKeyLock(string $key, callable $callback)
    {
        if (isset(self::$heldKeyLocks[$key])) {
            self::refreshHeldLocks();

            return $callback();
        }

        try {
            $lock = Cache::lock('cloudzy_studio:site_page_lock.'.md5($key), self::LOCK_TTL);
        } catch (\Throwable $exception) {
            throw new \RuntimeException('Could not safely lock page "'.$key.'"; no changes were made.', 0, $exception);
        }
        $acquired = false;
        try {
            try {
                $lock->block(self::LOCK_TTL);
                $acquired = true;
            } catch (LockTimeoutException $exception) {
                throw new \RuntimeException('Another update to page "'.$key.'" is still being saved; retry in a moment.', 0, $exception);
            } catch (\Throwable $exception) {
                throw new \RuntimeException('Could not safely lock page "'.$key.'"; no changes were made.', 0, $exception);
            }

            return $callback();
        } finally {
            if ($acquired) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                }
            }
        }
    }

    /**
     * The stored payload decoded and re-sanitized, or null when absent or
     * structurally unusable. A row whose JSON exceeds today's limits is
     * treated as absent rather than fatal — the shipped page keeps working.
     *
     * @return array{title: string, description: string, document: array<string, mixed>, updated_at: string}|null
     */
    private static function decodePayload(array $raw): ?array
    {
        if ($raw === [] || ! is_array($raw['document'] ?? null)) {
            return null;
        }
        try {
            $payload = self::sanitize($raw);
        } catch (\Throwable) {
            return null;
        }

        return $payload + ['updated_at' => is_string($raw['updated_at'] ?? null) ? $raw['updated_at'] : ''];
    }

    /* ── Storage: encrypted addon_settings rows, chunked when large ────── */

    /**
     * Invalidate this class's request memo and every downstream cache
     * (Settings' request memo and the theme view model) through the one
     * public path the addon already exposes.
     */
    public static function clearCache(): void
    {
        if (app()->bound('request') && is_object(request())) {
            if (self::$publishedByRequest !== null) {
                unset(self::$publishedByRequest[request()]);
            }
        }
        // The derived key list follows the merged legal registry, which reads
        // the active theme's manifest; recompute it instead of trusting a
        // process-lifetime value after a settings write.
        self::$keys = null;
        Settings::clearCache();
    }

    /**
     * Whether the addon is active. Unknown in a bare CLI/test container with
     * no AddonManager: keep stored settings there instead of hiding them.
     */
    private static function addonActive(): bool
    {
        try {
            return app(\App\Services\AddonManager::class)->isActive(self::ADDON);
        } catch (\Throwable) {
            return true;
        }
    }

    /** @return array<string, mixed> */
    private static function readJson(string $key): array
    {
        return StoredJson::readKey(
            self::ADDON,
            $key,
            StoredJson::CHUNK_SUFFIX,
            StoredJson::CHUNK_MANIFEST,
            self::MAX_ROW_BYTES,
            self::MAX_JSON_CHUNKS,
            self::MAX_IMPORT_DEPTH
        );
    }

    /**
     * Decode a stored row from an already-fetched settings map: the batched
     * publishedAll() read passes the whole decrypted addon map so public
     * requests cost one query; the per-key read passes the row plus its
     * chunk rows. A manifest whose chunks are missing answers an empty
     * (absent) row.
     *
     * @param  array<string, mixed>  $map
     * @return array<string, mixed>
     */
    private static function readJsonFromMap(string $key, array $map): array
    {
        return StoredJson::readFromMap(
            $key,
            $map,
            StoredJson::CHUNK_SUFFIX,
            StoredJson::CHUNK_MANIFEST,
            self::MAX_ROW_BYTES,
            self::MAX_JSON_CHUNKS,
            self::MAX_IMPORT_DEPTH
        );
    }

    /** @param array<string, mixed> $value */
    private static function writeJson(string $key, array $value): void
    {
        $json = StoredJson::encode($value, self::MAX_IMPORT_DEPTH, 'Cloudzy Studio page cannot be encoded as bounded JSON.');
        if (strlen($json) > self::MAX_ROW_BYTES) {
            throw new \LengthException('Cloudzy Studio page exceeds its storage limit.');
        }

        StoredJson::write(
            self::ADDON,
            $key,
            $json,
            StoredJson::CHUNK_SUFFIX,
            StoredJson::CHUNK_MANIFEST,
            StoredJson::CHUNK_BYTES,
            StoredJson::MAX_ENCRYPTED_BYTES,
            true,
            'Cloudzy Studio page chunk exceeds the encrypted value limit.',
            'Cloudzy Studio page could not be chunked safely.',
            'Cloudzy Studio page chunk exceeds the encrypted value limit.'
        );
    }

    private static function deleteJson(string $key): void
    {
        StoredJson::delete(self::ADDON, $key, StoredJson::CHUNK_SUFFIX);
    }
}
