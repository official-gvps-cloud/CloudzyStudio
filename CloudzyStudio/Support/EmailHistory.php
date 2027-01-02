<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Per-template history for the Studio "Emails" screen.
 *
 * Each snapshot is the wording a template had before a changed save (or
 * before a restore), kept newest first in one encrypted addon_settings row
 * keyed `email_history.<templateId>`:
 *
 *   {"schema":1,"items":[{"id":"…","saved_at":"<ISO 8601>","subject":"…","message":"…"}]}
 *
 * Storage follows the addon's convention (no addon-owned tables) and the
 * same chunked format SitePages uses: a JSON body whose encrypted value would
 * exceed MAX_ENCRYPTED_VALUE_BYTES is split into JSON_CHUNK_BYTES chunks
 * behind a manifest row. At most MAX_HISTORY snapshots are kept; identical
 * subject+message pairs collapse to the newest entry. Nothing here sends mail.
 */
final class EmailHistory
{
    /** Matches Settings::ADDON; kept literal so this file stands alone. */
    public const ADDON = 'cloudzy_studio';

    public const SCHEMA = 1;

    public const KEY_PREFIX = 'email_history.';

    private const MAX_JSON_CHUNKS = 1200;

    /** Largest JSON body accepted for one stored row. */
    public const MAX_ROW_BYTES = 300000;

    /** How many snapshots History keeps per template (newest first). */
    public const MAX_HISTORY = 12;

    /** Longest subject shown in the History panel before an ellipsis. */
    public const SUBJECT_PREVIEW = 80;

    /** Longest message excerpt shown in the History panel. */
    public const EXCERPT_LENGTH = 140;

    private const MAX_JSON_DEPTH = 64;

    /**
     * Every stored snapshot for one template, newest first.
     *
     * @return array<int, array{id: string, saved_at: string, subject: string, message: string}>
     */
    public static function snapshots(int $templateId): array
    {
        try {
            $raw = self::readJson(self::key($templateId));
        } catch (\Throwable) {
            // Unreadable storage (disabled DB, bare CLI container) means no
            // snapshots, never a broken admin screen.
            return [];
        }

        $rows = is_array($raw['items'] ?? null) ? $raw['items'] : [];
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['id'] ?? null)
                || preg_match('/^[a-f0-9]{12}$/', $row['id']) !== 1) {
                continue;
            }
            $out[] = [
                'id' => $row['id'],
                'saved_at' => is_string($row['saved_at'] ?? null) ? $row['saved_at'] : '',
                'subject' => is_string($row['subject'] ?? null) ? $row['subject'] : '',
                'message' => is_string($row['message'] ?? null) ? $row['message'] : '',
            ];
        }

        return array_slice($out, 0, self::MAX_HISTORY);
    }

    /**
     * The list the History panel shows: saved time, truncated subject and a
     * one-line plain-text excerpt.
     *
     * @return array<int, array{id: string, saved_at: string, subject: string, excerpt: string}>
     */
    public static function summaries(int $templateId): array
    {
        return self::summarize(self::snapshots($templateId));
    }

    /**
     * Pure mapping from full snapshots to the panel list.
     *
     * @param  array<int, array{id?: mixed, saved_at?: mixed, subject?: mixed, message?: mixed}>  $snapshots
     * @return array<int, array{id: string, saved_at: string, subject: string, excerpt: string}>
     */
    public static function summarize(array $snapshots): array
    {
        $out = [];
        foreach ($snapshots as $row) {
            $subject = trim(is_scalar($row['subject'] ?? null) ? (string) $row['subject'] : '');
            if (mb_strlen($subject) > self::SUBJECT_PREVIEW) {
                $subject = rtrim(mb_substr($subject, 0, self::SUBJECT_PREVIEW - 1)).'…';
            }

            $message = str_replace(["\r\n", "\r"], "\n", is_scalar($row['message'] ?? null) ? (string) $row['message'] : '');
            $excerpt = '';
            foreach (explode("\n", $message) as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $excerpt = $line;
                    break;
                }
            }
            $excerpt = preg_replace('/\s+/u', ' ', $excerpt) ?? $excerpt;
            if (mb_strlen($excerpt) > self::EXCERPT_LENGTH) {
                $excerpt = rtrim(mb_substr($excerpt, 0, self::EXCERPT_LENGTH - 1)).'…';
            }

            $out[] = [
                'id' => is_scalar($row['id'] ?? null) ? (string) $row['id'] : '',
                'saved_at' => is_scalar($row['saved_at'] ?? null) ? (string) $row['saved_at'] : '',
                'subject' => $subject,
                'excerpt' => $excerpt,
            ];
        }

        return $out;
    }

    /**
     * One snapshot by id, or null when it no longer exists.
     *
     * @return array{id: string, saved_at: string, subject: string, message: string}|null
     */
    public static function find(int $templateId, string $id): ?array
    {
        foreach (self::snapshots($templateId) as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Store a snapshot at the top of the template's history. The values are
     * re-sanitised with the email engine's save-time rules, an identical
     * older snapshot collapses into the new one, and the list is capped at
     * MAX_HISTORY.
     *
     * The row must also fit MAX_ROW_BYTES. Count-only capping is not enough:
     * a few big bodies would exceed the storage limit and the write would
     * fail wholesale, so when the row is over budget the OLDEST snapshots
     * are trimmed until it fits — history shrinks instead of silently
     * refusing to record. A single snapshot that alone exceeds the cap is
     * the one case nothing may be dropped for: it throws (LengthException)
     * so the caller can tell the admin the change was not recorded, while
     * the template save itself still stands.
     *
     * @throws \LengthException when one snapshot alone exceeds MAX_ROW_BYTES
     */
    public static function push(int $templateId, string $subject, string $message): void
    {
        $subject = EmailTemplates::sanitizeSubject($subject);
        $message = EmailTemplates::sanitizeMessage($message);

        $rows = self::snapshots($templateId);
        foreach ($rows as $index => $row) {
            if ($row['subject'] === $subject && $row['message'] === $message) {
                array_splice($rows, $index, 1);
                break;
            }
        }
        array_unshift($rows, [
            'id' => bin2hex(random_bytes(6)),
            'saved_at' => date('c'),
            'subject' => $subject,
            'message' => $message,
        ]);

        $rows = array_slice($rows, 0, self::MAX_HISTORY);
        $rows = self::capRows($rows);

        self::writeJson(self::key($templateId), [
            'schema' => self::SCHEMA,
            'items' => $rows,
        ]);
    }

    /**
     * Replace a template's archived history without changing the rows. Unlike
     * push()/capRows(), restore never prunes a valid snapshot: an invalid or
     * over-budget import fails so its caller can roll back the whole backup.
     *
     * @param array<int, mixed> $snapshots
     *
     * @throws \InvalidArgumentException when an archived row is malformed
     * @throws \LengthException when the full history exceeds the storage cap
     */
    public static function restoreSnapshots(int $templateId, array $snapshots): void
    {
        if ($templateId < 1 || ! array_is_list($snapshots)) {
            throw new \InvalidArgumentException('The email history template ID or snapshot list is invalid.');
        }
        if (count($snapshots) > self::MAX_HISTORY) {
            throw new \LengthException('Cloudzy Studio email history for template '.$templateId.' exceeds its '.self::MAX_HISTORY.' snapshot limit.');
        }

        $items = [];
        foreach ($snapshots as $index => $snapshot) {
            if (! is_array($snapshot)
                || ! is_string($snapshot['id'] ?? null)
                || preg_match('/^[a-f0-9]{12}$/', $snapshot['id']) !== 1
                || ! is_string($snapshot['saved_at'] ?? null)
                || ! is_string($snapshot['subject'] ?? null)
                || ! is_string($snapshot['message'] ?? null)
                || EmailTemplates::sanitizeSubject($snapshot['subject']) !== $snapshot['subject']
                || EmailTemplates::sanitizeMessage($snapshot['message']) !== $snapshot['message']) {
                throw new \InvalidArgumentException('Email history snapshot '.((int) $index + 1).' for template '.$templateId.' is invalid; no snapshots were imported.');
            }
            $items[] = [
                'id' => $snapshot['id'],
                'saved_at' => $snapshot['saved_at'],
                'subject' => $snapshot['subject'],
                'message' => $snapshot['message'],
            ];
        }

        if (self::rowBytes($items) > self::MAX_ROW_BYTES) {
            throw new \LengthException('Cloudzy Studio email history for template '.$templateId.' exceeds the '.self::MAX_ROW_BYTES.'-byte storage limit; no snapshots were imported.');
        }

        if ($items === []) {
            StoredJson::delete(self::ADDON, self::key($templateId), StoredJson::CHUNK_SUFFIX);

            return;
        }

        self::writeJson(self::key($templateId), ['schema' => self::SCHEMA, 'items' => $items]);
    }

    /**
     * Fit a snapshot list into storage: capped at MAX_HISTORY, then trimmed
     * OLDEST-first while the encoded row would exceed MAX_ROW_BYTES. The
     * newest snapshot may never be dropped for size — everything it replaced
     * is already behind it, so losing it would lose exactly the wording the
     * last save discarded. A single snapshot that alone exceeds the cap is
     * the one case where nothing may be pruned: it throws (LengthException)
     * so the caller can tell the admin the change was not recorded.
     *
     * @param  array<int, array{id: string, saved_at: string, subject: string, message: string}>  $rows
     * @return array<int, array{id: string, saved_at: string, subject: string, message: string}>
     *
     * @throws \LengthException when one snapshot alone exceeds MAX_ROW_BYTES
     */
    public static function capRows(array $rows): array
    {
        $rows = array_slice($rows, 0, self::MAX_HISTORY);

        while (count($rows) > 1 && self::rowBytes($rows) > self::MAX_ROW_BYTES) {
            array_pop($rows);
        }
        if (self::rowBytes($rows) > self::MAX_ROW_BYTES) {
            throw new \LengthException('Cloudzy Studio email history snapshot exceeds its storage limit.');
        }

        return $rows;
    }

    /**
     * Remove exactly one snapshot by id — the rollback for a write that
     * failed after a snapshot was pushed. Only the snapshot the failed
     * action created is ever passed here: pre-existing snapshots are never
     * touched. Returns false when the id no longer exists.
     */
    public static function forget(int $templateId, string $id): bool
    {
        if (preg_match('/^[a-f0-9]{12}$/', $id) !== 1) {
            return false;
        }
        $rows = self::snapshots($templateId);
        $kept = array_values(array_filter($rows, fn (array $row): bool => $row['id'] !== $id));
        if (count($kept) === count($rows)) {
            return false;
        }

        self::writeJson(self::key($templateId), ['schema' => self::SCHEMA, 'items' => $kept]);

        return true;
    }

    /**
     * The size of the stored JSON body for one list of snapshots — the exact
     * encoding writeJson() persists, so the pruning in capRows() agrees with
     * what the writer would refuse.
     *
     * @param  array<int, array{id: string, saved_at: string, subject: string, message: string}>  $rows
     */
    public static function rowBytes(array $rows): int
    {
        return StoredJson::byteLength(
            ['schema' => self::SCHEMA, 'items' => $rows],
            self::MAX_JSON_DEPTH,
            PHP_INT_MAX
        );
    }

    private static function key(int $templateId): string
    {
        return self::KEY_PREFIX.max(0, $templateId);
    }

    /* ── Storage: encrypted addon_settings rows, chunked when large ───── */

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
            self::MAX_JSON_DEPTH
        );
    }

    /** @param array<string, mixed> $value */
    private static function writeJson(string $key, array $value): void
    {
        $json = StoredJson::encode(
            $value,
            self::MAX_JSON_DEPTH,
            'Cloudzy Studio email history cannot be encoded as bounded JSON.'
        );
        if (strlen($json) > self::MAX_ROW_BYTES) {
            throw new \LengthException('Cloudzy Studio email history exceeds its storage limit.');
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
            'Cloudzy Studio email history chunk exceeds the encrypted value limit.',
            'Cloudzy Studio email history could not be chunked safely.',
            'Cloudzy Studio email history chunk exceeds the encrypted value limit.'
        );
    }
}
