<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Illuminate\Http\UploadedFile;
use Modules\Addons\CloudzyStudio\Support\Media;
use PHPUnit\Framework\TestCase;

final class MediaTest extends TestCase
{
    private const JPEG_COLORS = [
        'A' => [255, 0, 0],
        'B' => [0, 255, 0],
        'C' => [0, 0, 255],
        'D' => [255, 255, 0],
        'E' => [0, 255, 255],
        'F' => [255, 0, 255],
        'G' => [255, 255, 255],
        'H' => [0, 0, 0],
    ];

    public function test_upload_uses_raster_content_and_strips_trailing_bytes_with_gd(): void
    {
        self::assertSame(['png', 'jpg', 'jpeg', 'webp'], Media::EXTENSIONS);
        $file = UploadedFile::fake()->createWithContent('wrong.jpg', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        ).'trailing-data');
        self::assertSame('png', Media::prepareUpload($file));
        if (function_exists('imagecreatefrompng') && function_exists('imagepng')) {
            self::assertStringNotContainsString('trailing-data', file_get_contents($file->getPathname()));
        }
    }

    public function test_known_media_keys_are_detected_in_nested_documents(): void
    {
        $documents = [
            ['page' => ['sections' => [[
                'bg_image' => '/branding/cloudzy/hero.webp',
                'columns' => [['widgets' => [[
                    'type' => 'image',
                    'props' => ['src' => 'branding\\cloudzy\\logo.png'],
                ]]]],
            ]]]],
        ];

        $this->assertTrue(Media::containsKnownReference($documents, 'branding/cloudzy/logo.png'));
        $this->assertTrue(Media::containsKnownReference($documents, 'branding/cloudzy/hero.webp'));
        $this->assertFalse(Media::containsKnownReference($documents, 'branding/cloudzy/unused.png'));
    }

    public function test_reference_scan_ignores_unrelated_text_and_unsafe_paths(): void
    {
        $documents = [
            ['text' => 'branding/cloudzy/shared.png'],
            ['src' => 'branding/cloudzy/../outside.png'],
        ];

        $this->assertFalse(Media::containsKnownReference($documents, 'branding/cloudzy/shared.png'));
        $this->assertFalse(Media::containsKnownReference($documents, 'branding/cloudzy/outside.png'));
        $this->assertFalse(Media::containsKnownReference($documents, '../outside.png'));
    }

    public function test_gd_webp_reencode_keeps_a_real_quality_level(): void
    {
        if (! function_exists('imagecreatefromwebp') || ! function_exists('imagewebp')) {
            self::markTestSkipped('GD WebP support is unavailable.');
        }

        $source = imagecreatetruecolor(96, 96);
        for ($y = 0; $y < 96; $y++) {
            for ($x = 0; $x < 96; $x++) {
                imagesetpixel($source, $x, $y, imagecolorallocate(
                    $source,
                    ($x * 7) % 256,
                    ($y * 11) % 256,
                    (($x + $y) * 5) % 256
                ));
            }
        }
        ob_start();
        imagewebp($source, null, 100);
        $sourceBytes = (string) ob_get_clean();
        imagedestroy($source);

        $file = UploadedFile::fake()->createWithContent('quality.webp', $sourceBytes);
        self::assertSame('webp', Media::prepareUpload($file));

        $reference = imagecreatefromstring($sourceBytes);
        $result = imagecreatefromwebp($file->getPathname());
        self::assertNotFalse($reference);
        self::assertNotFalse($result);

        $difference = 0;
        $samples = 0;
        for ($y = 4; $y < 96; $y += 8) {
            for ($x = 4; $x < 96; $x += 8) {
                $expected = imagecolorat($reference, $x, $y);
                $actual = imagecolorat($result, $x, $y);
                foreach ([16, 8, 0] as $shift) {
                    $difference += abs((($expected >> $shift) & 0xFF) - (($actual >> $shift) & 0xFF));
                    $samples++;
                }
            }
        }
        imagedestroy($reference);
        imagedestroy($result);

        self::assertLessThan(7.0, $difference / $samples, 'WebP must not be re-encoded at GD\'s near-worst quality.');
        self::assertGreaterThan(1000, filesize($file->getPathname()), 'WebP output is too small for a quality-90 re-encode.');
    }

    public function test_jpeg_exif_orientation_is_applied_before_metadata_removal(): void
    {
        if (! function_exists('imagecreatefromjpeg') || ! function_exists('imagejpeg')
            || ! function_exists('imagerotate') || ! function_exists('imageflip')
            || ! function_exists('imagecreatetruecolor') || ! function_exists('exif_read_data')) {
            self::markTestSkipped('GD JPEG orientation or EXIF support is unavailable.');
        }

        $source = [['A', 'B', 'C', 'D'], ['E', 'F', 'G', 'H']];
        $expected = [
            1 => $source,
            2 => [array_reverse($source[0]), array_reverse($source[1])],
            3 => [array_reverse($source[1]), array_reverse($source[0])],
            4 => [$source[1], $source[0]],
            5 => [['A', 'E'], ['B', 'F'], ['C', 'G'], ['D', 'H']],
            6 => [['E', 'A'], ['F', 'B'], ['G', 'C'], ['H', 'D']],
            7 => [['H', 'D'], ['G', 'C'], ['F', 'B'], ['E', 'A']],
            8 => [['D', 'H'], ['C', 'G'], ['B', 'F'], ['A', 'E']],
        ];

        foreach ($expected as $orientation => $matrix) {
            $file = UploadedFile::fake()->createWithContent(
                'photo-'.$orientation.'.jpg',
                self::jpegWithOrientation($orientation)
            );
            self::assertSame('jpg', Media::prepareUpload($file), 'canonical extension for orientation '.$orientation);

            $path = $file->getPathname();
            $info = getimagesize($path);
            self::assertIsArray($info);
            self::assertSame(count($matrix[0]) * 20, $info[0], 'width for orientation '.$orientation);
            self::assertSame(count($matrix) * 20, $info[1], 'height for orientation '.$orientation);

            $exif = @exif_read_data($path);
            self::assertTrue(! is_array($exif) || ! isset($exif['Orientation']), 'EXIF orientation must be removed for orientation '.$orientation);

            $image = imagecreatefromjpeg($path);
            self::assertNotFalse($image);
            foreach ($matrix as $row => $letters) {
                foreach ($letters as $column => $letter) {
                    [$red, $green, $blue] = self::JPEG_COLORS[$letter];
                    $color = imagecolorat($image, $column * 20 + 10, $row * 20 + 10);
                    $context = 'orientation '.$orientation.' cell '.$row.','.$column;
                    self::assertLessThanOrEqual(24, abs((($color >> 16) & 0xFF) - $red), 'red '.$context);
                    self::assertLessThanOrEqual(24, abs((($color >> 8) & 0xFF) - $green), 'green '.$context);
                    self::assertLessThanOrEqual(24, abs(($color & 0xFF) - $blue), 'blue '.$context);
                }
            }
            imagedestroy($image);
        }
    }

    public function test_ordinary_jpeg_without_exif_is_still_reencoded(): void
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagejpeg')
            || ! function_exists('imagecreatefromjpeg')) {
            self::markTestSkipped('GD JPEG support is unavailable.');
        }

        $image = imagecreatetruecolor(8, 8);
        imagefilledrectangle($image, 0, 0, 7, 7, imagecolorallocate($image, 10, 20, 30));
        ob_start();
        imagejpeg($image, null, 100);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);

        $file = UploadedFile::fake()->createWithContent('plain.jpg', $jpeg.'trailing-data');
        self::assertSame('jpg', Media::prepareUpload($file));
        self::assertStringNotContainsString('trailing-data', file_get_contents($file->getPathname()));
        $info = getimagesize($file->getPathname());
        self::assertIsArray($info);
        self::assertSame([8, 8], [$info[0], $info[1]]);
    }

    public function test_oversized_raster_uploads_are_rejected_before_decoding(): void
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagepng')) {
            self::markTestSkipped('GD is unavailable.');
        }

        $image = imagecreatetruecolor(4097, 1);
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('dimensions');
        Media::prepareUpload(UploadedFile::fake()->createWithContent('wide.png', $bytes));
    }

    public function test_jpeg_orientation_parser_reads_app1_orientations_in_both_byte_orders(): void
    {
        foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $orientation) {
            foreach ([true, false] as $littleEndian) {
                $jpeg = self::jpegWithApp1Segments(
                    self::app0Segment(),
                    self::app1Segment("Exif\0\0".self::tiffBytes($orientation, $littleEndian))
                );
                self::assertSame(
                    $orientation,
                    Media::jpegOrientationFromApp1($jpeg),
                    'orientation '.$orientation.' little-endian='.($littleEndian ? 'yes' : 'no')
                );
            }
        }
    }

    public function test_jpeg_orientation_parser_skips_other_segments_before_app1(): void
    {
        $dqt = "\xFF\xDB".pack('n', 6)."\0\0\0\0";
        $comment = "\xFF\xFE".pack('n', 7).'hello';
        $jpeg = self::jpegWithApp1Segments(
            self::app0Segment(),
            $dqt,
            $comment,
            self::app1Segment("Exif\0\0".self::tiffBytes(6, true)),
            self::app1Segment("Exif\0\0".self::tiffBytes(3, true))
        );

        self::assertSame(6, Media::jpegOrientationFromApp1($jpeg));
    }

    public function test_jpeg_orientation_parser_tolerates_truncated_and_absurd_inputs(): void
    {
        $inputs = [
            'not-jpeg',
            "\xFF\xD8",
            "\x00\x01\x02\x03",
            "\xFF\xD8\x00\x01\x02",                     // non-marker byte after SOI
            "\xFF\xD8"."\xFF\xE1".pack('n', 1000)."Exif\0\0", // declared length beyond EOF
            "\xFF\xD8"."\xFF\xE1".pack('n', 1)."Exif\0\0",    // segment size 1 (< 2)
            "\xFF\xD8"."\xFF\xE1".pack('n', 0xFFFF)."Exif\0\0",
            "\xFF\xD8".self::app1Segment("Exif\0\0\x49\x49"), // TIFF header truncated
            "\xFF\xD8\xFF\xD0",                              // standalone RST marker then nothing
            "\xFF\xD8\xFF\xFF\xD9",                          // fill bytes before EOI
        ];
        foreach ($inputs as $bytes) {
            self::assertSame(0, Media::jpegOrientationFromApp1($bytes), bin2hex(substr($bytes, 0, 8)));
        }
    }

    public function test_jpeg_orientation_parser_requires_exif_header_and_tiff_magic(): void
    {
        $inputs = [
            self::app1Segment("NotExif\0\0".self::tiffBytes(5, true)),
            self::app1Segment("Exif\0\0\x58\x58\0\x2A".pack('V', 8).pack('v', 0)),
            self::app1Segment("Exif\0\0\x49\x49\0\x2B".pack('V', 8).pack('v', 0)),
            self::app1Segment("Exif\0\0\x49\x49\0\x2A".pack('V', 200)),
        ];
        foreach ($inputs as $payload) {
            self::assertSame(0, Media::jpegOrientationFromApp1("\xFF\xD8".self::app1Segment($payload)."\xFF\xD9"));
        }
    }

    public function test_jpeg_orientation_parser_rejects_invalid_orientation_values(): void
    {
        foreach ([[0, true], [9, true], [65535, true], [0, false], [9, false]] as [$value, $littleEndian]) {
            $jpeg = "\xFF\xD8".self::app1Segment("Exif\0\0".self::tiffBytes($value, $littleEndian))."\xFF\xD9";
            self::assertSame(0, Media::jpegOrientationFromApp1($jpeg), 'invalid orientation '.$value);
        }
    }

    public function test_jpeg_orientation_fallback_uses_pure_php_parser(): void
    {
        if (! function_exists('imagecreatefromjpeg') || ! function_exists('imagejpeg')) {
            self::markTestSkipped('GD JPEG support is unavailable.');
        }
        $method = new \ReflectionMethod(Media::class, 'jpegOrientation');
        $method->setAccessible(true);
        foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $orientation) {
            $file = UploadedFile::fake()->createWithContent('photo-'.$orientation.'.jpg', self::jpegWithOrientation($orientation));
            self::assertSame($orientation, $method->invoke(null, $file->getPathname(), true), 'parser seam orientation '.$orientation);
        }
    }

    private static function jpegWithApp1Segments(string ...$segments): string
    {
        $bytes = "\xFF\xD8";
        foreach ($segments as $segment) {
            $bytes .= $segment;
        }

        return $bytes."\xFF\xD9";
    }

    private static function app1Segment(string $payload): string
    {
        return "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
    }

    private static function app0Segment(): string
    {
        $payload = "JFIF\0\x01\x02\x00\x00\x01\x00\x01\x00\x00";

        return "\xFF\xE0".pack('n', strlen($payload) + 2).$payload;
    }

    private static function tiffBytes(int $orientation, bool $littleEndian = true): string
    {
        $header = ($littleEndian ? 'II' : 'MM').($littleEndian ? "\x2A\0" : "\0\x2A").pack($littleEndian ? 'V' : 'N', 8);
        $entry = pack($littleEndian ? 'v' : 'n', 0x0112)
            .pack($littleEndian ? 'v' : 'n', 3)
            .pack($littleEndian ? 'V' : 'N', 1)
            .pack($littleEndian ? 'v' : 'n', $orientation)."\0\0";

        return $header.pack($littleEndian ? 'v' : 'n', 1).$entry.pack($littleEndian ? 'V' : 'N', 0);
    }

    private static function jpegWithOrientation(int $orientation): string
    {
        $image = imagecreatetruecolor(80, 40);
        foreach ([['A', 'B', 'C', 'D'], ['E', 'F', 'G', 'H']] as $row => $letters) {
            foreach ($letters as $column => $letter) {
                [$red, $green, $blue] = self::JPEG_COLORS[$letter];
                imagefilledrectangle(
                    $image,
                    $column * 20,
                    $row * 20,
                    $column * 20 + 19,
                    $row * 20 + 19,
                    imagecolorallocate($image, $red, $green, $blue)
                );
            }
        }
        ob_start();
        imagejpeg($image, null, 100);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);

        $tiff = "II*\0".pack('V', 8)
            .pack('v', 1)
            .pack('v', 0x0112).pack('v', 3).pack('V', 1)
            .pack('v', $orientation)."\0\0"
            .pack('V', 0);
        $payload = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
    }
}
