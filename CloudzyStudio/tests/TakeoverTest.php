<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Takeover;
use PHPUnit\Framework\TestCase;

/**
 * The Appearance takeover route map — no PNLCS boot required. Every core
 * route the middleware must intercept is pinned here, and the hash map is
 * checked so a tab's old URL still lands on the right Studio screen.
 */
class TakeoverTest extends TestCase
{
    public function test_every_core_appearance_route_has_a_studio_target(): void
    {
        // PNLCS 1.37 routes/admin.php:358-382, excluding the page itself.
        $coreRoutes = [
            'admin.settings.appearance.update',
            'admin.settings.appearance.darkmode',
            'admin.settings.appearance.whitelabel',
            'admin.settings.appearance.logo',
            'admin.settings.appearance.logo.remove',
            'admin.settings.appearance.favicon',
            'admin.settings.appearance.favicon.remove',
            'admin.settings.appearance.sections',
            'admin.settings.appearance.sections.reorder',
            'admin.settings.appearance.sections.update',
            'admin.settings.appearance.sections.content',
            'admin.settings.appearance.sections.content.save',
            'admin.settings.appearance.theme.activate',
            'admin.settings.appearance.theme.install',
            'admin.settings.appearance.theme.delete',
            'admin.settings.appearance.theme.download',
        ];

        foreach ($coreRoutes as $route) {
            $this->assertNotNull(Takeover::target($route), "{$route} has no Studio target.");
            $this->assertTrue(Takeover::ownsRoute($route), "{$route} is not intercepted.");
        }
    }

    public function test_the_appearance_page_itself_is_owned(): void
    {
        $this->assertSame('cloudzy.admin.overview', Takeover::target('admin.settings.appearance'));
        $this->assertTrue(Takeover::ownsRoute('admin.settings.appearance'));
    }

    public function test_routes_outside_appearance_are_not_touched(): void
    {
        $this->assertNull(Takeover::target('admin.settings.general'));
        $this->assertNull(Takeover::target('admin.settings.general.update'));
        $this->assertNull(Takeover::target('admin.dashboard'));
        $this->assertFalse(Takeover::ownsRoute('admin.settings.general'));
        $this->assertFalse(Takeover::ownsRoute(null));
    }

    public function test_every_studio_target_is_a_real_studio_route_name(): void
    {
        $allowed = [
            'cloudzy.admin.overview',
            'cloudzy.admin.website',
            'cloudzy.admin.brand',
            'cloudzy.admin.theme',
        ];

        $coreRoutes = [
            'admin.settings.appearance',
            'admin.settings.appearance.update',
            'admin.settings.appearance.darkmode',
            'admin.settings.appearance.whitelabel',
            'admin.settings.appearance.logo',
            'admin.settings.appearance.logo.remove',
            'admin.settings.appearance.favicon',
            'admin.settings.appearance.favicon.remove',
            'admin.settings.appearance.sections',
            'admin.settings.appearance.sections.reorder',
            'admin.settings.appearance.sections.update',
            'admin.settings.appearance.sections.content',
            'admin.settings.appearance.sections.content.save',
            'admin.settings.appearance.theme.activate',
            'admin.settings.appearance.theme.install',
            'admin.settings.appearance.theme.delete',
            'admin.settings.appearance.theme.download',
        ];

        foreach ($coreRoutes as $route) {
            $this->assertContains(Takeover::target($route), $allowed, "{$route} points at an unknown Studio route.");
        }
    }

    public function test_hash_map_sends_old_tabs_to_their_studio_screen(): void
    {
        $this->assertSame('cloudzy.admin.overview', Takeover::targetForHash('colors'));
        $this->assertSame('cloudzy.admin.overview', Takeover::targetForHash('#darkmode'));
        $this->assertSame('cloudzy.admin.website', Takeover::targetForHash('builder'));
        $this->assertSame('cloudzy.admin.theme', Takeover::targetForHash('themes'));
        $this->assertSame('cloudzy.admin.brand', Takeover::targetForHash('whitelabel'));
    }

    public function test_unknown_or_empty_hash_opens_the_style_builder(): void
    {
        $this->assertSame('cloudzy.admin.overview', Takeover::targetForHash(null));
        $this->assertSame('cloudzy.admin.overview', Takeover::targetForHash(''));
        $this->assertSame('cloudzy.admin.overview', Takeover::targetForHash('nonsense'));
    }
}
