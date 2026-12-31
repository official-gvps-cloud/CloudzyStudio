<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Settings;
use PHPUnit\Framework\TestCase;

/**
 * The layout whitelist: everything the Style Builder's Layout section
 * offers must survive a save round-trip, rail is always DERIVED from the
 * sidebar mode (never stored), and the guest overrides merge only for the
 * logged-out audience. Pure PHP — no PNLCS boot required.
 */
final class LayoutTest extends TestCase
{
    public function test_empty_layout_resolves_to_the_documented_defaults(): void
    {
        $this->assertSame([
            'navigation' => 'sidebar',
            'side' => 'left',
            'mode' => 'full',
            'rail' => false,
            'density' => 'comfortable',
            'condensed' => false,
            'sticky' => true,
            'footer' => 'standard',
            'boxed' => false,
            'guest_navigation' => null,
            'guest_mode' => null,
            'guest_footer' => null,
            'audience' => 'client',
        ], Settings::resolveLayout([]));
    }

    public function test_unknown_values_fall_back_to_the_whitelist(): void
    {
        $layout = Settings::resolveLayout([
            'navigation' => 'mega',
            'side' => 'center',
            'mode' => 'gallery',
            'density' => 'cozy',
            'footer' => 'none',
            'condensed' => 0,
            'boxed' => 1,
        ]);

        $this->assertSame('sidebar', $layout['navigation']);
        $this->assertSame('left', $layout['side']);
        $this->assertSame('full', $layout['mode']);
        $this->assertSame('comfortable', $layout['density']);
        $this->assertSame('standard', $layout['footer']);
        $this->assertFalse($layout['condensed']);
        $this->assertTrue($layout['boxed']);
    }

    public function test_rail_is_derived_from_the_sidebar_mode(): void
    {
        $this->assertFalse(Settings::resolveLayout(['mode' => 'full'])['rail']);
        foreach (['rail', 'collapsed', 'dual'] as $mode) {
            $this->assertTrue(Settings::resolveLayout(['mode' => $mode])['rail'], $mode);
        }
    }

    public function test_legacy_rail_boolean_maps_to_a_mode(): void
    {
        $legacyOn = Settings::resolveLayout(['rail' => true]);
        $this->assertSame('rail', $legacyOn['mode']);
        $this->assertTrue($legacyOn['rail']);

        $legacyOff = Settings::resolveLayout(['rail' => false]);
        $this->assertSame('full', $legacyOff['mode']);
        $this->assertFalse($legacyOff['rail']);
    }

    public function test_explicit_mode_wins_over_the_legacy_rail_flag(): void
    {
        $layout = Settings::resolveLayout(['mode' => 'dual', 'rail' => false]);
        $this->assertSame('dual', $layout['mode']);
        $this->assertTrue($layout['rail']);
    }

    public function test_sticky_is_always_on_regardless_of_payload(): void
    {
        $this->assertTrue(Settings::resolveLayout(['sticky' => false])['sticky']);
        $this->assertTrue(Settings::resolveLayout(['sticky' => '0'])['sticky']);
    }

    public function test_boolean_keys_coerce_to_real_booleans(): void
    {
        $layout = Settings::resolveLayout(['condensed' => '1', 'boxed' => 0]);
        $this->assertTrue($layout['condensed']);
        $this->assertFalse($layout['boxed']);
    }

    public function test_guest_overrides_default_to_inheriting_the_main_layout(): void
    {
        foreach (['guest_navigation', 'guest_mode', 'guest_footer'] as $key) {
            $this->assertArrayHasKey($key, Settings::LAYOUT_DEFAULTS);
            $this->assertNull(Settings::LAYOUT_DEFAULTS[$key]);
        }

        $layout = Settings::resolveLayout([], true);
        $this->assertNull($layout['guest_navigation']);
        $this->assertNull($layout['guest_mode']);
        $this->assertNull($layout['guest_footer']);
        // Nothing to merge: the main values survive untouched.
        $this->assertSame('sidebar', $layout['navigation']);
        $this->assertSame('full', $layout['mode']);
        $this->assertSame('standard', $layout['footer']);
        $this->assertSame('guest', $layout['audience']);
    }

    public function test_guest_overrides_merge_for_the_logged_out_audience(): void
    {
        $layout = Settings::resolveLayout([
            'navigation' => 'topbar',
            'mode' => 'full',
            'footer' => 'standard',
            'guest_navigation' => 'sidebar',
            'guest_mode' => 'dual',
            'guest_footer' => 'minimal',
        ], true);

        $this->assertSame('sidebar', $layout['navigation']);
        $this->assertSame('dual', $layout['mode']);
        $this->assertTrue($layout['rail'], 'rail is re-derived from the merged mode');
        $this->assertSame('minimal', $layout['footer']);
        $this->assertSame('guest', $layout['audience']);
        // The stored guest keys stay readable alongside the merge.
        $this->assertSame('sidebar', $layout['guest_navigation']);
        $this->assertSame('dual', $layout['guest_mode']);
        $this->assertSame('minimal', $layout['guest_footer']);
    }

    public function test_guest_values_validate_against_the_same_enums(): void
    {
        $layout = Settings::resolveLayout([
            'guest_navigation' => 'mega',
            'guest_mode' => 'gallery',
            'guest_footer' => 'none',
        ], true);

        $this->assertNull($layout['guest_navigation']);
        $this->assertNull($layout['guest_mode']);
        $this->assertNull($layout['guest_footer']);
        $this->assertSame('sidebar', $layout['navigation']);
    }

    public function test_legacy_rows_without_guest_keys_resolve_unchanged(): void
    {
        $layout = Settings::resolveLayout(['navigation' => 'topbar', 'mode' => 'rail'], true);
        $this->assertSame('topbar', $layout['navigation']);
        $this->assertSame('rail', $layout['mode']);
        $this->assertTrue($layout['rail']);
        $this->assertSame('guest', $layout['audience']);
    }

    public function test_client_audience_never_applies_the_guest_overrides(): void
    {
        $layout = Settings::resolveLayout([
            'navigation' => 'topbar',
            'guest_navigation' => 'sidebar',
            'guest_footer' => 'minimal',
        ]);

        $this->assertSame('topbar', $layout['navigation']);
        $this->assertSame('standard', $layout['footer']);
        $this->assertSame('client', $layout['audience']);
    }
}
