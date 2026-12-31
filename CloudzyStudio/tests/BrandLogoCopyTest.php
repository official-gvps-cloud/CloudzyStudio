<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Media;
use PHPUnit\Framework\TestCase;

/**
 * The optional "use Studio logo as site logo" copy: sanitised source
 * detection and an independent re-encoded destination file.
 */
final class BrandLogoCopyTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    private function tempFile(string $prefix): string
    {
        $path = __DIR__.'/.'.$prefix.'-'.bin2hex(random_bytes(6)).'.tmp';
        file_put_contents($path, '');

        return $path;
    }

    public function test_raster_extension_detects_content_and_prepare_path_reencodes_in_place(): void
    {
        $path = $this->tempFile('cz-logo');
        try {
            file_put_contents($path, base64_decode(self::PNG).'trailing-data');
            $this->assertSame('png', Media::rasterExtension($path));

            $destination = $path.'.copy.png';
            copy($path, $destination);
            try {
                $this->assertSame('png', Media::preparePath($destination));
                if (function_exists('imagecreatefrompng') && function_exists('imagepng')) {
                    $this->assertStringNotContainsString('trailing-data', (string) file_get_contents($destination));
                }
            } finally {
                @unlink($destination);
            }
        } finally {
            @unlink($path);
        }
    }

    public function test_non_raster_sources_are_refused(): void
    {
        $path = $this->tempFile('cz-logo-bad');
        try {
            file_put_contents($path, 'not an image');
            $this->expectException(\RuntimeException::class);
            Media::rasterExtension($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_controller_copies_only_when_no_site_logo_is_set(): void
    {
        $controller = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/BrandingController.php');

        $this->assertStringContainsString("'use_studio_logo' => ['nullable', 'boolean']", $controller);
        $this->assertStringContainsString("&& \$currentSiteLogo === ''", $controller);
        // The raw copy is staged outside the public tree and only moved into
        // public/branding after the re-encode succeeded.
        $this->assertStringContainsString('@copy($source, $staged)', $controller);
        $this->assertStringContainsString('Media::preparePath($staged)', $controller);
        $this->assertStringContainsString('@rename($staged,', $controller);
        $this->assertStringContainsString("return '/branding/'.\$filename;", $controller);
        // The source must stay inside the Studio upload folder; remote URLs
        // are never fetched.
        $this->assertStringContainsString('Branding::safeStoredPath($logo)', $controller);
        $this->assertStringNotContainsString('copy($studioLogo', $controller);
    }
}
