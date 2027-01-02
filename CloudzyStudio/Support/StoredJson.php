<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Models\AddonSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Shared mechanics for JSON values stored in PNLCS's encrypted addon_settings.
 *
 * Callers retain their own row budgets and JSON shapes. This class only owns
 * the common serialization, encrypted-row/chunk format, transaction and
 * manifest integrity mechanics used by Settings, SitePages and EmailHistory.
 */
final class StoredJson
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /**
     * The chunked-row storage format, shared by every Cloudzy Studio store
     * (Settings, SitePages, EmailHistory): the suffix of each chunk row's
     * settings key, the manifest marker value, the byte size every chunk
     * body is cut to and the encrypted per-row ceiling that decides when a
     * document is chunked at all. Format, not policy — callers keep their
     * own budgets (row limits, chunk counts, depths, TTLs) and must never
     * change these values: stored rows are byte-compatible across callers
     * and across releases only while the format stays put.
     */
    public const CHUNK_SUFFIX = '.chunk.';

    public const CHUNK_MANIFEST = 'cloudzy-chunked-json-v1';

    public const CHUNK_BYTES = 30 * 1024;

    public const MAX_ENCRYPTED_BYTES = 60000;

    /**
     * Encode the exact representation callers persist.
     *
     * @param array<string, mixed> $value
     */
    public static function encode(array $value, int $depth, string $errorMessage): string
    {
        try {
            return self::encodeRaw($value, $depth);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException($errorMessage, 0, $exception);
        }
    }

    /**
     * Measure the exact stored JSON encoding without persisting it.
     *
     * @param array<string, mixed> $value
     */
    public static function byteLength(array $value, int $depth = 512, int $onEncodingFailure = PHP_INT_MAX): int
    {
        try {
            return strlen(self::encodeRaw($value, $depth));
        } catch (\JsonException) {
            return $onEncodingFailure;
        }
    }

    /**
     * Read one row and, for a manifest, fetch its named chunk rows.
     *
     * @param array<string, string> $errors Messages keyed by manifest, incomplete, exceeds, integrity or json
     * @return array<string, mixed>
     */
    public static function readKey(
        string $addon,
        string $key,
        string $chunkSuffix,
        string $manifestValue,
        int $maxBytes,
        int $maxChunks,
        int $depth,
        bool $throwOnInvalid = false,
        array $errors = []
    ): array {
        $decoded = self::decode(AddonSetting::getSetting($addon, $key), $depth);
        if (($decoded['_cloudzy_storage'] ?? null) !== $manifestValue) {
            return $decoded;
        }

        $map = [$key => $decoded];
        $count = $decoded['chunks'] ?? null;
        if (is_int($count) && $count >= 1 && $count <= $maxChunks) {
            for ($index = 0; $index < $count; $index++) {
                $map[self::chunkKey($key, $chunkSuffix, $index)] = AddonSetting::getSetting(
                    $addon,
                    self::chunkKey($key, $chunkSuffix, $index)
                );
            }
        }

        return self::readFromMap(
            $key,
            $map,
            $chunkSuffix,
            $manifestValue,
            $maxBytes,
            $maxChunks,
            $depth,
            $throwOnInvalid,
            $errors
        );
    }

    /**
     * Decode a row from an already-fetched settings map, as used by the
     * batched SitePages reader and Settings' request-scoped settings map.
     *
     * @param array<string, mixed> $map
     * @param array<string, string> $errors Messages keyed by manifest, incomplete, exceeds, integrity or json
     * @return array<string, mixed>
     */
    public static function readFromMap(
        string $key,
        array $map,
        string $chunkSuffix,
        string $manifestValue,
        int $maxBytes,
        int $maxChunks,
        int $depth,
        bool $throwOnInvalid = false,
        array $errors = []
    ): array {
        $raw = $map[$key] ?? null;
        $decoded = is_array($raw) ? $raw : self::decode($raw, $depth);
        if (($decoded['_cloudzy_storage'] ?? null) !== $manifestValue) {
            return $decoded;
        }

        $count = $decoded['chunks'] ?? null;
        $bytes = $decoded['bytes'] ?? null;
        $hash = $decoded['sha256'] ?? null;
        if (! is_int($count) || $count < 1 || $count > $maxChunks || ! is_int($bytes)
            || $bytes < 1 || $bytes > $maxBytes || ! is_string($hash)) {
            return self::invalid('manifest', $throwOnInvalid, $errors);
        }

        $json = '';
        for ($index = 0; $index < $count; $index++) {
            $chunk = $map[self::chunkKey($key, $chunkSuffix, $index)] ?? null;
            if (! is_string($chunk)) {
                return self::invalid('incomplete', $throwOnInvalid, $errors);
            }
            $json .= $chunk;
            if (strlen($json) > $maxBytes) {
                return self::invalid('exceeds', $throwOnInvalid, $errors);
            }
        }
        if (strlen($json) !== $bytes || ! hash_equals($hash, hash('sha256', $json))) {
            return self::invalid('integrity', $throwOnInvalid, $errors);
        }

        $document = self::decode($json, $depth);
        if ($throwOnInvalid && $document === []) {
            return self::invalid('json', true, $errors);
        }

        return $document;
    }

    /**
     * Persist one JSON row or its chunk manifest and chunks in one transaction.
     * The caller has already applied its own document/row byte policy.
     */
    public static function write(
        string $addon,
        string $key,
        string $json,
        string $chunkSuffix,
        string $manifestValue,
        int $chunkSize,
        int $maxEncryptedBytes,
        bool $chunkable,
        string $encryptedValueError,
        string $chunkingError,
        string $chunkValueError
    ): void {
        $oversized = strlen(Crypt::encryptString($json)) > $maxEncryptedBytes;
        if ($oversized && ! $chunkable) {
            throw new \LengthException($encryptedValueError);
        }

        if (! $oversized) {
            DB::transaction(function () use ($addon, $key, $json, $chunkSuffix): void {
                AddonSetting::setSetting($addon, $key, $json);
                self::deleteChunksForKey($addon, $key, $chunkSuffix);
            });

            return;
        }

        $chunks = self::splitChunks($json, $chunkSize, $maxEncryptedBytes, $chunkingError, $chunkValueError);
        $manifest = json_encode([
            '_cloudzy_storage' => $manifestValue,
            'chunks' => count($chunks),
            'bytes' => strlen($json),
            'sha256' => hash('sha256', $json),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen(Crypt::encryptString($manifest)) > $maxEncryptedBytes) {
            throw new \LengthException($encryptedValueError);
        }

        DB::transaction(function () use ($addon, $key, $chunks, $manifest, $chunkSuffix): void {
            AddonSetting::setSetting($addon, $key, $manifest);
            foreach ($chunks as $index => $chunk) {
                AddonSetting::setSetting($addon, self::chunkKey($key, $chunkSuffix, $index), $chunk);
            }
            self::deleteChunksForKey($addon, $key, $chunkSuffix, count($chunks));
        });
    }

    /** Delete one logical JSON row and all of its chunk rows atomically. */
    public static function delete(string $addon, string $key, string $chunkSuffix): void
    {
        DB::transaction(function () use ($addon, $key, $chunkSuffix): void {
            AddonSetting::setSetting($addon, $key, null);
            self::deleteChunksForKey($addon, $key, $chunkSuffix);
        });
    }

    /**
     * @param array<string, mixed> $value
     */
    private static function encodeRaw(array $value, int $depth): string
    {
        return json_encode($value, self::JSON_FLAGS, $depth);
    }

    /** @return array<string, mixed> */
    private static function decode(mixed $raw, int $depth): array
    {
        if (! is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true, $depth);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private static function invalid(string $reason, bool $throw, array $errors): array
    {
        if ($throw) {
            throw new \RuntimeException($errors[$reason] ?? 'Cloudzy Studio stored JSON is invalid.');
        }

        return [];
    }

    /** @return array<int, string> */
    private static function splitChunks(
        string $json,
        int $chunkSize,
        int $maxEncryptedBytes,
        string $chunkingError,
        string $chunkValueError
    ): array {
        $chunks = [];
        for ($offset = 0, $length = strlen($json); $offset < $length;) {
            $chunk = mb_strcut($json, $offset, $chunkSize, 'UTF-8');
            if ($chunk === '') {
                throw new \LengthException($chunkingError);
            }
            if (strlen(Crypt::encryptString($chunk)) > $maxEncryptedBytes) {
                throw new \LengthException($chunkValueError);
            }
            $chunks[] = $chunk;
            $offset += strlen($chunk);
        }

        return $chunks;
    }

    private static function deleteChunksForKey(string $addon, string $key, string $chunkSuffix, int $keep = 0): void
    {
        $prefix = $key.$chunkSuffix;
        $rows = AddonSetting::where('addon', $addon)
            ->whereRaw('substr(setting, 1, ?) = ?', [strlen($prefix), $prefix])
            ->get();
        $pattern = '/'.preg_quote($chunkSuffix, '/').'([0-9]+)$/';
        foreach ($rows as $row) {
            if (preg_match($pattern, (string) $row->setting, $match) && (int) $match[1] >= $keep) {
                $row->delete();
            }
        }
    }

    private static function chunkKey(string $key, string $chunkSuffix, int $index): string
    {
        return $key.$chunkSuffix.str_pad((string) $index, 4, '0', STR_PAD_LEFT);
    }
}
