<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Short-lived storage for the Website builder's live draft.
 *
 * The editor posts the current document to get a preview token; the canvas
 * iframe loads the preview route with that token. The draft lives in the
 * session (not the database) and expires after two hours, so an abandoned
 * builder never leaves half-edited state behind and the published homepage
 * only changes when Save is pressed.
 *
 * The token is random and bound to the admin's session: another admin, or
 * the same admin in another browser, cannot read it.
 */
final class Draft
{
    private const SESSION_KEY = 'cloudzy_studio.website_drafts';

    private const TTL_SECONDS = 7200;

    private const MAX_DRAFTS = 8;

    /**
     * Store a sanitised document and return its token.
     *
     * @param  array<string, mixed>  $document
     */
    public static function put(array $document): string
    {
        return self::save(null, $document);
    }

    /**
     * Create a draft, or update an existing token's draft in place. The
     * builder autosaves repeatedly against the same token so an editing
     * session does not create a new row on every change.
     *
     * @param  array<string, mixed>  $document
     */
    public static function save(?string $token, array $document): string
    {
        $drafts = self::all();

        if (is_string($token) && preg_match('/^[a-f0-9]{24}$/', $token) && isset($drafts[$token]) && is_array($drafts[$token])) {
            $drafts[$token]['document'] = Page::sanitize($document);
            $drafts[$token]['at'] = time();
            self::prune($drafts);
            self::store($drafts);

            return $token;
        }

        $token = bin2hex(random_bytes(12));
        $drafts[$token] = ['document' => Page::sanitize($document), 'at' => time()];
        self::prune($drafts);
        self::store($drafts);

        return $token;
    }

    /**
     * The stored document for a token, or null when unknown / expired.
     *
     * @return array<string, mixed>|null
     */
    public static function get(string $token): ?array
    {
        if (! preg_match('/^[a-f0-9]{24}$/', $token)) {
            return null;
        }
        $drafts = self::all();
        $entry = $drafts[$token] ?? null;
        if (! is_array($entry) || ! is_array($entry['document'] ?? null)) {
            return null;
        }
        if ((int) ($entry['at'] ?? 0) + self::TTL_SECONDS < time()) {
            unset($drafts[$token]);
            self::store($drafts);

            return null;
        }

        return Page::sanitize($entry['document']);
    }

    /**
     * @return array<string, array{document: array<string, mixed>, at: int}>
     */
    private static function all(): array
    {
        try {
            $raw = session(self::SESSION_KEY);
        } catch (\Throwable) {
            return [];
        }

        return is_array($raw) ? $raw : [];
    }

    /**
     * @param  array<string, array{document: array<string, mixed>, at: int}>  $drafts
     */
    private static function store(array $drafts): void
    {
        try {
            session([self::SESSION_KEY => $drafts]);
        } catch (\Throwable) {
        }
    }

    /**
     * Drop expired entries and cap the list to the newest few.
     *
     * @param  array<string, array{document: array<string, mixed>, at: int}>  $drafts
     */
    private static function prune(array &$drafts): void
    {
        $cutoff = time() - self::TTL_SECONDS;
        foreach ($drafts as $token => $entry) {
            if (! is_array($entry) || (int) ($entry['at'] ?? 0) < $cutoff) {
                unset($drafts[$token]);
            }
        }
        if (count($drafts) > self::MAX_DRAFTS) {
            uasort($drafts, fn ($a, $b) => ((int) ($b['at'] ?? 0)) <=> ((int) ($a['at'] ?? 0)));
            $drafts = array_slice($drafts, 0, self::MAX_DRAFTS, true);
        }
    }
}
