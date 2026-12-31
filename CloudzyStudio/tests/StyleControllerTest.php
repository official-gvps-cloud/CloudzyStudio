<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Http\Controllers\StyleController;
use Modules\Addons\CloudzyStudio\Support\Style;
use PHPUnit\Framework\TestCase;

final class StyleControllerTest extends TestCase
{
    public function test_draft_preview_drops_invalid_and_unknown_tokens_before_css_generation(): void
    {
        $drafts = [
            'light' => [
                'primary' => 'red; } body { display: none',
                'font_family' => 'x\"); body { display: none',
                'heading_font_family' => "'Inter",
                'body_bg' => '#FFFFFF',
                'unknown_token' => 'x); body { display: none',
            ],
            'dark' => [
                'primary' => '#2062C4',
                'font_family' => "'Inter', system-ui, sans-serif",
                'heading_font_family' => 'Inter"',
                'body_bg' => 'red; } body { display: none',
            ],
        ];

        foreach ($drafts as $mode => $draft) {
            $tokens = StyleController::sanitizeDraftTokens($draft);
            $expected = $mode === 'light'
                ? ['body_bg' => '#FFFFFF']
                : ['primary' => '#2062C4', 'font_family' => "'Inter', system-ui, sans-serif"];

            $this->assertSame($expected, $tokens);
            $css = Style::css($tokens);
            $this->assertStringNotContainsString('display: none', $css);
            $this->assertStringNotContainsString('unknown-token', $css);
        }
    }

    public function test_active_preview_sanitizes_both_token_schemes(): void
    {
        $tokens = StyleController::sanitizeDraftSchemes([
            'light' => ['primary' => '#2062C4', 'body_bg' => 'red; } body { display:none'],
            'dark' => ['primary' => 'red; } body { display:none', 'text_color' => '#FFFFFF'],
            'unknown' => ['custom' => 'ignored'],
        ]);

        $this->assertSame(['primary' => '#2062C4'], $tokens['light']);
        $this->assertSame(['text_color' => '#FFFFFF'], $tokens['dark']);
        $this->assertArrayNotHasKey('unknown', $tokens);
    }

    public function test_draft_preview_preserves_valid_token_values(): void
    {
        $draft = [
            'primary' => '#2062C4',
            'font_family' => "'Inter', system-ui, sans-serif",
            'card_shadow' => 'rgba(0, 0, 0, 0.12)',
        ];

        $this->assertSame($draft, StyleController::sanitizeDraftTokens($draft));
        $this->assertSame(Style::css($draft), Style::css(StyleController::sanitizeDraftTokens($draft)));
    }
}
