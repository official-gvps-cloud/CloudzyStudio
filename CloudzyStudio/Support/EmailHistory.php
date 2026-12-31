<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Models\AddonSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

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

    private const CHUNK_SUFFIX = '.chunk.';

    private const CHUNK_MANIFEST = 'cloudzy-chunked-json-v1';

    private const JSON_CHUNK_BYTES = 30 * 1024;

    private const MAX_ENCRYPTED_VALUE_BYTES = 60000;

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

        self::writeJson(self::KEY_PREFIX.$templateId, [
            'schema' => self::SCHEMA,
            'items' => array_slice($rows, 0, self::MAX_HISTORY),
        ]);
    }

    private static function key(int $templateId): string
    {
        return self::KEY_PREFIX.max(0, $templateId);
    }

    /* ── Storage: encrypted addon_settings rows, chunked when large ───── */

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
            $json = json_encode(
                $value,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                self::MAX_JSON_DEPTH
            );
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException('Cloudzy Studio email history cannot be encoded as bounded JSON.', 0, $exception);
        }
        if (strlen($json) > self::MAX_ROW_BYTES) {
            throw new \LengthException('Cloudzy Studio email history exceeds its storage limit.');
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
                throw new \LengthException('Cloudzy Studio email history could not be chunked safely.');
            }
            if (strlen(Crypt::encryptString($chunk)) > self::MAX_ENCRYPTED_VALUE_BYTES) {
                throw new \LengthException('Cloudzy Studio email history chunk exceeds the encrypted value limit.');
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
        $decoded = json_decode($raw, true, self::MAX_JSON_DEPTH);

        return is_array($decoded) ? $decoded : [];
    }
}
