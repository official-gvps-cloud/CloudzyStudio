<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Decoration;
use Modules\Addons\CloudzyStudio\Support\Style;
use PHPUnit\Framework\TestCase;

/**
 * The theme-wide decoration vocabulary — fixed values only, so nothing an
 * admin posts can become an arbitrary class or attribute value.
 */
final class DecorationTest extends TestCase
{
    public function test_builder_exposes_eleven_choices_and_keeps_the_legacy_swirl_alias(): void
    {
        $this->assertSame(
            ['default', 'none', 'contour', 'aurora', 'mesh', 'orbs', 'grid', 'glow', 'noise', 'waves', 'blobs'],
            Decoration::CHOICES
        );
        $this->assertSame(
            ['default', 'none', 'contour', 'swirl', 'aurora', 'mesh', 'orbs', 'grid', 'glow', 'noise', 'waves', 'blobs'],
            Decoration::VALUES
        );
        $this->assertSame(array_keys(Decoration::LABELS), Decoration::VALUES);
        $this->assertSame('Contour/Swirl', Decoration::LABELS['contour']);
        $this->assertSame('Waves', Decoration::LABELS['waves']);
        $this->assertSame('Corner blobs', Decoration::LABELS['blobs']);
    }

    public function test_sanitize_keeps_known_values_and_defaults_the_rest(): void
    {
        foreach (Decoration::VALUES as $value) {
            $this->assertSame($value, Decoration::sanitize($value));
        }
        $this->assertSame('swirl', Decoration::sanitize('swirl'));
        $this->assertSame('default', Decoration::sanitize('evil<script>'));
        $this->assertSame('default', Decoration::sanitize(''));
        $this->assertSame('default', Decoration::sanitize(null));
        $this->assertSame('default', Decoration::sanitize(42));
        $this->assertSame('default', Decoration::sanitize(['aurora']));
        $this->assertSame('default', Decoration::sanitize('AURORA')); // case-sensitive on purpose
    }

    public function test_decoration_stays_outside_the_style_input_and_token_contract(): void
    {
        $this->assertNotContains('decoration', Style::INPUT_KEYS);
        $this->assertCount(56, Style::allTokenKeys());
    }

    public function test_resolve_stores_the_schema_with_the_choice(): void
    {
        $this->assertSame(
            ['schema' => 2, 'decoration' => 'aurora'],
            Decoration::resolve(['decoration' => 'aurora'])
        );
        $this->assertSame(
            ['schema' => 2, 'decoration' => 'default'],
            Decoration::resolve(['decoration' => 'nope', 'extra' => 'x'])
        );
    }
}
