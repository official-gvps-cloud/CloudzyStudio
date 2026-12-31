<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Head;
use PHPUnit\Framework\TestCase;

/**
 * PNLCS 1.40's opt-in dark staff theme paints .contentarea #111b31 while
 * leaving --theme-* at their light values. The Studio skin must re-point its
 * own variables at the dark palette when html carries
 * data-app="admin" data-theme="dark", without changing the light admin.
 */
final class AdminThemeTest extends TestCase
{
    public function test_collapsed_sidebar_leaves_no_box_even_when_core_stacks_the_admin_layout(): void
    {
        $css = (new \ReflectionMethod(Head::class, 'adminSidebarLayoutCss'))->invoke(null);
        // A zero-width block can still be hundreds of pixels tall. The rule
        // must apply outside desktop media queries as well.
        $css = preg_replace('~/\*.*?\*/~s', '', $css);
        $global = preg_replace('/@media[^{]*\{(?:[^{}]|\{[^{}]*\})*\}/s', '', $css);
        $this->assertMatchesRegularExpression('/#sidebar\.sidebar\.collapsed\s*\{[^}]*display:\s*none\b/', $global);
        $this->assertDoesNotMatchRegularExpression('/#sidebar\.sidebar\s*\{[^}]*display:\s*none\b/', $global);
    }

    private function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__).'/assets/css/admin.css');
    }

    private function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channels = [];
        foreach ([0, 2, 4] as $offset) {
            $value = hexdec(substr($hex, $offset, 2)) / 255;
            $channels[] = $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private function contrast(string $foreground, string $background): float
    {
        $first = $this->luminance($foreground);
        $second = $this->luminance($background);
        $high = max($first, $second);
        $low = min($first, $second);

        return ($high + 0.05) / ($low + 0.05);
    }

    /**
     * @return array<string, string>
     */
    private function darkVariables(): array
    {
        $css = $this->css();
        $start = strpos($css, 'html[data-app="admin"][data-theme="dark"] .cza {');
        $this->assertNotFalse($start, 'admin.css has no dark-theme scope for .cza.');
        $bodyStart = strpos($css, '{', $start) + 1;
        $bodyEnd = strpos($css, '}', $bodyStart);
        $this->assertNotFalse($bodyEnd);
        $body = substr($css, $bodyStart, $bodyEnd - $bodyStart);

        preg_match_all('/--cza-([a-z-]+)\s*:\s*([^;]+);/', $body, $matches, PREG_SET_ORDER);
        $variables = [];
        foreach ($matches as $match) {
            $variables['--cza-'.$match[1]] = trim($match[2]);
        }

        return $variables;
    }

    public function test_dark_staff_theme_repoints_the_studio_text_palette(): void
    {
        $variables = $this->darkVariables();
        $backdrop = '#111b31';

        foreach (['--cza-ink', '--cza-muted', '--cza-heading', '--cza-primary-deep'] as $name) {
            $this->assertArrayHasKey($name, $variables, "The dark scope does not set {$name}.");
            $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $variables[$name]);
            $this->assertGreaterThanOrEqual(
                4.5,
                $this->contrast($variables[$name], $backdrop),
                "{$name} ({$variables[$name]}) is not readable on the dark .contentarea."
            );
        }

        $this->assertSame('#1e293b', $variables['--cza-card'] ?? null);
        $this->assertSame('#182338', $variables['--cza-surface'] ?? null);
        $this->assertSame('#2e3d57', $variables['--cza-line'] ?? null);
    }

    public function test_light_admin_still_derives_the_studio_tokens_from_the_theme(): void
    {
        $css = $this->css();

        foreach ([
            '--cza-ink: var(--theme-text-color, #171f2b);',
            '--cza-muted: var(--theme-muted-color, #5a687c);',
            '--cza-heading: var(--theme-heading-color, #111822);',
            '--cza-card: var(--theme-card-bg, #ffffff);',
        ] as $declaration) {
            $this->assertStringContainsString($declaration, $css);
        }
    }
}
