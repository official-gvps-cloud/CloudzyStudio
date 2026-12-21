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

        if ($token === null || ! isset($drafts[$token])) {
            $token = bin2hex(random_bytes(12));
        }

        // Newest first, including multiple writes during the same second.
        $drafts = [$token => ['document' => Page::sanitize($document), 'at' => time()]] + $drafts;
        self::store(array_slice($drafts, 0, self::MAX_DRAFTS, true));

        return $token;
    }

    /**
     * The stored document for a token, or null when unknown / expired.
     *
     * @return array<string, mixed>|null
     */
    public static function get(string $token): ?array
    {
        $entry = self::all()[$token] ?? null;

        return $entry === null ? null : Page::sanitize($entry['document']);
    }

    /** @return list<array<string, mixed>> Current session only, for media reference checks. */
    public static function documents(): array
    {
        return array_column(self::all(), 'document');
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

        if (! is_array($raw)) {
            return [];
        }

        $cutoff = time() - self::TTL_SECONDS;
        $valid = [];
        foreach ($raw as $token => $entry) {
            if (is_string($token) && preg_match('/\A[a-f0-9]{24}\z/', $token)
                && is_array($entry) && is_int($entry['at'] ?? null) && $entry['at'] > $cutoff
                && ($entry['document']['schema'] ?? null) === Page::SCHEMA
                && is_array($entry['document']['sections'] ?? null)
                && array_is_list($entry['document']['sections'])) {
                $valid[$token] = $entry;
            }
        }
        if (count($valid) !== count($raw)) {
            self::store($valid);
        }

        return $valid;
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

}
