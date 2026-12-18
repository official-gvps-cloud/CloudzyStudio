<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Full-page starter templates for the Website builder.
 *
 * Each template is a plain page document (the same shape Page::sanitize
 * accepts) assembled from section presets and widget defaults, so inserting
 * one is the exact same code path as editing by hand: sanitize on save.
 */
final class PageTemplates
{
    /**
     * @return array<string, array{label: string, description: string, accent: string, document: array<string, mixed>}>
     */
    public static function all(): array
    {
        return [
            'hosting' => [
                'label' => 'Hosting company',
                'description' => 'Hero, features, plans, steps, FAQ and a closing CTA.',
                'accent' => 'primary',
                'document' => self::document([
                    self::section('primary', 'xl', [
                        self::widget('hero', ['title' => 'Explore available services', 'subtitle' => 'Review the current catalogue and choose an option that fits.', 'button_label' => 'View plans', 'button_url' => '/client/store', 'align' => 'center', 'variant' => 'centered']),
                        self::widget('domain-search', ['title' => '', 'subtitle' => '', 'variant' => 'compact']),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('features', [
                            'title' => 'Service features', 'subtitle' => 'Add details that match your current offer.', 'variant' => 'grid',
                            'items' => [],
                        ]),
                    ]),
                    self::section('tinted', 'lg', [
                        self::widget('hosting-plans', ['title' => 'Available plans', 'subtitle' => '', 'product_type' => 'all', 'limit' => '6', 'variant' => 'cards']),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('steps', [
                            'title' => 'How to get started', 'variant' => 'default',
                            'items' => [
                                ['title' => 'Browse services', 'desc' => 'Review the available services.'],
                                ['title' => 'Choose an option', 'desc' => 'Select the option that matches your needs.'],
                                ['title' => 'Complete your order', 'desc' => 'Review your details and continue to checkout.'],
                            ],
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('faq', [
                            'title' => 'Questions and answers', 'variant' => 'simple',
                            'items' => [],
                        ]),
                    ]),
                    self::section('primary', 'md', [
                        self::widget('cta', ['title' => 'Ready to get started?', 'subtitle' => 'Choose an option to continue.', 'button_label' => 'Create an account', 'button_url' => '/client/register', 'variant' => 'plain']),
                    ]),
                ]),
            ],
            'storefront' => [
                'label' => 'Live hosting storefront',
                'description' => 'A neutral starter page with live domains, products and Docker apps.',
                'accent' => 'primary',
                'document' => self::document([
                    self::section('primary', 'xl', [
                        self::widget('hero', [
                            'title' => 'Explore our catalogue',
                            'subtitle' => 'Browse available services, domain extensions and applications.',
                            'button_label' => 'View plans',
                            'button_url' => '/client/store',
                            'align' => 'center',
                            'variant' => 'centered',
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('domain-search', ['title' => 'Find a domain', 'subtitle' => '', 'variant' => 'default']),
                    ]),
                    self::section('tinted', 'lg', [
                        self::widget('hosting-plans', ['title' => 'Available products', 'subtitle' => '', 'product_type' => 'all', 'limit' => '6', 'variant' => 'cards']),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('docker-apps', ['title' => 'Docker app catalogue', 'subtitle' => '', 'limit' => '24', 'variant' => 'showcase']),
                    ]),
                    self::section('primary', 'md', [
                        self::widget('cta', ['title' => 'Ready to continue?', 'subtitle' => '', 'button_label' => 'Create an account', 'button_url' => '/client/register', 'variant' => 'plain']),
                    ]),
                ]),
            ],
            'agency' => [
                'label' => 'Agency',
                'description' => 'Split hero, services, testimonials, stats and contact.',
                'accent' => 'accent',
                'document' => self::document([
                    self::section('default', 'xl', [
                        self::widget('hero', ['title' => 'We build brands that ship', 'subtitle' => 'Strategy, design and development under one roof.', 'button_label' => 'Start a project', 'button_url' => '/client/contact', 'align' => 'left', 'variant' => 'split']),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('features', [
                            'title' => 'What we do', 'subtitle' => '', 'variant' => 'cards',
                            'items' => [
                                ['icon' => 'ri-palette-line', 'title' => 'Brand & identity', 'desc' => 'Positioning, naming and a visual system that scales.'],
                                ['icon' => 'ri-layout-4-line', 'title' => 'Product design', 'desc' => 'Interfaces people actually enjoy using.'],
                                ['icon' => 'ri-code-s-slash-line', 'title' => 'Engineering', 'desc' => 'Build and maintain software for the web.'],
                            ],
                        ]),
                    ]),
                    self::section('tinted', 'lg', [
                        self::widget('testimonials', [
                            'title' => 'Customer testimonials', 'variant' => 'cards',
                            'items' => [],
                        ]),
                    ]),
                    self::section('default', 'md', [
                        self::widget('stats', [
                            'title' => '', 'variant' => 'row',
                            'items' => [],
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('contact-form', ['title' => 'Tell us about your project', 'subtitle' => 'Add your contact details and response expectations.', 'button_label' => 'Send message']),
                    ]),
                ]),
            ],
            'developer' => [
                'label' => 'Developer / minimal',
                'description' => 'A clean personal page: intro, tabs, gallery, newsletter.',
                'accent' => 'neutral',
                'document' => self::document([
                    self::section('default', 'xl', [
                        self::widget('hero', ['title' => 'Hi, I build tools for the web', 'subtitle' => 'Open-source developer working on small, sharp software.', 'button_label' => 'Read the blog', 'button_url' => '/client/knowledgebase', 'align' => 'left', 'variant' => 'compact']),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('tabs', [
                            'title' => 'Selected work',
                            'items' => [],
                        ]),
                    ]),
                    self::section('tinted', 'md', [
                        self::widget('newsletter', ['title' => 'Occasional updates', 'subtitle' => 'New posts and releases, no noise.', 'button_label' => 'Subscribe']),
                    ]),
                ]),
            ],
            'domains' => [
                'label' => 'Domain marketplace',
                'description' => 'Domain search with live extension pricing and a configurable FAQ.',
                'accent' => 'primary',
                'document' => self::document([
                    self::section('primary', 'xl', [
                        self::widget('heading', ['text' => 'Find your next domain', 'level' => '1', 'align' => 'center']),
                        self::widget('domain-search', ['title' => '', 'subtitle' => 'Search using the enabled domain catalogue.', 'variant' => 'default']),
                    ]),
                    self::section('default', 'md', [
                        self::widget('faq', [
                            'title' => 'Domain questions', 'variant' => 'boxed',
                            'items' => [],
                        ]),
                    ]),
                ]),
            ],
            'startup' => [
                'label' => 'Startup launch',
                'description' => 'Punchy hero, logo strip, stats, video and testimonials.',
                'accent' => 'accent',
                'document' => self::document([
                    self::section('default', 'xl', [
                        self::widget('hero', ['title' => 'Introduce your product', 'subtitle' => 'Share what it does and how people can get started.', 'button_label' => 'Get started', 'button_url' => '/client/register', 'align' => 'center', 'variant' => 'centered']),
                    ]),
                    self::section('default', 'sm', [
                        self::widget('logos', ['title' => 'Logos', 'items' => []]),
                    ]),
                    self::section('tinted', 'md', [
                        self::widget('stats', [
                            'title' => '', 'variant' => 'cards',
                            'items' => [],
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('video', ['url' => '', 'title' => 'See it in action']),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('testimonials', [
                            'title' => 'Customer testimonials', 'variant' => 'quotes',
                            'items' => [],
                        ]),
                    ]),
                ]),
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, mixed>
     */
    private static function document(array $sections): array
    {
        foreach ($sections as $index => $section) {
            $sections[$index]['id'] = 'tpl-sec-'.$index;
            foreach ($sections[$index]['columns'] as $c => $column) {
                foreach ($column['widgets'] as $w => $widget) {
                    $sections[$index]['columns'][$c]['widgets'][$w]['id'] = 'tpl-w-'.$index.'-'.$c.'-'.$w;
                }
            }
        }

        return ['schema' => 1, 'sections' => $sections];
    }

    /**
     * @param  array<int, array<string, mixed>>  $widgets
     * @return array<string, mixed>
     */
    private static function section(string $background, string $padding, array $widgets): array
    {
        return [
            'id' => '', 'layout' => 'full', 'padding' => $padding, 'background' => $background,
            'anchor' => '', 'class' => '', 'style' => [], 'motion' => 'none', 'decor' => 'none',
            'overlap' => false, 'columns' => [['width' => 12, 'widgets' => $widgets]],
        ];
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private static function widget(string $type, array $props): array
    {
        return ['id' => '', 'type' => $type, 'props' => $props, 'style' => [], 'motion' => 'none'];
    }
}
