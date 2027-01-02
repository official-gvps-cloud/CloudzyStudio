<?php

namespace Modules\Addons\CloudzyStudio\Support;

use Illuminate\Http\UploadedFile;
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
    /** Extensions the builder may reference (matches the raster upload validator). */
    public const EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    private const MAX_DIMENSION = 4096;

    private const GD_QUALITY = ['png' => 6, 'jpg' => 90, 'webp' => 90];

    /**
     * Validate an upload by its CONTENT, return the canonical extension and
     * re-encode it in place so trailing/polyglot bytes never reach the public
     * folder. Throws for non-raster bytes or when no safe image processor is
     * available (fail closed rather than store unverified content).
     *
     * JPEG EXIF orientation is applied through GD when ext-exif is loaded, or
     * through a capable Imagick when it is not. Without either, ordinary JPEGs
     * are still accepted, but an orientation tag is dropped without rotating
     * the pixels. A known orientation that cannot be applied fails the upload.
     */
    public static function prepareUpload(UploadedFile $file): string
    {
        return self::preparePath($file->getPathname());
    }

    /**
     * Detect and re-encode an existing raster file in place. Used by the
     * Studio brand-logo copy so the site logo gets its own sanitised file.
     */
    public static function preparePath(string $path): string
    {
        [$type, $extension] = self::inspect($path);
        self::reencode($path, $type, $extension);

        return $extension;
    }

    /**
     * Content-detected extension for a raster path without touching the file.
     * Throws for non-raster bytes or out-of-bounds dimensions.
     */
    public static function rasterExtension(string $path): string
    {
        return self::inspect($path)[1];
    }

    /**
     * @return array{0: int, 1: string}
     */
    private static function inspect(string $path): array
    {
        $info = is_file($path) ? @getimagesize($path) : false;
        $type = is_array($info) ? (int) ($info[2] ?? 0) : 0;
        $extension = match ($type) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_WEBP => 'webp',
            default => throw new \RuntimeException('Only PNG, JPEG and WebP images are supported.'),
        };
        $width = is_array($info) ? (int) ($info[0] ?? 0) : 0;
        $height = is_array($info) ? (int) ($info[1] ?? 0) : 0;
        if ($width < 1 || $height < 1 || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            throw new \RuntimeException('Image dimensions exceed the allowed 4096 pixel limit.');
        }

        return [$type, $extension];
    }

    private static function reencode(string $path, int $type, string $extension): void
    {
        $preferImagick = $type === IMAGETYPE_JPEG
            && ! function_exists('exif_read_data')
            && self::imagickCanOrient();

        if ($preferImagick) {
            if (self::reencodeWithImagick($path, $extension)) {
                return;
            }
            if (self::reencodeWithGd($path, $type, $extension)) {
                return;
            }
        } else {
            if (self::reencodeWithGd($path, $type, $extension)) {
                return;
            }
            if (self::reencodeWithImagick($path, $extension)) {
                return;
            }
        }

        throw new \RuntimeException('No safe image processor is available for this upload.');
    }

    private static function imagickCanOrient(): bool
    {
        return class_exists(\Imagick::class) && method_exists(\Imagick::class, 'autoOrientImage');
    }

    private static function reencodeWithGd(string $path, int $type, string $extension): bool
    {
        $read = [
            IMAGETYPE_PNG => 'imagecreatefrompng',
            IMAGETYPE_JPEG => 'imagecreatefromjpeg',
            IMAGETYPE_WEBP => 'imagecreatefromwebp',
        ][$type] ?? null;
        $write = ['png' => 'imagepng', 'jpg' => 'imagejpeg', 'webp' => 'imagewebp'][$extension] ?? null;
        if ($read === null || $write === null || ! function_exists($read) || ! function_exists($write)
            || ! function_exists('imagecreatetruecolor') || ! function_exists('imagesx')
            || ($extension === 'jpg' && (! function_exists('imageflip') || ! function_exists('imagerotate')))) {
            return false;
        }

        $image = @$read($path);
        if (! $image instanceof \GdImage) {
            return false;
        }
        $ok = false;
        $bytes = '';
        ob_start();
        try {
            if ($extension === 'jpg') {
                $image = self::orientJpeg($image, self::jpegOrientation($path));
                if ($image === null) {
                    return false;
                }
                $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
                if ($canvas === false) {
                    return false;
                }
                imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
                imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
                imagedestroy($image);
                $image = $canvas;
            } else {
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }
            $ok = $write($image, null, self::GD_QUALITY[$extension]);
        } finally {
            if ($image instanceof \GdImage) {
                imagedestroy($image);
            }
            $bytes = (string) ob_get_clean();
        }

        return $ok && $bytes !== '' && file_put_contents($path, $bytes) !== false;
    }

    /**
     * JPEG EXIF orientation as an integer 1-8 (0 when unknown). Uses the PHP
     * EXIF extension when available; otherwise a bounds-checked, warning-free
     * pure-PHP parse of the APP1/Exif TIFF header. $forceParser exists only
     * for tests to exercise the pure-PHP path on hosts that have ext-exif.
     */
    private static function jpegOrientation(string $path, ?bool $forceParser = null): int
    {
        if ($forceParser !== true && function_exists('exif_read_data')) {
            try {
                $exif = @exif_read_data($path, 'IFD0');
            } catch (\Throwable) {
                $exif = false;
            }
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

            return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
        }

        $bytes = @file_get_contents($path);
        if (! is_string($bytes) || $bytes === '') {
            return 1;
        }

        return self::jpegOrientationFromApp1($bytes);
    }

    /**
     * Pure-PHP EXIF orientation reader for JPEG bytes. Scans the marker
     * stream after the SOI marker (skipping APP0 and any other length-
     * prefixed or standalone marker), finds the first APP1 segment carrying
     * an "Exif\0\0" payload, and reads the orientation SHORT from IFD0.
     * Never emits warnings or notices: truncated or absurd input stops the
     * scan cleanly and returns 0 (unknown). A valid tag outside 1-8 also
     * returns 0 so it is never mis-applied.
     */
    public static function jpegOrientationFromApp1(string $bytes): int
    {
        $length = strlen($bytes);
        if ($length < 4 || $bytes[0] !== "\xFF" || $bytes[1] !== "\xD8") {
            return 0;
        }
        $offset = 2;
        while ($offset + 1 < $length) {
            if ($bytes[$offset] !== "\xFF") {
                break;
            }
            while ($offset < $length && $bytes[$offset] === "\xFF") {
                $offset++;
            }
            if ($offset >= $length) {
                break;
            }
            $marker = ord($bytes[$offset]);
            $offset++;
            // Standalone markers carry no length: TEM, RST0-7, SOI, EOI.
            if ($marker === 0x00 || $marker === 0x01
                || ($marker >= 0xD0 && $marker <= 0xD9)) {
                continue;
            }
            if ($offset + 2 > $length) {
                break;
            }
            $segmentSize = (ord($bytes[$offset]) << 8) | ord($bytes[$offset + 1]);
            $offset += 2;
            if ($segmentSize < 2 || $offset + ($segmentSize - 2) > $length) {
                break;
            }
            if ($marker === 0xE1 && $segmentSize >= 10
                && substr($bytes, $offset, 6) === "Exif\0\0") {
                return self::tiffOrientation(substr($bytes, $offset + 6, $segmentSize - 8));
            }
            $offset += $segmentSize - 2;
        }

        return 0;
    }

    /**
     * Parse the orientation SHORT (tag 0x0112) from IFD0 of a TIFF header,
     * honouring both byte orders. Returns 0 when the header is truncated,
     * has the wrong magic, or carries no valid orientation tag.
     */
    private static function tiffOrientation(string $tiff): int
    {
        $length = strlen($tiff);
        if ($length < 14) {
            return 0;
        }
        $little = $tiff[0] === 'I' && $tiff[1] === 'I';
        if (! $little && ! ($tiff[0] === 'M' && $tiff[1] === 'M')) {
            return 0;
        }
        if (($little ? ord($tiff[2]) | (ord($tiff[3]) << 8)
            : (ord($tiff[2]) << 8) | ord($tiff[3])) !== 42) {
            return 0;
        }
        $ifd = $little
            ? ord($tiff[4]) | (ord($tiff[5]) << 8) | (ord($tiff[6]) << 16) | (ord($tiff[7]) << 24)
            : (ord($tiff[4]) << 24) | (ord($tiff[5]) << 16) | (ord($tiff[6]) << 8) | ord($tiff[7]);
        if ($ifd < 8 || $ifd + 2 > $length) {
            return 0;
        }
        $count = $little
            ? ord($tiff[$ifd]) | (ord($tiff[$ifd + 1]) << 8)
            : (ord($tiff[$ifd]) << 8) | ord($tiff[$ifd + 1]);
        $position = $ifd + 2;
        for ($i = 0; $i < $count; $i++) {
            if ($position + 12 > $length) {
                return 0;
            }
            $tag = $little
                ? ord($tiff[$position]) | (ord($tiff[$position + 1]) << 8)
                : (ord($tiff[$position]) << 8) | ord($tiff[$position + 1]);
            $type = $little
                ? ord($tiff[$position + 2]) | (ord($tiff[$position + 3]) << 8)
                : (ord($tiff[$position + 2]) << 8) | ord($tiff[$position + 3]);
            if ($tag === 0x0112 && $type === 3) {
                $value = $little
                    ? ord($tiff[$position + 8]) | (ord($tiff[$position + 9]) << 8)
                    : (ord($tiff[$position + 8]) << 8) | ord($tiff[$position + 9]);

                return $value >= 1 && $value <= 8 ? $value : 0;
            }
            $position += 12;
        }

        return 0;
    }

    private static function orientJpeg(\GdImage $image, int $orientation): ?\GdImage
    {
        $flip = match ($orientation) {
            2, 5, 7 => IMG_FLIP_HORIZONTAL,
            4 => IMG_FLIP_VERTICAL,
            default => null,
        };
        if ($flip !== null && ! imageflip($image, $flip)) {
            return null;
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) {
            return null;
        }
        imagedestroy($image);

        return $rotated;
    }

    private static function reencodeWithImagick(string $path, string $extension): bool
    {
        if (! class_exists(\Imagick::class)) {
            return false;
        }

        try {
            $image = new \Imagick($path);
        } catch (\Throwable) {
            return false;
        }

        try {
            if ($extension === 'jpg') {
                self::orientImagickJpeg($image, $path);
            }
            $image->stripImage();
            $format = ['png' => 'png', 'jpg' => 'jpeg', 'webp' => 'webp'][$extension];
            if ($format === 'jpeg') {
                $image->setImageBackgroundColor('white');
                $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            }
            $image->setImageFormat($format);
            $image->writeImage($path);
            $image->clear();

            return true;
        } catch (\RuntimeException $exception) {
            throw $exception;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Apply the JPEG orientation through Imagick. When autoOrientImage() is
     * available it is preferred; otherwise the orientation parsed by the
     * pure-PHP parser (valid 2-8) is applied via explicit flip/flop/rotate
     * operations before stripImage(). A known orientation that still cannot
     * be applied fails the upload; unknown/absent orientation proceeds
     * unrotated (documented residual).
     */
    private static function orientImagickJpeg(\Imagick $image, string $path): void
    {
        $orientation = self::jpegOrientationFromApp1((string) @file_get_contents($path));
        $known = $orientation > 1;

        if (! method_exists($image, 'autoOrientImage')) {
            if (! $known) {
                return;
            }
            try {
                self::applyImagickOrientation($image, $orientation);
            } catch (\Throwable $exception) {
                throw new \RuntimeException('JPEG orientation could not be applied safely.', 0, $exception);
            }

            return;
        }

        try {
            $oriented = $image->autoOrientImage();
        } catch (\Throwable $exception) {
            if ($known) {
                throw new \RuntimeException('JPEG orientation could not be applied safely.', 0, $exception);
            }

            return;
        }

        if (! $oriented && $known) {
            throw new \RuntimeException('JPEG orientation could not be applied safely.');
        }
    }

    /**
     * Explicit Imagick transforms for a known orientation, mirroring the GD
     * composition used in orientJpeg(): flips/flops first, then rotation.
     * Imagick's rotateImage() treats positive degrees as clockwise.
     */
    private static function applyImagickOrientation(\Imagick $image, int $orientation): void
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            $image->flopImage();
        } elseif ($orientation === 4) {
            $image->flipImage();
        }
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => -90,
            6, 7 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $image->rotateImage(new \ImagickPixel('#ffffff'), $angle);
        }
    }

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
     * Check the active homepage, saved pages/sections, revisions, published
     * Studio pages (with their history and legal overrides), and optionally
     * Studio branding.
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
        if (self::containsKnownReference($documents, $safe)) {
            return true;
        }

        // Published site pages, their per-page history and the legal
        // overrides are all site_page.* rows only SitePages knows how to
        // decode (chunked manifests included) — a page-referenced image must
        // not vanish while the page still shows it.
        try {
            $siteDocuments = SitePages::publishedAll();
            foreach (SitePages::storageKeys() as $siteKey) {
                // An override can stop being public (for example, a Turkish
                // legal form after Country changes) without being deleted.
                // Keep its media protected and its backup recoverable.
                $stored = SitePages::storedPayload($siteKey);
                if ($stored !== null) {
                    $siteDocuments[] = $stored;
                }
                foreach (SitePages::historyDocuments($siteKey) as $historyDocument) {
                    $siteDocuments[] = $historyDocument;
                }
            }
            if (self::containsKnownReference($siteDocuments, $safe)) {
                return true;
            }
        } catch (\Throwable) {
            // Unreadable site-page storage fails closed: keep the file.
            return true;
        }

        // The builder's unsaved drafts live only in this admin's session; a
        // draft-only image must not disappear before it can be published.
        try {
            if (self::containsKnownReference(Draft::documents(), $safe)) {
                return true;
            }
        } catch (\Throwable) {
        }

        return $includeStudioBranding && self::containsKnownReference([Settings::branding()], $safe);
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
