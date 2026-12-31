<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Services\ThemeService;
use Modules\Addons\CloudzyStudio\Support\Palette;
use Modules\Addons\CloudzyStudio\Support\Style;
use PHPUnit\Framework\TestCase;

/**
 * The style engine contract: the token set is exactly PNLCS 1.37's 56
 * tokens, generation is deterministic, every value is safe to print, and
 * the generated palettes stay readable.
 */
final class StyleTest extends TestCase
{
    private const EXPECTED_KEYS = [
        'primary', 'primary_light', 'primary_dark', 'accent', 'accent_dark',
        'nav_bg', 'sidebar_bg', 'sidebar_text', 'body_bg', 'card_bg',
        'border_color', 'text_color', 'muted_color', 'footer_bg',
        'hero_bg_start', 'hero_bg_mid', 'hero_bg_end',
        'welcome_accent', 'welcome_primary', 'welcome_secondary',
        'table_header_bg', 'success', 'danger', 'warning', 'info',
        'link_color', 'link_hover_color', 'heading_color', 'card_shadow',
        'input_bg', 'input_border', 'input_focus_border', 'badge_bg', 'overlay_bg',
        'font_family', 'font_size_base', 'font_size_sm', 'font_size_lg',
        'font_weight_normal', 'font_weight_bold', 'heading_font_family', 'line_height_base',
        'spacing_xs', 'spacing_sm', 'spacing_md', 'spacing_lg', 'spacing_xl', 'spacing_2xl',
        'radius_sm', 'radius_md', 'radius_lg', 'radius_full',
        'shadow_sm', 'shadow_md', 'shadow_lg', 'container_max_width',
    ];

    public function test_token_set_matches_the_pnlcs_contract(): void
    {
        $this->assertSame(self::EXPECTED_KEYS, Style::allTokenKeys());
        $this->assertCount(56, self::EXPECTED_KEYS);
    }

    public function test_every_preset_generates_a_complete_valid_set_for_both_schemes(): void
    {
        foreach (array_keys(Style::presets()) as $preset) {
            foreach (['light', 'dark'] as $mode) {
                $tokens = Style::generate(Style::presetInputs($preset), $mode);
                $this->assertSame(self::EXPECTED_KEYS, array_keys($tokens), "$preset/$mode keys");
                foreach ($tokens as $key => $value) {
                    $this->assertTrue(Style::tokenIsValid($key, $value), "$preset/$mode token $key = $value");
                }
            }
        }
    }

    public function test_generation_is_deterministic(): void
    {
        $inputs = Style::presetInputs('summit');
        $this->assertSame(Style::generate($inputs, 'light'), Style::generate($inputs, 'light'));
        $this->assertNotSame(Style::generate($inputs, 'light'), Style::generate($inputs, 'dark'));
    }

    public function test_generated_text_stays_readable(): void
    {
        foreach (array_keys(Style::presets()) as $preset) {
            $inputs = Style::presetInputs($preset);
            foreach (['light', 'dark'] as $mode) {
                $tokens = Style::generate($inputs, $mode);
                $this->assertGreaterThanOrEqual(
                    4.5,
                    Palette::contrast($tokens['text_color'], $tokens['body_bg']),
                    "$preset/$mode body text contrast"
                );
                $this->assertGreaterThanOrEqual(
                    4.5,
                    Palette::contrast($tokens['sidebar_text'], $tokens['sidebar_bg']),
                    "$preset/$mode sidebar text contrast"
                );
            }
        }
    }

    public function test_validator_refuses_injection_payloads(): void
    {
        $this->assertFalse(Style::tokenIsValid('primary', 'red; } body { display: none'));
        $this->assertFalse(Style::tokenIsValid('font_family', 'x"); evil("'));
        $this->assertFalse(Style::tokenIsValid('font_family', 'url(https://evil.example/x.css)'));
        $this->assertFalse(Style::tokenIsValid('primary', 'red /* swap */'));
        $this->assertFalse(Style::tokenIsValid('primary', 'rgb(1,2,3'));
        $this->assertFalse(Style::tokenIsValid('primary', ''));
        $this->assertTrue(Style::tokenIsValid('primary', '#2062C4'));
        $this->assertTrue(Style::tokenIsValid('primary', 'var(--x)'));
        $this->assertTrue(Style::tokenIsValid('font_family', "'Inter', system-ui, sans-serif"));
        $this->assertFalse(Style::tokenIsValid('font_family', str_repeat('x', 201)));
    }

    public function test_font_and_text_tokens_reject_broken_css(): void
    {
        foreach (['font_family', 'heading_font_family', 'shadow_sm'] as $key) {
            foreach ([
                "'Inter", 'Inter"', "'Inter\", serif", 'Inter\\', 'Inter/*', '*/Inter',
                "Inter\tSans", "Inter\nSans", "Inter\rSans", "Inter\0", "Inter\n",
                'URL (x)', 'expression (x)', 'calc(1rem', ')(plain)', 'Inter!important',
                str_repeat('字', 67),
            ] as $value) {
                $this->assertFalse(Style::tokenIsValid($key, $value), "$key: ".json_encode($value));
            }
        }
    }

    public function test_token_validation_matches_core_for_fonts_sizes_and_colours(): void
    {
        foreach ([
            'font_family' => ["'Inter", '"Inter', "'Inter', \"宋体\", sans-serif", 'url (x)', 'abc\\def'],
            'font_size_base' => ['calc(100% - var(--gap))', 'calc(2rem + 3px', '12px/*x*/'],
            'primary' => ['#abcd', '#12345678', 'hwb(0 0% 0%)', 'rgb(1,2,3) extra', 'ab', 'var(--x)'],
        ] as $key => $values) {
            foreach ($values as $value) {
                $this->assertSame(ThemeService::isValidTokenValue($key, $value), Style::tokenIsValid($key, $value), $value);
            }
        }
    }

    public function test_css_naming_follows_the_core_rule(): void
    {
        $tokens = Style::generate(Style::presetInputs('clearwater'), 'light');
        $css = Style::css($tokens);
        $this->assertStringContainsString('--theme-primary-light:', $css);
        $this->assertStringContainsString('--theme-body-bg:', $css);
        $this->assertStringNotContainsString('primary_light:', $css);
        $this->assertSame(count($tokens), substr_count($css, '--theme-'));
    }

    public function test_radius_scale_derives_from_the_base(): void
    {
        $tokens = Style::generate(['radius_base' => 10] + Style::INPUT_DEFAULTS, 'light');
        $this->assertSame(['5px', '10px', '18px', '9999px'], [
            $tokens['radius_sm'], $tokens['radius_md'], $tokens['radius_lg'], $tokens['radius_full'],
        ]);
        $tight = Style::generate(['radius_base' => 4] + Style::INPUT_DEFAULTS, 'light');
        $this->assertSame('2px', $tight['radius_sm']);
    }

    public function test_sanitizer_clamps_and_falls_back(): void
    {
        $inputs = Style::sanitizeInputs([
            'primary' => 'not-a-colour',
            'radius_base' => 99,
            'shadow_strength' => 1,
            'font_body' => 'Comic Sans',
            'font_heading' => 'same as body',
        ]);
        $this->assertSame(Style::INPUT_DEFAULTS['primary'], $inputs['primary']);
        $this->assertSame(16, $inputs['radius_base']);
        $this->assertSame(2, $inputs['shadow_strength']);
        $this->assertSame('Inter', $inputs['font_body']);
        $this->assertSame('same as body', $inputs['font_heading']);
    }

    public function test_fonts_link_only_names_non_default_families(): void
    {
        $this->assertSame('', Style::fontsLink(Style::INPUT_DEFAULTS));
        $link = Style::fontsLink(Style::sanitizeInputs(['font_body' => 'Manrope']));
        $this->assertSame('https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&display=swap', $link);
    }

    public function test_overrides_layer_on_top_of_the_generator(): void
    {
        $tokens = Style::resolve(Style::presetInputs('clearwater'), 'light', ['primary' => '#123456']);
        $this->assertSame('#123456', $tokens['primary']);
        $this->assertSame(Style::generate(Style::presetInputs('clearwater'), 'light')['body_bg'], $tokens['body_bg']);
        // Invalid overrides are dropped, not stored.
        $tokens = Style::resolve(Style::presetInputs('clearwater'), 'light', ['primary' => 'x); evil(']);
        $this->assertSame(Style::generate(Style::presetInputs('clearwater'), 'light')['primary'], $tokens['primary']);
    }

    public function test_old_presets_map_into_the_new_set(): void
    {
        foreach (['cumulus', 'stratos', 'aurora', 'solar', 'mint', 'editorial'] as $old) {
            $this->assertArrayHasKey($old, Style::OLD_PRESET_MAP);
            $this->assertArrayHasKey(Style::OLD_PRESET_MAP[$old], Style::presets());
        }
    }

    public function test_shadow_hue_input_feeds_the_shadow_tokens(): void
    {
        $inputs = Style::sanitizeInputs(['shadow_hue' => '#FF0000'] + Style::INPUT_DEFAULTS);
        $this->assertSame('#ff0000', $inputs['shadow_hue']);

        foreach (['light', 'dark'] as $mode) {
            $tokens = Style::generate($inputs, $mode);
            $this->assertStringContainsString('rgba(255, 0, 0,', $tokens['shadow_md'], "$mode shadow hue");
            $this->assertStringContainsString('rgba(255, 0, 0,', $tokens['card_shadow'], "$mode card shadow hue");
            $this->assertTrue(Style::tokenIsValid('shadow_md', $tokens['shadow_md']));
            $this->assertTrue(Style::tokenIsValid('card_shadow', $tokens['card_shadow']));
        }
    }

    public function test_empty_or_invalid_shadow_hue_keeps_the_derived_hue(): void
    {
        foreach (['' , 'not-a-colour', 'evil<script>'] as $hue) {
            $inputs = Style::sanitizeInputs(['shadow_hue' => $hue] + Style::INPUT_DEFAULTS);
            $this->assertSame('', $inputs['shadow_hue']);
        }

        $auto = Style::generate(Style::INPUT_DEFAULTS, 'light');
        $this->assertSame($auto['shadow_md'], Style::generate(['shadow_hue' => ''] + Style::INPUT_DEFAULTS, 'light')['shadow_md']);
        $this->assertSame($auto['card_shadow'], Style::generate(['shadow_hue' => ''] + Style::INPUT_DEFAULTS, 'light')['card_shadow']);
        // Dark mode still falls back to pure black when no hue is chosen.
        $dark = Style::generate(Style::INPUT_DEFAULTS, 'dark');
        $this->assertStringContainsString('rgba(0, 0, 0,', $dark['shadow_md']);
    }

    public function test_derived_scale_returns_five_display_steps(): void
    {
        $scale = Style::derivedScale('#2062C4');
        $this->assertCount(5, $scale);
        $this->assertSame('Base', $scale[2]['label']);
        $this->assertSame('#2062c4', $scale[2]['hex']);
        foreach ($scale as $step) {
            $this->assertNotSame('', Palette::normalize($step['hex']), $step['label']);
        }
        // Tints lighten, shades darken.
        $this->assertGreaterThan(Palette::luminance($scale[2]['hex']), Palette::luminance($scale[0]['hex']));
        $this->assertLessThan(Palette::luminance($scale[2]['hex']), Palette::luminance($scale[4]['hex']));
        // A garbage colour still degrades to the neutral default scale.
        $this->assertCount(5, Style::derivedScale('not-a-colour'));
    }
}
