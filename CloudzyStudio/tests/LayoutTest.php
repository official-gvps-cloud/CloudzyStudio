<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Settings;
use PHPUnit\Framework\TestCase;

/**
 * The layout whitelist: everything the Style Builder toolbar offers must
 * survive a save round-trip, and rail is always DERIVED from the sidebar
 * mode (never stored). Pure PHP — no PNLCS boot required.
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
}
