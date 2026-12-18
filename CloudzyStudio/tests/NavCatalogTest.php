<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Catalog;
use Modules\Addons\CloudzyStudio\Support\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Pure nav-catalog classification and the mega-menu promo defaults. No
 * PNLCS boot: the catalog DB query and settings read fail soft to empty /
 * defaults, which is exactly the theme's standalone fallback path.
 */
class NavCatalogTest extends TestCase
{
    public function test_server_products_are_detected_by_name_keywords(): void
    {
        $this->assertTrue(Catalog::isServerProduct('Cloud VPS', ''));
        $this->assertTrue(Catalog::isServerProduct('Dedicated Server', ''));
        $this->assertTrue(Catalog::isServerProduct('VDS Plan', ''));
        $this->assertTrue(Catalog::isServerProduct('Root Bare Metal', ''));
        $this->assertFalse(Catalog::isServerProduct('Shared Hosting', ''));
        $this->assertFalse(Catalog::isServerProduct('WordPress Hosting', ''));
        $this->assertFalse(Catalog::isServerProduct('Business Hosting', ''));
    }

    public function test_live_commerce_catalogs_fail_soft_without_the_pnlcs_runtime(): void
    {
        $this->assertSame([], Catalog::dockerApps());
        $pricing = Catalog::domainPricing();
        $this->assertCount(0, $pricing);
    }

    public function test_a_non_generic_server_module_type_marks_a_product_as_server(): void
    {
        $this->assertTrue(Catalog::isServerProduct('Starter', 'linode'));
        $this->assertTrue(Catalog::isServerProduct('Basic', 'panelica'));
        // generic/custom/empty types defer to the name keywords
        $this->assertFalse(Catalog::isServerProduct('Starter', 'custom'));
        $this->assertFalse(Catalog::isServerProduct('Starter', ''));
    }

    public function test_icons_match_the_core_navigation_choices(): void
    {
        $this->assertSame('ri-wordpress-line', Catalog::iconFor('Managed WordPress', false));
        $this->assertSame('ri-group-line', Catalog::iconFor('Reseller Hosting', false));
        $this->assertSame('ri-building-line', Catalog::iconFor('Business Hosting', false));
        $this->assertSame('ri-cloud-line', Catalog::iconFor('Cloud VPS', true));
        $this->assertSame('ri-hard-drive-2-line', Catalog::iconFor('Dedicated Server', true));
        $this->assertSame('ri-server-line', Catalog::iconFor('Shared Hosting', false));
    }

    public function test_nav_products_fail_soft_without_a_database(): void
    {
        // Plain TestCase has no booted Laravel DB; the query throws and the
        // catalog returns an empty list rather than breaking the homepage.
        $this->assertSame([], Catalog::navProducts());
        $this->assertSame([], Catalog::hostingProducts());
        $this->assertSame([], Catalog::serverProducts());
        $this->assertSame([], Catalog::tlds());
    }

    public function test_nav_promo_returns_complete_safe_defaults_without_storage(): void
    {
        $promo = Settings::navPromo();

        $this->assertIsArray($promo);
        $this->assertArrayHasKey('enabled', $promo);
        $this->assertArrayHasKey('text', $promo);
        $this->assertArrayHasKey('button_label', $promo);
        $this->assertArrayHasKey('button_url', $promo);
        $this->assertTrue($promo['enabled']);
        $this->assertStringContainsString('50%', $promo['text']);
        $this->assertSame('Claim Now', $promo['button_label']);
        $this->assertStringStartsWith('/', $promo['button_url']);
    }
}
