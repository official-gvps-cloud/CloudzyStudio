<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Illuminate\Http\UploadedFile;
use Modules\Addons\CloudzyStudio\Http\Controllers\LibraryController;
use Modules\Addons\CloudzyStudio\Support\Media;
use PHPUnit\Framework\TestCase;

final class SecurityHardeningTest extends TestCase
{
    public function test_public_asset_route_is_registered_outside_the_web_session_group(): void
    {
        $routes = (string) file_get_contents(dirname(__DIR__).'/routes.php');

        $this->assertMatchesRegularExpression(
            "/Route::get\('cloudzy-studio\/assets\/\{asset\}',\s*AssetController::class\)/",
            $routes
        );
        $this->assertDoesNotMatchRegularExpression(
            "/Route::middleware\(\s*'web'\s*\)\s*->\s*get\(\s*'cloudzy-studio\/assets/",
            $routes,
            'The public asset route must stay stateless so StartSession/PreventRequestForgery cannot add cookies to a publicly cacheable response.'
        );
    }

    public function test_website_admin_remixicon_stylesheet_is_pinned_with_sri(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__).'/resources/views/admin/website.blade.php');

        $this->assertMatchesRegularExpression(
            '/<link\s+rel="stylesheet"\s+href="https:\/\/cdn\.jsdelivr\.net\/npm\/remixicon@4\.1\.0\/fonts\/remixicon\.css"\s+integrity="sha384-[A-Za-z0-9+\/=]+"\s+crossorigin="anonymous">/',
            $view
        );

        // The hash below was verified on 2026-12-25 against the exact bytes of
        // https://cdn.jsdelivr.net/npm/remixicon@4.1.0/fonts/remixicon.css
        // (openssl dgst -sha384 -binary | openssl base64). Pinning it here stops
        // a hand-edited or stale hash from silently blocking the stylesheet in
        // every staff browser. If the pinned asset ever changes, re-verify the
        // hash before updating this constant and the view together.
        $this->assertSame(
            'sha384-3IfPN7bUY9t2yZyfTCGYPxkgBPMK8qRk4VZqiW2ViOlKVGxkPJf22+zllRYbDrVj',
            preg_match('/integrity="(sha384-[A-Za-z0-9+\/=]+)"/', $view, $m) === 1 ? $m[1] : ''
        );
    }

    public function test_download_filenames_are_sanitised_for_content_disposition(): void
    {
        $this->assertSame(
            'cloudzy-style-my-brand-style.json',
            LibraryController::downloadFilename('cloudzy-style-', 'My Brand Style')
        );

        foreach ([
            "Evil\r\nX-Injected: 1",
            'quote"; filename="x',
            '../../etc/passwd',
            "a;b\\c",
        ] as $name) {
            $filename = LibraryController::downloadFilename('cloudzy-style-', $name);
            $this->assertMatchesRegularExpression('/^cloudzy-style-[a-z0-9._-]+\.json$/', $filename);
            $this->assertStringNotContainsString("\r", $filename);
            $this->assertStringNotContainsString("\n", $filename);
            $this->assertStringNotContainsString('"', $filename);
            $this->assertStringNotContainsString(';', $filename);
            $this->assertStringNotContainsString('/', $filename);
        }

        $this->assertSame('cloudzy-style-export.json', LibraryController::downloadFilename('cloudzy-style-', ' . '));

        $controller = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/LibraryController.php');
        $this->assertStringContainsString("self::downloadFilename('cloudzy-style-', \$data['name'])", $controller);
    }

    public function test_brand_logo_uploads_go_through_the_media_reencoder(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $file = UploadedFile::fake()->createWithContent('logo.png', $png.'trailing-data');
        $this->assertSame('png', Media::prepareUpload($file));
        $this->assertStringNotContainsString('trailing-data', (string) file_get_contents($file->getPathname()));

        $controller = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/BrandingController.php');
        $this->assertGreaterThanOrEqual(
            3,
            substr_count($controller, 'Media::prepareUpload($file)'),
            'The Studio brand logo, core site logo and PNG favicon branches must re-encode through Media::prepareUpload().'
        );
        $this->assertStringNotContainsString('getClientOriginalExtension', $controller);
        $this->assertDoesNotMatchRegularExpression('/->hasFile\(\'logo\'\)[^}]*guessExtension/s', $controller);
    }
}
