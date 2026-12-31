<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Decoration;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Style;
use PHPUnit\Framework\TestCase;

/**
 * The Style Builder's own config export/import: the shape whitelist that
 * gates the POST route. Pure PHP — importAppearance() applies through the
 * exact save path (Settings::saveStyle/saveLayout/saveDecoration), so the
 * runtime suite covers the write; here the whitelist itself is exercised.
 */
final class AppearanceImportTest extends TestCase
{
    /** The exact shape Settings::exportAppearance() streams. */
    private function appearance(): array
    {
        return [
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-appearance',
            'schema' => Settings::SCHEMA,
            'exported_at' => '2026-12-30T00:00:00Z',
            'style' => [
                'preset' => 'clearwater',
                'inputs' => Style::presetInputs('clearwater'),
                'overrides' => [
                    'light' => ['primary' => '#2062C4'],
                    'dark' => [],
                ],
            ],
            'layout' => [
                'navigation' => 'topbar',
                'side' => 'left',
                'mode' => 'full',
                'rail' => false,
                'density' => 'comfortable',
                'condensed' => false,
                'sticky' => true,
                'footer' => 'standard',
                'boxed' => false,
                'guest_navigation' => 'sidebar',
                'guest_mode' => 'dual',
                'guest_footer' => 'minimal',
            ],
            'decoration' => 'contour',
        ];
    }

    public function test_an_export_round_trips_through_the_shape_whitelist(): void
    {
        $this->assertTrue(Settings::isValidAppearanceExport($this->appearance()));
    }

    public function test_unknown_top_level_and_style_keys_are_rejected(): void
    {
        $payload = $this->appearance();
        $payload['branding'] = ['name' => 'Evil'];
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['style']['tokens'] = ['primary' => '#fff'];
        $this->assertFalse(Settings::isValidAppearanceExport($payload));
    }

    public function test_kind_addon_and_schema_must_match(): void
    {
        $payload = $this->appearance();
        $payload['kind'] = 'cloudzy-style';
        $this->assertFalse(Settings::isValidAppearanceExport($payload), 'the named-library kind cannot hit this import');

        $payload = $this->appearance();
        $payload['addon'] = 'other_addon';
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['schema'] = Settings::SCHEMA + 1;
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        unset($payload['style']);
        $this->assertFalse(Settings::isValidAppearanceExport($payload));
    }

    public function test_input_and_override_keys_are_whitelisted(): void
    {
        $payload = $this->appearance();
        $payload['style']['inputs']['mystery_knob'] = 1;
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['style']['inputs']['shadow_hue'] = '#123456';
        $this->assertTrue(Settings::isValidAppearanceExport($payload), 'the shadow hue input is a known key');

        $payload = $this->appearance();
        $payload['style']['overrides']['light']['made_up_token'] = '#fff';
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['style']['overrides']['dark']['primary'] = '#223344';
        $this->assertTrue(Settings::isValidAppearanceExport($payload));
    }

    public function test_layout_keys_are_limited_to_the_resolvable_whitelist(): void
    {
        $payload = $this->appearance();
        $payload['layout']['content_width'] = 'boxed';
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        unset($payload['layout']['guest_navigation']);
        $this->assertTrue(Settings::isValidAppearanceExport($payload), 'legacy rows without guest keys stay importable');
    }

    public function test_decoration_must_be_a_stored_value(): void
    {
        $payload = $this->appearance();
        $payload['decoration'] = 'evil<script>';
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['decoration'] = 'swirl';
        $this->assertTrue(Settings::isValidAppearanceExport($payload), 'the legacy alias still imports');
        $this->assertContains('swirl', Decoration::VALUES);
    }

    public function test_oversized_or_too_deep_payloads_are_rejected(): void
    {
        $payload = $this->appearance();
        $payload['style']['overrides']['light']['primary'] = str_repeat('x', Settings::APPEARANCE_EXPORT_LIMIT);
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $nested = 'leaf';
        for ($i = 0; $i < Settings::MAX_IMPORT_DEPTH + 1; $i++) {
            $nested = ['nested' => $nested];
        }
        $payload['layout'] = $nested;
        $this->assertFalse(Settings::isValidAppearanceExport($payload));
    }
}
