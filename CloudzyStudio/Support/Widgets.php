<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Widget registry: the one definition of every widget type.
 *
 * Each entry drives all three consumers:
 *   - Page::sanitizeProps() (what a saved document may contain),
 *   - the Website builder inspector (which controls to render, via JSON),
 *   - the theme's page/widget.blade.php (labels and variants).
 *
 * Field types map onto the builder's control set:
 *   text | textarea | select | url | image | items | html | number
 */
final class Widgets
{
    /** Icon classes come from Remix Icon (loaded by the Studio screens). */
    public const CATEGORIES = ['Content', 'Marketing', 'Commerce'];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            /* ── Content ─────────────────────────────────────────────── */
            'heading' => [
                'label' => 'Heading',
                'icon' => 'ri-heading',
                'category' => 'Content',
                'fields' => [
                    ['key' => 'text', 'type' => 'text', 'label' => 'Text', 'max' => 200],
                    ['key' => 'level', 'type' => 'select', 'label' => 'Level', 'default' => '2', 'options' => [['1', 'H1'], ['2', 'H2'], ['3', 'H3']]],
                    ['key' => 'align', 'type' => 'select', 'label' => 'Align', 'default' => 'left', 'options' => [['left', 'Left'], ['center', 'Center'], ['right', 'Right']]],
                ],
                'variants' => ['default', 'eyebrow'],
            ],
            'text' => [
                'label' => 'Text',
                'icon' => 'ri-text',
                'category' => 'Content',
                'fields' => [
                    ['key' => 'text', 'type' => 'textarea', 'label' => 'Text', 'max' => 4000, 'rows' => 5],
                    ['key' => 'align', 'type' => 'select', 'label' => 'Align', 'default' => 'left', 'options' => [['left', 'Left'], ['center', 'Center'], ['right', 'Right']]],
                ],
            ],
            'button' => [
                'label' => 'Button',
                'icon' => 'ri-cursor-line',
                'category' => 'Content',
                'fields' => [
                    ['key' => 'label', 'type' => 'text', 'label' => 'Label', 'default' => 'Learn more', 'max' => 80],
                    ['key' => 'url', 'type' => 'url', 'label' => 'URL'],
                    ['key' => 'style', 'type' => 'select', 'label' => 'Style', 'default' => 'primary', 'options' => [['primary', 'Primary'], ['secondary', 'Secondary'], ['ghost', 'Ghost']]],
                    ['key' => 'align', 'type' => 'select', 'label' => 'Align', 'default' => 'left', 'options' => [['left', 'Left'], ['center', 'Center'], ['right', 'Right']]],
                ],
            ],
            'image' => [
                'label' => 'Image',
                'icon' => 'ri-image-line',
                'category' => 'Content',
                'fields' => [
                    ['key' => 'src', 'type' => 'image', 'label' => 'Image'],
                    ['key' => 'alt', 'type' => 'text', 'label' => 'Alt text', 'max' => 160],
                    ['key' => 'link', 'type' => 'url', 'label' => 'Link URL'],
                    ['key' => 'caption', 'type' => 'text', 'label' => 'Caption', 'max' => 240],
                    ['key' => 'object_fit', 'type' => 'select', 'label' => 'Image fit', 'default' => 'cover', 'options' => [['cover', 'Cover'], ['contain', 'Contain']]],
                    ['key' => 'width', 'type' => 'select', 'label' => 'Width', 'default' => '100', 'options' => [['auto', 'Natural'], ['25', '25%'], ['50', '50%'], ['75', '75%'], ['100', '100%']]],
                    ['key' => 'height', 'type' => 'select', 'label' => 'Height', 'default' => 'auto', 'options' => [['auto', 'Natural'], ['160', '160 px'], ['240', '240 px'], ['320', '320 px'], ['480', '480 px']]],
                ],
            ],
            'gallery' => [
                'label' => 'Gallery',
                'icon' => 'ri-gallery-line',
                'category' => 'Content',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'cols', 'type' => 'select', 'label' => 'Columns', 'default' => '3', 'options' => [['2', '2'], ['3', '3'], ['4', '4']]],
                ],
                'items' => ['keys' => ['src', 'alt'], 'max' => 12],
            ],
            'spacer' => [
                'label' => 'Spacer',
                'icon' => 'ri-subtract-line',
                'category' => 'Content',
                'fields' => [
                    ['key' => 'size', 'type' => 'select', 'label' => 'Size', 'default' => 'md', 'options' => [['none', 'None'], ['sm', 'Small'], ['md', 'Medium'], ['lg', 'Large'], ['xl', 'Extra large']]],
                ],
            ],
            'html' => [
                'label' => 'HTML',
                'icon' => 'ri-code-s-slash-line',
                'category' => 'Content',
                'fields' => [
                    ['key' => 'html', 'type' => 'html', 'label' => 'HTML', 'max' => 8000],
                ],
            ],

            /* ── Marketing ───────────────────────────────────────────── */
            'hero' => [
                'label' => 'Hero',
                'icon' => 'ri-rocket-line',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'badge_text', 'type' => 'text', 'label' => 'Badge', 'max' => 120],
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 3],
                    ['key' => 'description', 'type' => 'textarea', 'label' => 'Description', 'max' => 800, 'rows' => 3],
                    ['key' => 'button_label', 'type' => 'text', 'label' => 'Button label', 'max' => 80],
                    ['key' => 'button_url', 'type' => 'url', 'label' => 'Button URL'],
                    ['key' => 'stat_1_icon', 'type' => 'text', 'label' => 'First stat icon', 'max' => 60],
                    ['key' => 'stat_1_text', 'type' => 'text', 'label' => 'First stat', 'max' => 140],
                    ['key' => 'stat_2_icon', 'type' => 'text', 'label' => 'Second stat icon', 'max' => 60],
                    ['key' => 'stat_2_text', 'type' => 'text', 'label' => 'Second stat', 'max' => 140],
                    ['key' => 'callout_1_icon', 'type' => 'text', 'label' => 'First callout icon', 'max' => 60],
                    ['key' => 'callout_1_text', 'type' => 'text', 'label' => 'First callout', 'max' => 140],
                    ['key' => 'callout_2_icon', 'type' => 'text', 'label' => 'Second callout icon', 'max' => 60],
                    ['key' => 'callout_2_text', 'type' => 'text', 'label' => 'Second callout', 'max' => 140],
                    ['key' => 'align', 'type' => 'select', 'label' => 'Align', 'default' => 'left', 'options' => [['left', 'Left'], ['center', 'Center'], ['right', 'Right']]],
                ],
                'variants' => ['centered', 'split', 'compact'],
            ],
            'features' => [
                'label' => 'Features',
                'icon' => 'ri-layout-grid-line',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                ],
                'items' => ['keys' => ['icon', 'title', 'desc'], 'max' => 12],
                'variants' => ['grid', 'cards', 'list'],
            ],
            'steps' => [
                'label' => 'Steps',
                'icon' => 'ri-list-ordered',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                ],
                'items' => ['keys' => ['title', 'desc'], 'max' => 8],
                'variants' => ['default', 'timeline'],
            ],
            'faq' => [
                'label' => 'FAQ',
                'icon' => 'ri-question-line',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                ],
                'items' => ['keys' => ['question', 'answer'], 'max' => 20],
                'variants' => ['simple', 'boxed'],
            ],
            'cta' => [
                'label' => 'Call to action',
                'icon' => 'ri-megaphone-line',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                    ['key' => 'button_label', 'type' => 'text', 'label' => 'Button label', 'max' => 80],
                    ['key' => 'button_url', 'type' => 'url', 'label' => 'Button URL'],
                    ['key' => 'note', 'type' => 'text', 'label' => 'Note', 'max' => 200],
                ],
                'variants' => ['plain', 'box'],
            ],
            'testimonials' => [
                'label' => 'Testimonials',
                'icon' => 'ri-double-quotes-l',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                ],
                'items' => ['keys' => ['quote', 'name', 'role'], 'max' => 9],
                'variants' => ['cards', 'quotes'],
            ],
            'stats' => [
                'label' => 'Stats',
                'icon' => 'ri-bar-chart-line',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                ],
                'items' => ['keys' => ['value', 'label'], 'max' => 6],
                'variants' => ['row', 'cards'],
            ],
            'logos' => [
                'label' => 'Logos',
                'icon' => 'ri-store-2-line',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                ],
                'items' => ['keys' => ['src', 'alt'], 'max' => 10],
            ],
            'tabs' => [
                'label' => 'Tabs',
                'icon' => 'ri-layout-top-line',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                ],
                'items' => ['keys' => ['title', 'body'], 'max' => 8],
            ],
            'video' => [
                'label' => 'Video',
                'icon' => 'ri-play-circle-line',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'url', 'type' => 'url', 'label' => 'YouTube / Vimeo URL'],
                    ['key' => 'title', 'type' => 'text', 'label' => 'Caption', 'max' => 160],
                ],
            ],
            'illustration' => [
                'label' => 'Illustration',
                'icon' => 'ri-landscape-line',
                'category' => 'Marketing',
                'fields' => [
                    ['key' => 'eyebrow', 'type' => 'text', 'label' => 'Eyebrow', 'max' => 100],
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'text', 'type' => 'textarea', 'label' => 'Text', 'max' => 600, 'rows' => 3],
                    ['key' => 'button_label', 'type' => 'text', 'label' => 'Button label', 'max' => 80],
                    ['key' => 'button_url', 'type' => 'url', 'label' => 'Button URL'],
                    ['key' => 'note', 'type' => 'text', 'label' => 'Note', 'max' => 160],
                ],
                // Variant keys are stored inside saved documents: the six
                // launch names keep their exact spelling so existing pages
                // keep rendering. New artwork appends; the theme renderer
                // (views/page/illustration.blade.php) draws every key here.
                'variants' => [
                    'banner', 'panel', 'wordpress', 'migration', 'support', 'studio',
                    'cloud-servers', 'vps-rack', 'ssl-shield', 'domain-globe', 'database',
                    'security-scan', 'cdn', 'backup', 'monitoring', 'team', 'rocket', 'mail', 'checkout',
                ],
            ],

            /* ── Commerce ────────────────────────────────────────────── */
            'domain-search' => [
                'label' => 'Domain search',
                'icon' => 'ri-global-line',
                'category' => 'Commerce',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                    ['key' => 'placeholder', 'type' => 'text', 'label' => 'Search placeholder', 'default' => 'Enter your domain name...', 'max' => 120],
                ],
                'variants' => ['default', 'compact'],
            ],
            'docker-apps' => [
                'label' => 'Docker app catalogue',
                'icon' => 'ri-apps-2-line',
                'category' => 'Content',
                'fields' => [
                    ['key' => 'eyebrow', 'type' => 'text', 'label' => 'Eyebrow', 'max' => 100],
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'default' => 'Docker app catalogue', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                    ['key' => 'limit', 'type' => 'select', 'label' => 'Apps to show', 'default' => '24', 'options' => [['12', '12 apps'], ['24', '24 apps'], ['48', '48 apps'], ['96', '96 apps'], ['all', 'All apps']]],
                    ['key' => 'point_1', 'type' => 'textarea', 'label' => 'Highlight 1', 'max' => 240, 'rows' => 2],
                    ['key' => 'point_2', 'type' => 'textarea', 'label' => 'Highlight 2', 'max' => 240, 'rows' => 2],
                    ['key' => 'point_3', 'type' => 'textarea', 'label' => 'Highlight 3', 'max' => 240, 'rows' => 2],
                    ['key' => 'cta_text', 'type' => 'text', 'label' => 'Primary button', 'max' => 80],
                    ['key' => 'cta_url', 'type' => 'url', 'label' => 'Primary button URL'],
                    ['key' => 'cta2_text', 'type' => 'text', 'label' => 'Secondary button', 'max' => 80],
                    ['key' => 'cta2_url', 'type' => 'url', 'label' => 'Secondary button URL'],
                ],
                'variants' => ['showcase', 'grid', 'compact'],
            ],
            'promo-cards' => [
                'label' => 'Promotion cards',
                'icon' => 'ri-coupon-3-line',
                'category' => 'Commerce',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                ],
                'items' => ['keys' => ['title', 'subtitle', 'old_price', 'new_price', 'period', 'cta_text', 'cta_url'], 'max' => 8],
                'variants' => ['cards', 'compact'],
            ],
            'hosting-plans' => [
                'label' => 'Hosting plans',
                'icon' => 'ri-price-tag-3-line',
                'category' => 'Commerce',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                    ['key' => 'product_type', 'type' => 'select', 'label' => 'Products', 'default' => 'all', 'options' => [['all', 'All active products'], ['hosting', 'Hosting products'], ['vps', 'VPS products']]],
                    ['key' => 'limit', 'type' => 'select', 'label' => 'Plans to show', 'default' => '6', 'options' => [['3', '3 plans'], ['4', '4 plans'], ['6', '6 plans'], ['8', '8 plans']]],
                    ['key' => 'aside_icon', 'type' => 'text', 'label' => 'Aside icon', 'max' => 60],
                    ['key' => 'aside_title', 'type' => 'text', 'label' => 'Aside title', 'max' => 160],
                    ['key' => 'aside_text', 'type' => 'textarea', 'label' => 'Aside text', 'max' => 400, 'rows' => 3],
                    ['key' => 'aside_button_label', 'type' => 'text', 'label' => 'Aside button', 'max' => 80],
                    ['key' => 'aside_button_url', 'type' => 'url', 'label' => 'Aside button URL'],
                ],
                'variants' => ['cards', 'compact'],
            ],
            'pricing-compare' => [
                'label' => 'Pricing compare',
                'icon' => 'ri-table-line',
                'category' => 'Commerce',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                ],
                'items' => ['keys' => ['plan', 'price', 'features'], 'max' => 4],
            ],
            'contact-form' => [
                'label' => 'Contact form',
                'icon' => 'ri-mail-send-line',
                'category' => 'Commerce',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                    ['key' => 'button_label', 'type' => 'text', 'label' => 'Button label', 'default' => 'Send message', 'max' => 80],
                ],
            ],
            'newsletter' => [
                'label' => 'Newsletter',
                'icon' => 'ri-mail-open-line',
                'category' => 'Commerce',
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 160],
                    ['key' => 'subtitle', 'type' => 'textarea', 'label' => 'Subtitle', 'max' => 400, 'rows' => 2],
                    ['key' => 'button_label', 'type' => 'text', 'label' => 'Button label', 'default' => 'Subscribe', 'max' => 80],
                ],
            ],
        ];
    }

    /**
     * The registry in the shape the builder JS consumes.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forBuilder(): array
    {
        $out = [];
        foreach (self::all() as $type => $def) {
            $out[$type] = [
                'label' => $def['label'],
                'icon' => $def['icon'],
                'category' => $def['category'],
                'fields' => $def['fields'],
                'items' => $def['items'] ?? null,
                'variants' => $def['variants'] ?? [],
            ];
        }

        return $out;
    }

    /**
     * @return array<int, string>
     */
    public static function types(): array
    {
        return array_keys(self::all());
    }

    /**
     * @return array<int, string>
     */
    public static function variants(string $type): array
    {
        return self::all()[$type]['variants'] ?? [];
    }

    /**
     * Default props for a freshly inserted widget.
     *
     * @return array<string, mixed>
     */
    public static function defaults(string $type): array
    {
        $def = self::all()[$type] ?? null;
        if ($def === null) {
            return [];
        }
        $props = [];
        foreach ($def['fields'] as $field) {
            if (array_key_exists('default', $field)) {
                $props[$field['key']] = $field['default'];
            } elseif ($field['type'] === 'select' && ! empty($field['options'])) {
                $props[$field['key']] = $field['options'][0][0];
            } else {
                $props[$field['key']] = '';
            }
        }
        if (isset($def['variants'][0])) {
            $props['variant'] = $def['variants'][0];
        }
        if (! empty($def['items'])) {
            $blank = [];
            foreach ($def['items']['keys'] as $key) {
                $blank[$key] = '';
            }
            $props['items'] = [$blank];
        }

        return $props;
    }
}
