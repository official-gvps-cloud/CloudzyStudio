<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\BuilderLibrary;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\Widgets;
use PHPUnit\Framework\TestCase;

/**
 * Illustrated hosting/agency builder library: the additional section presets,
 * starter templates and schematic previews wired into the Website sidebar.
 */
final class BuilderLibraryTest extends TestCase
{
    public function test_illustration_widget_is_registered_with_all_variants(): void
    {
        $definition = Widgets::all()['illustration'];

        $this->assertSame('Illustration', $definition['label']);
        // The six launch keys keep their exact spelling (stored documents
        // reference them); the Phase-2 artwork appends after them.
        $this->assertSame(
            [
                'banner', 'panel', 'wordpress', 'migration', 'support', 'studio',
                'cloud-servers', 'vps-rack', 'ssl-shield', 'domain-globe', 'database',
                'security-scan', 'cdn', 'backup', 'monitoring', 'team', 'rocket', 'mail', 'checkout',
            ],
            $definition['variants']
        );
        $this->assertSame(
            ['eyebrow', 'title', 'text', 'button_label', 'button_url', 'note'],
            array_column($definition['fields'], 'key')
        );

        // Every declared variant survives the sanitizer; an injected one
        // falls back to the launch banner.
        $variantProps = [];
        foreach ($definition['variants'] as $variant) {
            $variantProps[] = ['variant' => $variant, 'title' => 'Scene'];
        }
        $clean = Page::sanitize(['sections' => [[
            'layout' => 'full',
            'columns' => [['widgets' => array_map(
                static fn (array $props): array => ['type' => 'illustration', 'props' => $props],
                $variantProps
            )]],
        ]]]);
        $kept = array_column(
            array_column($clean['sections'][0]['columns'][0]['widgets'], 'props'),
            'variant'
        );
        $this->assertSame($definition['variants'], $kept);

        $injected = Page::sanitize(['sections' => [[
            'layout' => 'full',
            'columns' => [['widgets' => [[
                'type' => 'illustration',
                'props' => ['variant' => 'injected-payload'],
            ]]]],
        ]]]);
        $this->assertSame('banner', $injected['sections'][0]['columns'][0]['widgets'][0]['props']['variant']);

        $props = Page::sanitize(['sections' => [[
            'layout' => 'full',
            'columns' => [['widgets' => [[
                'type' => 'illustration',
                'props' => [
                    'variant' => 'banner',
                    'eyebrow' => 'Hosting',
                    'title' => 'Fast servers',
                    'text' => 'Copy',
                    'button_label' => 'Browse',
                    'button_url' => 'javascript:alert(1)',
                    'note' => 'Small note',
                ],
                'motion' => 'rise',
            ]]]],
        ]]])['sections'][0]['columns'][0]['widgets'][0]['props'];
        $this->assertSame('Fast servers', $props['title']);
        $this->assertSame('#', $props['button_url']);
    }

    public function test_presets_are_valid_sections_and_cover_hosting_and_agency_blocks(): void
    {
        $presets = BuilderLibrary::presets();
        $this->assertCount(16, $presets);

        foreach ([
            'cz-banner-hero', 'cz-domain-banner', 'cz-wordpress-split', 'cz-migration-steps',
            'cz-control-panel', 'cz-support-desk', 'cz-studio-banner', 'cz-service-cards',
            'cz-benefits-stats', 'cz-stats-band', 'cz-faq-accordion', 'cz-pricing-table',
            'cz-newsletter-cta', 'cz-contact-split', 'cz-reviews-carousel', 'cz-team-grid',
        ] as $key) {
            $this->assertArrayHasKey($key, $presets, $key.' preset is missing');
        }

        $variants = [];
        $widgets = [];
        foreach ($presets as $key => $preset) {
            $this->assertContains($preset['group'], ['hosting', 'agency'], $key);
            $clean = Page::sanitize(['sections' => [$preset['section']]]);
            $this->assertTrue(Page::isActive($clean), $key.' sanitized to an empty section');
            foreach ($clean['sections'][0]['columns'] as $column) {
                $this->assertNotEmpty($column['widgets'], $key.' has an empty column');
                foreach ($column['widgets'] as $widget) {
                    $widgets[] = $widget['type'];
                    if ($widget['type'] === 'illustration') {
                        $variants[] = $widget['props']['variant'];
                    }
                }
            }
        }

        $this->assertContains('banner', $variants);
        $this->assertContains('panel', $variants);
        $this->assertContains('wordpress', $variants);
        $this->assertContains('migration', $variants);
        $this->assertContains('support', $variants);
        $this->assertContains('studio', $variants);
        // Phase-2 artwork also appears in the presets.
        $this->assertContains('mail', $variants);
        $this->assertContains('team', $variants);
        $this->assertContains('domain-search', $widgets);
        $this->assertContains('features', $widgets);
        $this->assertContains('stats', $widgets);
        $this->assertContains('faq', $widgets);
        $this->assertContains('testimonials', $widgets);
        $this->assertContains('pricing-compare', $widgets);
        $this->assertContains('newsletter', $widgets);
        $this->assertContains('contact-form', $widgets);
    }

    public function test_templates_are_editable_documents_without_invented_stats(): void
    {
        $templates = BuilderLibrary::templates();

        foreach (['hosting-illustrated', 'agency-illustrated'] as $key) {
            $this->assertArrayHasKey($key, $templates);
            $template = $templates[$key];
            $this->assertSame(1, $template['document']['schema']);
            $clean = Page::sanitize($template['document']);
            $this->assertTrue(Page::isActive($clean), $key.' sanitized to an empty document');

            $types = [];
            $variants = [];
            foreach ($clean['sections'] as $section) {
                foreach ($section['columns'] as $column) {
                    $this->assertNotEmpty($column['widgets'], $key.' has an empty column');
                    foreach ($column['widgets'] as $widget) {
                        $types[] = $widget['type'];
                        if ($widget['type'] === 'illustration') {
                            $variants[] = $widget['props']['variant'];
                        }
                        if (in_array($widget['type'], ['stats', 'testimonials', 'pricing-compare'], true)) {
                            $this->assertSame([], $widget['props']['items'] ?? [], $key.' invented sample metrics');
                        }
                    }
                }
            }
            $this->assertContains('illustration', $types);
            $this->assertContains('stats', $types);
            $this->assertContains('features', $types);
            $this->assertContains('steps', $types);
            if ($key === 'hosting-illustrated') {
                $this->assertContains('domain-search', $types);
                $this->assertContains('wordpress', $variants);
                $this->assertContains('migration', $variants);
                $this->assertContains('panel', $variants);
                $this->assertContains('support', $variants);
            } else {
                $this->assertContains('studio', $variants);
                $this->assertContains('support', $variants);
            }
        }
    }

    public function test_previews_are_safe_deterministic_svgs(): void
    {
        $preset = BuilderLibrary::presets()['cz-banner-hero'];
        $template = BuilderLibrary::templates()['agency-illustrated'];

        $sectionSvg = BuilderLibrary::previewSection($preset['section']);
        $this->assertSame($sectionSvg, BuilderLibrary::previewSection($preset['section']));
        $this->assertStringStartsWith('<svg class="czl-pv"', $sectionSvg);
        $this->assertStringNotContainsString('<script', $sectionSvg);
        $this->assertStringNotContainsString('<text', $sectionSvg);
        $this->assertStringNotContainsString('http', $sectionSvg);
        $this->assertStringContainsString('czl-pv-art', $sectionSvg);

        $documentSvg = BuilderLibrary::previewDocument($template['document']);
        $this->assertSame($documentSvg, BuilderLibrary::previewDocument($template['document']));
        $this->assertStringStartsWith('<svg class="czl-pv"', $documentSvg);
        $this->assertStringNotContainsString('<script', $documentSvg);
        $this->assertStringNotContainsString('<text', $documentSvg);
        $this->assertStringContainsString('czl-pv-band--primary', BuilderLibrary::previewDocument(
            BuilderLibrary::templates()['hosting-illustrated']['document']
        ));
    }

    public function test_grouping_orders_hosting_agency_then_fallback(): void
    {
        $entries = [
            'classic' => ['label' => 'Classic'],
            'agency-one' => ['label' => 'Agency', 'group' => 'agency'],
            'hosting-one' => ['label' => 'Hosting', 'group' => 'hosting'],
        ];

        $grouped = BuilderLibrary::grouped($entries, 'More');

        $this->assertSame(['Hosting', 'Agency', 'More'], array_keys($grouped));
        $this->assertSame(['hosting-one'], array_keys($grouped['Hosting']));
        $this->assertSame(['agency-one'], array_keys($grouped['Agency']));
        $this->assertSame(['classic'], array_keys($grouped['More']));
    }
}
