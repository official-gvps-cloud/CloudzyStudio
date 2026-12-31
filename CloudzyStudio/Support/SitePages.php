<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Models\AddonSetting;
use Illuminate\Support\Facades\Crypt;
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

    private const CHUNK_SUFFIX = '.chunk.';

    private const CHUNK_MANIFEST = 'cloudzy-chunked-json-v1';

    private const JSON_CHUNK_BYTES = 30 * 1024;

    private const MAX_ENCRYPTED_VALUE_BYTES = 60000;

    /** Largest JSON body accepted for one stored row (payload or history). */
    public const MAX_ROW_BYTES = 300000;

    /** How many per-page snapshots History keeps (newest first). */
    public const MAX_HISTORY = 12;

    public const MAX_IMPORT_DEPTH = 64;

    /** The three corporate pages that are not legal documents, in list order. */
    public const BASE_KEYS = ['about', 'ssl', 'mail-setup'];

    /** @var array<int, string>|null */
    private static ?array $keys = null;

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
    private static function legalEntries(): array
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
            foreach (self::keys() as $key) {
                $payload = self::decodePayload(self::readJson(self::KEY_PREFIX.$key));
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
     * does, so every publish stays reversible.
     *
     * @param  array<string, mixed>  $payload
     * @return array{title: string, description: string, document: array<string, mixed>, updated_at: string}
     */
    public static function save(string $key, array $payload): array
    {
        if (! self::isValidKey($key)) {
            throw new \InvalidArgumentException('Unknown page.');
        }
        $payload = self::sanitize($payload);
        self::pushHistory($key, self::storedPayload($key), 'Before save');

        $row = $payload + ['schema' => self::SCHEMA, 'updated_at' => date('c')];
        try {
            self::writeJson(self::KEY_PREFIX.$key, $row);
        } catch (\LengthException $exception) {
            // Roll the history push back conceptually: drop the snapshot this
            // save created so a failed save leaves no dangling entry.
            self::popHistory($key, 'Before save');
            throw $exception;
        }
        self::clearCache();

        return $payload;
    }

    /**
     * Drop a page override so the shipped PNLCS page renders again. The
     * dropped document is preserved in History (and the absence itself is
     * recorded as a restorable state), so Reset is reversible.
     */
    public static function reset(string $key): void
    {
        if (! self::isValidKey($key)) {
            throw new \InvalidArgumentException('Unknown page.');
        }
        self::pushHistory($key, self::storedPayload($key), 'Before reset');
        self::deleteJson(self::KEY_PREFIX.$key);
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
        if (! self::isValidKey($key)) {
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
     * Restore one snapshot as the current override. A snapshot of the
     * "no override" state re-applies the reset (drops the override again).
     * The state being replaced is pushed to History first, so the action
     * itself is reversible.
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
        self::pushHistory($key, self::storedPayload($key), 'Before restore');
        if ($target['payload'] === null) {
            self::deleteJson(self::KEY_PREFIX.$key);
            self::clearCache();

            return null;
        }
        self::writeJson(self::KEY_PREFIX.$key, $target['payload'] + ['schema' => self::SCHEMA, 'updated_at' => date('c')]);
        self::clearCache();

        return $target['payload'];
    }

    public static function deleteRevision(string $key, string $id): bool
    {
        $rows = self::historyRows($key);
        $kept = array_values(array_filter($rows, static fn (array $row): bool => $row['id'] !== $id));
        if (count($kept) === count($rows)) {
            return false;
        }
        self::writeJson(self::HISTORY_PREFIX.$key, ['schema' => self::SCHEMA, 'items' => $kept]);

        return true;
    }

    /**
     * @return array<int, array{id: string, at: string, label: string, payload: array<string, mixed>|null}>
     */
    private static function historyRows(string $key): array
    {
        if (! self::isValidKey($key)) {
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
     * first, identical consecutive states collapse, capped.
     *
     * @param  array<string, mixed>|null  $payload
     */
    private static function pushHistory(string $key, ?array $payload, string $label): void
    {
        $rows = self::historyRows($key);
        $encoded = $payload === null ? 'null' : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        foreach ($rows as $index => $row) {
            $rowJson = $row['payload'] === null ? 'null' : json_encode($row['payload'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($rowJson === $encoded) {
                array_splice($rows, $index, 1);
                break;
            }
        }
        array_unshift($rows, [
            'id' => bin2hex(random_bytes(6)),
            'at' => date('c'),
            'label' => mb_substr($label, 0, 60),
            'payload' => $payload === null ? null : self::sanitize($payload),
        ]);
        self::writeJson(self::HISTORY_PREFIX.$key, ['schema' => self::SCHEMA, 'items' => array_slice($rows, 0, self::MAX_HISTORY)]);
    }

    /**
     * Remove the snapshot a failed write created, so a save that could not
     * be stored leaves the history exactly as it was.
     */
    private static function popHistory(string $key, string $label): void
    {
        foreach (self::historyRows($key) as $row) {
            if ($row['label'] === $label) {
                self::deleteRevision($key, $row['id']);

                return;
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
        $raw = self::settingValue($key);
        $decoded = self::decode($raw);
        if (($decoded['_cloudzy_storage'] ?? null) !== self::CHUNK_MANIFEST) {
            return $decoded;
        }
        $count = $decoded['chunks'] ?? null;
        $bytes = $decoded['bytes'] ?? null;
        $hash = $decoded['sha256'] ?? null;
        if (! is_int($count) || $count < 1 || $count > 1200 || ! is_int($bytes)
            || $bytes < 1 || $bytes > self::MAX_ROW_BYTES || ! is_string($hash)) {
            return [];
        }
        $json = '';
        for ($index = 0; $index < $count; $index++) {
            $chunk = self::settingValue($key.self::CHUNK_SUFFIX.str_pad((string) $index, 4, '0', STR_PAD_LEFT));
            if (! is_string($chunk)) {
                return [];
            }
            $json .= $chunk;
            if (strlen($json) > self::MAX_ROW_BYTES) {
                return [];
            }
        }
        if (strlen($json) !== $bytes || ! hash_equals($hash, hash('sha256', $json))) {
            return [];
        }

        return self::decode($json);
    }

    /** @param array<string, mixed> $value */
    private static function writeJson(string $key, array $value): void
    {
        try {
            $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR, self::MAX_IMPORT_DEPTH);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException('Cloudzy Studio page cannot be encoded as bounded JSON.', 0, $exception);
        }
        if (strlen($json) > self::MAX_ROW_BYTES) {
            throw new \LengthException('Cloudzy Studio page exceeds its storage limit.');
        }
        DB::transaction(function () use ($key, $json): void {
            if (strlen(Crypt::encryptString($json)) > self::MAX_ENCRYPTED_VALUE_BYTES) {
                self::writeChunkedJson($key, $json);

                return;
            }
            AddonSetting::setSetting(self::ADDON, $key, $json);
            self::deleteChunksForKey($key);
        });
    }

    private static function writeChunkedJson(string $key, string $json): void
    {
        $chunks = [];
        for ($offset = 0, $length = strlen($json); $offset < $length;) {
            $chunk = mb_strcut($json, $offset, self::JSON_CHUNK_BYTES, 'UTF-8');
            if ($chunk === '') {
                throw new \LengthException('Cloudzy Studio page could not be chunked safely.');
            }
            if (strlen(Crypt::encryptString($chunk)) > self::MAX_ENCRYPTED_VALUE_BYTES) {
                throw new \LengthException('Cloudzy Studio page chunk exceeds the encrypted value limit.');
            }
            $chunks[] = $chunk;
            $offset += strlen($chunk);
        }
        $manifest = json_encode([
            '_cloudzy_storage' => self::CHUNK_MANIFEST,
            'chunks' => count($chunks),
            'bytes' => strlen($json),
            'sha256' => hash('sha256', $json),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        AddonSetting::setSetting(self::ADDON, $key, $manifest);
        foreach ($chunks as $index => $chunk) {
            AddonSetting::setSetting(self::ADDON, $key.self::CHUNK_SUFFIX.str_pad((string) $index, 4, '0', STR_PAD_LEFT), $chunk);
        }
        self::deleteChunksForKey($key, count($chunks));
    }

    private static function deleteJson(string $key): void
    {
        DB::transaction(function () use ($key): void {
            AddonSetting::setSetting(self::ADDON, $key, null);
            self::deleteChunksForKey($key);
        });
    }

    private static function deleteChunksForKey(string $key, int $keep = 0): void
    {
        $prefix = $key.self::CHUNK_SUFFIX;
        $rows = AddonSetting::where('addon', self::ADDON)
            ->whereRaw('substr(setting, 1, ?) = ?', [strlen($prefix), $prefix])
            ->get();
        foreach ($rows as $row) {
            if (preg_match('/\.chunk\.(\d+)$/', (string) $row->setting, $match) && (int) $match[1] >= $keep) {
                $row->delete();
            }
        }
    }

    /** @return mixed */
    private static function settingValue(string $key)
    {
        return AddonSetting::getSetting(self::ADDON, $key);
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
}
