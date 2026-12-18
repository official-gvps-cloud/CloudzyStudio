<?php

namespace Modules\Addons\CloudzyStudio\Support;

use Illuminate\Support\Facades\File;

/**
 * Media library for the Website builder.
 *
 * Images uploaded from the builder (and the brand logo) already live in
 * public/branding/cloudzy, so the library is just a safe, read-only listing
 * of that folder - no addon-owned table, no arbitrary path access. The
 * public URL is the same /branding/cloudzy/... static path Branding uses.
 */
final class Media
{
    /** Extensions the builder may reference (matches the upload validator). */
    public const EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif'];

    /**
     * Known in-product references only; third-party/external references cannot be discovered.
     *
     * @param  array<mixed>  $documents
     */
    public static function containsKnownReference(array $documents, string $path): bool
    {
        $target = self::normalizeReferencePath($path);
        if ($target === '') {
            return false;
        }

        return self::findReference($documents, $target);
    }

    /**
     * Check the active homepage, saved pages/sections, revisions, and optionally Studio branding.
     */
    public static function isReferenced(string $path, bool $includeStudioBranding = true): bool
    {
        $safe = Branding::safeStoredPath($path);
        if ($safe === '') {
            return true;
        }

        $documents = [
            Settings::page(),
            Settings::pageLibrary(),
            Settings::sectionLibrary(),
            Settings::pageRevisions(),
        ];
        if ($includeStudioBranding) {
            $documents[] = Settings::branding();
        }

        return self::containsKnownReference($documents, $safe);
    }

    /**
     * @return array<int, array{src: string, url: string, name: string, size: int, modified: int}>
     */
    public static function all(): array
    {
        $dir = public_path(Branding::UPLOAD_DIR);
        if (! File::isDirectory($dir)) {
            return [];
        }

        $out = [];
        foreach (File::files($dir) as $file) {
            $extension = strtolower($file->getExtension());
            if (! in_array($extension, self::EXTENSIONS, true)) {
                continue;
            }
            $src = Branding::UPLOAD_DIR.'/'.$file->getFilename();
            $safe = Branding::safeStoredPath($src);
            if ($safe === '') {
                continue;
            }
            $out[] = [
                'src' => $safe,
                'url' => Branding::assetUrl($safe),
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'modified' => $file->getMTime(),
            ];
        }

        usort($out, static fn (array $a, array $b): int => $b['modified'] <=> $a['modified']);

        return $out;
    }

    private static function findReference(mixed $value, string $target, ?string $key = null): bool
    {
        if (is_string($value) && in_array($key, ['src', 'image', 'logo', 'bg_image', 'background_image'], true)) {
            return self::normalizeReferencePath($value) === $target;
        }
        if (! is_array($value)) {
            return false;
        }
        foreach ($value as $childKey => $child) {
            if (self::findReference($child, $target, is_string($childKey) ? $childKey : null)) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeReferencePath(string $value): string
    {
        $value = trim($value);
        if (preg_match('#^https?://#i', $value) === 1) {
            $value = (string) parse_url($value, PHP_URL_PATH);
        }

        return Branding::safeStoredPath(ltrim(str_replace('\\', '/', $value), '/'));
    }
}
