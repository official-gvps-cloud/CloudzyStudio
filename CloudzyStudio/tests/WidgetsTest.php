<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\PageTemplates;
use Modules\Addons\CloudzyStudio\Support\SectionPresets;
use Modules\Addons\CloudzyStudio\Support\Widgets;
use PHPUnit\Framework\TestCase;

/**
 * Widget registry, motion/decor fields, section presets and page templates.
 * Pure PHP - no PNLCS boot required.
 */
class WidgetsTest extends TestCase
{
    public function test_registry_defines_every_widget_with_a_field_list(): void
    {
        $registry = Widgets::all();
        $this->assertNotEmpty($registry);
        foreach ($registry as $type => $def) {
            $this->assertArrayHasKey('label', $def, $type);
            $this->assertArrayHasKey('icon', $def, $type);
            $this->assertContains($def['category'], Widgets::CATEGORIES, $type);
            $this->assertIsArray($def['fields'], $type);
            $this->assertNotEmpty($def['fields'], $type);
            $keys = array_column($def['fields'], 'key');
            $this->assertSame($keys, array_unique($keys), $type.' has duplicate field keys');
        }
        $this->assertSame(array_keys($registry), Widgets::types());
    }

    public function test_defaults_fill_every_declared_field(): void
    {
        foreach (Widgets::types() as $type) {
            $props = Widgets::defaults($type);
            foreach (Widgets::all()[$type]['fields'] as $field) {
                $this->assertArrayHasKey($field['key'], $props, $type.'.'.$field['key']);
            }
            if (! empty(Widgets::all()[$type]['items'])) {
                $this->assertArrayHasKey('items', $props, $type);
            }
        }
    }

    public function test_new_widgets_survive_sanitize(): void
    {
        $types = ['gallery', 'testimonials', 'stats', 'logos', 'tabs', 'video', 'pricing-compare', 'contact-form', 'newsletter', 'docker-apps', 'promo-cards'];
        foreach ($types as $type) {
            $clean = Page::sanitize([
                'sections' => [[
                    'layout' => 'full',
                    'columns' => [['widgets' => [[
                        'type' => $type,
                        'props' => [
                            'title' => $type.' title',
                            'items' => [['src' => '/x.png', 'alt' => 'a', 'quote' => 'q', 'name' => 'n', 'role' => 'r', 'value' => 'v', 'label' => 'l', 'title' => 't', 'body' => 'b', 'plan' => 'p', 'price' => '$1', 'features' => 'a|b']],
                        ],
                    ]]]],
                ]],
            ]);
            $widget = $clean['sections'][0]['columns'][0]['widgets'][0] ?? null;
            $this->assertNotNull($widget, $type.' was dropped');
            $this->assertSame($type, $widget['type']);
        }
    }

    public function test_video_url_accepts_only_http_urls(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [['widgets' => [[
                    'type' => 'video',
                    'props' => ['url' => 'javascript:alert(1)', 'title' => 'x'],
                ]]]],
            ]],
        ]);
        $this->assertSame('#', $clean['sections'][0]['columns'][0]['widgets'][0]['props']['url']);
    }

    public function test_motion_and_decor_are_whitelisted(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'motion' => 'rise',
                'decor' => 'contour',
                'overlap' => 1,
                'columns' => [['widgets' => [[
                    'type' => 'heading',
                    'props' => ['text' => 'Hi'],
                    'motion' => 'stagger',
                ]]]],
            ]],
        ]);
        $section = $clean['sections'][0];
        $this->assertSame('rise', $section['motion']);
        $this->assertSame('contour', $section['decor']);
        $this->assertTrue($section['overlap']);
        $this->assertSame('stagger', $section['columns'][0]['widgets'][0]['motion']);
    }

    public function test_motion_and_decor_reject_unknown_values(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'motion' => 'explode; background:url(x)',
                'decor' => '"><script>',
                'columns' => [['widgets' => [[
                    'type' => 'heading',
                    'props' => ['text' => 'Hi'],
                    'motion' => 'onerror=alert(1)',
                ]]]],
            ]],
        ]);
        $this->assertSame('none', $clean['sections'][0]['motion']);
        $this->assertSame('none', $clean['sections'][0]['decor']);
        $this->assertSame('none', $clean['sections'][0]['columns'][0]['widgets'][0]['motion']);
    }

    public function test_cta_default_variant_matches_the_registered_plain_variant(): void
    {
        $clean = Page::sanitize(['sections' => [[
            'layout' => 'full',
            'columns' => [['widgets' => [[
                'type' => 'cta',
                'props' => ['title' => 'Ready?'],
            ]]]],
        ]]]);

        $widget = $clean['sections'][0]['columns'][0]['widgets'][0];
        $this->assertSame(['plain', 'box'], Widgets::variants('cta'));
        $this->assertSame('plain', $widget['props']['variant']);
    }

    public function test_commerce_widgets_expose_live_catalogue_controls_and_variants(): void
    {
        $registry = Widgets::all();
        $this->assertSame(['showcase', 'grid', 'compact'], $registry['docker-apps']['variants']);
        $this->assertContains('limit', array_column($registry['docker-apps']['fields'], 'key'));
        $this->assertContains('placeholder', array_column($registry['domain-search']['fields'], 'key'));
        $this->assertContains('product_type', array_column($registry['hosting-plans']['fields'], 'key'));
        $this->assertSame(['cards', 'compact'], $registry['promo-cards']['variants']);
        $this->assertSame('content', strtolower($registry['docker-apps']['category']));
    }

    public function test_docker_app_catalogue_is_available_as_a_widget_and_section_preset(): void
    {
        $widget = Widgets::forBuilder()['docker-apps'];
        $this->assertSame('Docker app catalogue', $widget['label']);
        $this->assertSame('Content', $widget['category']);

        $preset = SectionPresets::all()['docker-apps'];
        $this->assertSame('Docker app catalogue', $preset['label']);

        $section = Page::sanitize(['sections' => [$preset['section']]])['sections'][0];
        $this->assertSame('docker-apps', $section['columns'][0]['widgets'][0]['type']);
    }

    public function test_section_presets_are_valid_documents(): void
    {
        $presets = SectionPresets::all();
        $this->assertNotEmpty($presets);
        foreach ($presets as $key => $preset) {
            $clean = Page::sanitize(['sections' => [$preset['section']]]);
            $this->assertNotEmpty($clean['sections'], $key.' preset sanitized to nothing');
            $widgets = $clean['sections'][0]['columns'][0]['widgets'];
            $this->assertNotEmpty($widgets, $key.' preset has no widgets');
        }
    }

    public function test_page_sanitizer_keeps_safe_background_layout_and_image_options(): void
    {
        $page = Page::sanitize(['sections' => [[
            'layout' => 'full',
            'visibility' => 'mobile',
            'bg_image' => 'branding/cloudzy/hero.webp',
            'bg_fit' => 'contain',
            'overlay' => 'medium',
            'inner_width' => '960',
            'columns' => [[
                'width' => 12,
                'style' => ['color' => '#123abc', 'fs' => '24px', 'position' => 'fixed'],
                'widgets' => [[
                    'type' => 'image',
                    'anchor' => 'featured-image',
                    'class' => 'image-feature bad class!',
                    'visibility' => 'desktop',
                    'props' => [
                        'src' => 'branding/cloudzy/feature.webp',
                        'link' => 'javascript:alert(1)',
                        'caption' => 'Feature image',
                        'object_fit' => 'contain',
                        'width' => '50',
                        'height' => '240',
                    ],
                ]],
            ]],
        ]]]);

        $section = $page['sections'][0];
        $this->assertSame('mobile', $section['visibility']);
        $this->assertSame('branding/cloudzy/hero.webp', $section['bg_image']);
        $this->assertSame('contain', $section['bg_fit']);
        $this->assertSame('medium', $section['overlay']);
        $this->assertSame('960', $section['inner_width']);
        $this->assertSame(['color' => '#123abc', 'fs' => '24px'], $section['columns'][0]['style']);

        $widget = $section['columns'][0]['widgets'][0];
        $this->assertSame('featured-image', $widget['anchor']);
        $this->assertSame('image-feature bad', $widget['class']);
        $this->assertSame('desktop', $widget['visibility']);
        $this->assertSame('#', $widget['props']['link']);
        $this->assertSame('Feature image', $widget['props']['caption']);
        $this->assertSame('contain', $widget['props']['object_fit']);
        $this->assertSame('50', $widget['props']['width']);
        $this->assertSame('240', $widget['props']['height']);
    }

    public function test_legacy_section_without_new_layout_fields_gets_safe_defaults(): void
    {
        $page = Page::sanitize(['sections' => [[
            'id' => 'legacy-section',
            'layout' => 'full',
            'padding' => 'lg',
            'background' => 'default',
            'columns' => [[
                'width' => 12,
                'widgets' => [[
                    'id' => 'legacy-heading',
                    'type' => 'heading',
                    'props' => ['text' => 'Legacy content'],
                ]],
            ]],
        ]]]);

        $section = $page['sections'][0];
        $this->assertSame('all', $section['visibility']);
        $this->assertSame('', $section['bg_image']);
        $this->assertSame('cover', $section['bg_fit']);
        $this->assertSame('none', $section['overlay']);
        $this->assertSame('theme', $section['inner_width']);
        $this->assertSame([], $section['columns'][0]['style']);
        $this->assertSame('all', $section['columns'][0]['widgets'][0]['visibility']);
    }

    public function test_gallery_video_logo_and_contact_presets_are_available_and_sanitised(): void
    {
        $presets = SectionPresets::all();
        foreach (['logo-strip', 'gallery', 'video-feature', 'contact-info'] as $key) {
            $this->assertArrayHasKey($key, $presets);
            $clean = Page::sanitize(['sections' => [$presets[$key]['section']]]);
            $this->assertNotEmpty($clean['sections'], $key.' preset sanitized to nothing');
            foreach ($clean['sections'][0]['columns'] as $column) {
                $this->assertNotEmpty($column['widgets'], $key.' has an empty column');
            }
        }

        foreach (['video-feature', 'contact-info'] as $key) {
            $section = Page::sanitize(['sections' => [$presets[$key]['section']]])['sections'][0];
            $this->assertSame('half', $section['layout']);
            $this->assertSame([6, 6], array_column($section['columns'], 'width'));
        }
    }

    public function test_media_text_preset_uses_two_six_column_containers(): void
    {
        $section = SectionPresets::all()['media-text']['section'];

        $this->assertSame('half', $section['layout']);
        $this->assertSame([6, 6], array_column($section['columns'], 'width'));
        $this->assertSame(
            [['heading', 'text', 'button'], ['image']],
            array_map(fn ($column) => array_column($column['widgets'], 'type'), $section['columns'])
        );

        $clean = Page::sanitize(['sections' => [$section]]);
        $this->assertCount(2, $clean['sections'][0]['columns']);
        $this->assertSame([6, 6], array_column($clean['sections'][0]['columns'], 'width'));
    }

    public function test_page_templates_are_valid_documents(): void
    {
        $templates = PageTemplates::all();
        $this->assertGreaterThanOrEqual(5, count($templates));
        foreach ($templates as $key => $template) {
            $clean = Page::sanitize($template['document']);
            $this->assertTrue(Page::isActive($clean), $key.' template is empty');
            foreach ($clean['sections'] as $section) {
                foreach ($section['columns'] as $column) {
                    $this->assertNotEmpty($column['widgets'], $key.' has an empty column');
                }
            }
        }
    }

    public function test_storefront_template_uses_live_commerce_widgets(): void
    {
        $template = PageTemplates::all()['storefront'];
        $clean = Page::sanitize($template['document']);
        $types = [];
        foreach ($clean['sections'] as $section) {
            foreach ($section['columns'] as $column) {
                foreach ($column['widgets'] as $widget) {
                    $types[] = $widget['type'];
                }
            }
        }

        $this->assertContains('domain-search', $types);
        $this->assertContains('hosting-plans', $types);
        $this->assertContains('docker-apps', $types);
        $this->assertNotContains('pricing-compare', $types);
    }

    public function test_commerce_presets_do_not_seed_fake_prices_or_customer_quotes(): void
    {
        $planPreset = SectionPresets::all()['plans']['section'];
        $this->assertSame([], $planPreset['columns'][0]['widgets'][0]['props']['items'] ?? []);

        foreach (PageTemplates::all() as $template) {
            $clean = Page::sanitize($template['document']);
            foreach ($clean['sections'] as $section) {
                foreach ($section['columns'] as $column) {
                    foreach ($column['widgets'] as $widget) {
                        if (in_array($widget['type'], ['testimonials', 'stats', 'pricing-compare'], true)) {
                            $this->assertSame([], $widget['props']['items'] ?? []);
                        }
                    }
                }
            }
        }
    }
}
