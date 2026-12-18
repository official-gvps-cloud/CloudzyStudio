<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Pages;
use PHPUnit\Framework\TestCase;

final class PagesTest extends TestCase
{
    public function test_every_entry_has_the_full_shape(): void
    {
        foreach (Pages::all() as $entry) {
            $this->assertArrayHasKey('key', $entry);
            $this->assertArrayHasKey('label', $entry);
            $this->assertArrayHasKey('area', $entry);
            $this->assertArrayHasKey('pattern', $entry);
            $this->assertContains($entry['area'], ['public', 'auth', 'client']);
        }
    }

    public function test_keys_are_unique(): void
    {
        $keys = array_map(fn ($entry) => $entry['key'], Pages::all());
        $this->assertSame($keys, array_unique($keys));
    }

    public function test_route_families_resolve(): void
    {
        $this->assertSame('home', Pages::forRoute('home')['key']);
        $this->assertSame('services', Pages::forRoute('client.services.show')['key']);
        $this->assertSame('store', Pages::forRoute('client.store')['key']);
        $this->assertSame('billing', Pages::forRoute('client.invoices.show')['key']);
        $this->assertSame('support', Pages::forRoute('client.tickets.create')['key']);
        $this->assertSame('dashboard', Pages::forRoute('client.home')['key']);
        $this->assertNull(Pages::forRoute('admin.dashboard'));
        $this->assertNull(Pages::forRoute(null));
    }

    public function test_specific_families_match_before_broad_ones(): void
    {
        // domain pricing is its own family even though domain search is close
        $this->assertSame('domain-pricing', Pages::forRoute('client.domain.pricing')['key']);
        $this->assertSame('domain-search', Pages::forRoute('client.domain.search')['key']);
    }

    public function test_find_looks_up_by_key(): void
    {
        $this->assertSame('Account', Pages::find('account')['label']);
        $this->assertNull(Pages::find('nope'));
    }
}
