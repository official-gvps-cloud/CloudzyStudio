<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Branding;
use PHPUnit\Framework\TestCase;

final class BrandingTest extends TestCase
{
    public function test_sanitize_keeps_only_the_four_fields(): void
    {
        $branding = Branding::sanitize([
            'name' => '  North   Star  Hosting  ',
            'mark' => 'NST',
            'tagline' => '  Built for speed  ',
            'logo' => 'branding/cloudzy/logo.png',
            'context_note' => str_repeat('x', 250),
        ]);

        $this->assertSame(['name', 'mark', 'tagline', 'logo'], array_keys($branding));
        $this->assertSame('North Star Hosting', $branding['name']);
        $this->assertSame('NS', $branding['mark']);
        $this->assertSame('Built for speed', $branding['tagline']);
        $this->assertSame('branding/cloudzy/logo.png', $branding['logo']);
    }

    public function test_empty_input_yields_empty_fields(): void
    {
        $this->assertSame(['name' => '', 'mark' => '', 'tagline' => '', 'logo' => ''], Branding::sanitize([]));
    }

    public function test_logo_accepts_only_https_or_upload_paths(): void
    {
        $this->assertSame('https://cdn.example.com/logo.png', Branding::sanitize(['logo' => 'https://cdn.example.com/logo.png'])['logo']);
        $this->assertSame('', Branding::sanitize(['logo' => '../../.env'])['logo']);
        $this->assertSame('', Branding::sanitize(['logo' => 'branding/other/logo.png'])['logo']);
        $this->assertSame('branding/cloudzy/logo.png', Branding::sanitize(['logo' => '/branding/cloudzy/logo.png'])['logo']);
        $this->assertSame('', Branding::sanitize(['logo' => 'javascript:alert(1)'])['logo']);
    }

    public function test_sanitize_drops_http_remote_logos_because_asset_url_only_serves_https(): void
    {
        $this->assertSame('', Branding::sanitize(['logo' => 'http://cdn.example.com/logo.png'])['logo']);
        $this->assertSame('', Branding::sanitize(['logo' => 'HTTP://cdn.example.com/logo.png'])['logo']);
        $this->assertSame('https://cdn.example.com/logo.png', Branding::sanitize(['logo' => 'https://cdn.example.com/logo.png'])['logo']);
        // Local upload paths are unaffected.
        $this->assertSame('branding/cloudzy/logo.png', Branding::sanitize(['logo' => 'branding/cloudzy/logo.png'])['logo']);
    }

    public function test_asset_url_only_passes_https_through(): void
    {
        $this->assertSame('https://cdn.example.com/logo.png', Branding::assetUrl('https://cdn.example.com/logo.png'));
        // http:// would be mixed content on HTTPS pages and a remote-tracking
        // surface: it renders as nothing instead of leaking a request.
        $this->assertSame('', Branding::assetUrl('http://cdn.example.com/logo.png'));
        $this->assertSame('', Branding::assetUrl('javascript:alert(1)'));
        $this->assertSame('', Branding::assetUrl('../../.env'));
        // The stored-path branch resolves through the asset helper and needs
        // the Laravel container, so it is covered by the render-time tests.
    }

    public function test_safe_stored_path_rejects_traversal_and_foreign_folders(): void
    {
        $this->assertSame('branding/cloudzy/a.png', Branding::safeStoredPath('/branding/cloudzy/a.png'));
        $this->assertSame('branding/cloudzy/a.png', Branding::safeStoredPath('branding\\cloudzy\\a.png'));
        $this->assertSame('', Branding::safeStoredPath('branding/cloudzy/../../.env'));
        $this->assertSame('', Branding::safeStoredPath('themes/cloudzy/theme.json'));
    }
}
