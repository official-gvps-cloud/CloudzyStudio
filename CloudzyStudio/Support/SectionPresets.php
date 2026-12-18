<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Ready-made sections for the Website builder's Sections tab.
 *
 * Each preset is a complete section in the same shape Page::sanitize()
 * accepts. The builder clones one, re-issues every id and inserts it at the
 * selected position; the document is then saved through the normal path.
 */
final class SectionPresets
{
    /**
     * @return array<string, array{label: string, description: string, icon: string, section: array<string, mixed>}>
     */
    public static function all(): array
    {
        return [
            'hero-domain' => [
                'label' => 'Hero + domain search',
                'description' => 'Headline, supporting line and a live domain search.',
                'icon' => 'ri-rocket-line',
                'section' => self::section('primary', 'xl', [
                    self::widget('hero', [
                        'title' => 'Find a service that fits',
                        'subtitle' => 'Explore the available services and domain options.',
                        'button_label' => 'View plans',
                        'button_url' => '/client/store',
                        'align' => 'center',
                        'variant' => 'centered',
                    ]),
                    self::widget('domain-search', ['title' => '', 'subtitle' => '', 'variant' => 'compact']),
                ]),
            ],
            'features-grid' => [
                'label' => 'Feature grid',
                'description' => 'Three benefits with icons, titles and short copy.',
                'icon' => 'ri-layout-grid-line',
                'section' => self::section('default', 'lg', [
                    self::widget('features', [
                        'title' => 'Service features',
                        'subtitle' => 'Add details that match your current offer.',
                        'variant' => 'grid',
                        'items' => [],
                    ]),
                ]),
            ],
            'plans' => [
                'label' => 'Hosting plans',
                'description' => 'Your live product catalogue as plan cards.',
                'icon' => 'ri-price-tag-3-line',
                'section' => self::section('tinted', 'lg', [
                    self::widget('hosting-plans', ['title' => 'Available plans', 'subtitle' => '', 'variant' => 'cards']),
                ]),
            ],
            'docker-apps' => [
                'label' => 'Docker app catalogue',
                'description' => 'Show sellable apps from the live Panelica catalogue.',
                'icon' => 'ri-apps-2-line',
                'section' => self::section('default', 'lg', [
                    self::widget('docker-apps', [
                        'title' => 'Docker app catalogue',
                        'subtitle' => '',
                        'limit' => '24',
                        'variant' => 'showcase',
                    ]),
                ]),
            ],
            'promotions' => [
                'label' => 'Promotion cards',
                'description' => 'Add the current offer details and prices supplied by your business.',
                'icon' => 'ri-coupon-3-line',
                'section' => self::section('tinted', 'lg', [
                    self::widget('promo-cards', ['title' => 'Current offers', 'items' => [], 'variant' => 'cards']),
                ]),
            ],
            'steps' => [
                'label' => 'Three steps',
                'description' => 'How it works, as numbered steps.',
                'icon' => 'ri-list-ordered',
                'section' => self::section('default', 'lg', [
                    self::widget('steps', [
                        'title' => 'Getting started',
                        'variant' => 'default',
                        'items' => [
                            ['title' => 'Browse services', 'desc' => 'Review the available services.'],
                            ['title' => 'Choose an option', 'desc' => 'Select the option that matches your needs.'],
                            ['title' => 'Complete your order', 'desc' => 'Review your details and continue to checkout.'],
                        ],
                    ]),
                ]),
            ],
            'faq' => [
                'label' => 'FAQ',
                'description' => 'Common questions in an accordion.',
                'icon' => 'ri-question-line',
                'section' => self::section('default', 'lg', [
                    self::widget('faq', [
                        'title' => 'Questions, answered',
                        'variant' => 'simple',
                        'items' => [],
                    ]),
                ]),
            ],
            'cta' => [
                'label' => 'Call to action',
                'description' => 'A closing banner with one button.',
                'icon' => 'ri-megaphone-line',
                'section' => self::section('primary', 'md', [
                    self::widget('cta', [
                        'title' => 'Ready to get started?',
                        'subtitle' => 'Choose an option to continue.',
                        'button_label' => 'Create an account',
                        'button_url' => '/client/register',
                        'variant' => 'plain',
                    ]),
                ]),
            ],
            'testimonials' => [
                'label' => 'Testimonial wall',
                'description' => 'Social proof in cards.',
                'icon' => 'ri-double-quotes-l',
                'section' => self::section('tinted', 'lg', [
                    self::widget('testimonials', [
                        'title' => 'Customer testimonials',
                        'variant' => 'cards',
                        'items' => [],
                    ]),
                ]),
            ],
            'stats' => [
                'label' => 'Stats band',
                'description' => 'Big numbers to build trust.',
                'icon' => 'ri-bar-chart-line',
                'section' => self::section('dark', 'md', [
                    self::widget('stats', [
                            'title' => '',
                            'variant' => 'row',
                            'items' => [],
                    ]),
                ]),
            ],
            'media-text' => [
                'label' => 'Two-column media + text',
                'description' => 'Image on one side, copy and a button on the other.',
                'icon' => 'ri-layout-row-line',
                'section' => [
                    'id' => 'preset-section',
                    'layout' => 'half',
                    'padding' => 'lg',
                    'background' => 'default',
                    'anchor' => '',
                    'class' => '',
                    'style' => [],
                    'columns' => [
                        ['width' => 6, 'widgets' => [
                            self::widget('heading', ['text' => 'About your services', 'level' => '2', 'align' => 'left']),
                            self::widget('text', ['text' => 'Add details about the services and features you offer.', 'align' => 'left']),
                            self::widget('button', ['label' => 'View available services', 'url' => '/client/store', 'style' => 'ghost', 'align' => 'left']),
                        ]],
                        ['width' => 6, 'widgets' => [
                            self::widget('image', ['src' => '', 'alt' => 'Dashboard preview']),
                        ]],
                    ],
                ],
            ],
            'logo-strip' => [
                'label' => 'Logo strip',
                'description' => 'Add partner or customer logos in a single row.',
                'icon' => 'ri-building-2-line',
                'section' => self::section('default', 'md', [
                    self::widget('logos', [
                        'title' => 'Customers and partners',
                        'items' => [],
                    ]),
                ]),
            ],
            'gallery' => [
                'label' => 'Image gallery',
                'description' => 'A responsive gallery with images you choose.',
                'icon' => 'ri-gallery-line',
                'section' => self::section('default', 'lg', [
                    self::widget('gallery', [
                        'title' => 'Gallery',
                        'cols' => '3',
                        'items' => [],
                    ]),
                ]),
            ],
            'video-feature' => [
                'label' => 'Video feature',
                'description' => 'Copy and a YouTube or Vimeo video side by side.',
                'icon' => 'ri-play-circle-line',
                'section' => [
                    'id' => 'preset-section',
                    'layout' => 'half',
                    'padding' => 'lg',
                    'background' => 'default',
                    'anchor' => '',
                    'class' => '',
                    'style' => [],
                    'columns' => [
                        ['width' => 6, 'widgets' => [
                            self::widget('heading', ['text' => 'Video', 'level' => '2', 'align' => 'left']),
                            self::widget('text', ['text' => 'Add a short introduction to your video.', 'align' => 'left']),
                        ]],
                        ['width' => 6, 'widgets' => [
                            self::widget('video', ['url' => '', 'title' => '']),
                        ]],
                    ],
                ],
            ],
            'contact-info' => [
                'label' => 'Contact and information',
                'description' => 'Introductory copy beside the PNLCS contact form.',
                'icon' => 'ri-customer-service-2-line',
                'section' => [
                    'id' => 'preset-section',
                    'layout' => 'half',
                    'padding' => 'lg',
                    'background' => 'tinted',
                    'anchor' => '',
                    'class' => '',
                    'style' => [],
                    'columns' => [
                        ['width' => 6, 'widgets' => [
                            self::widget('heading', ['text' => 'Talk to our team', 'level' => '2', 'align' => 'left']),
                            self::widget('text', ['text' => 'Have a question about a plan? Send a message using the form.', 'align' => 'left']),
                        ]],
                        ['width' => 6, 'widgets' => [
                            self::widget('contact-form', [
                                'title' => 'Contact us',
                                'subtitle' => '',
                                'button_label' => 'Send message',
                            ]),
                        ]],
                    ],
                ],
            ],
            'pricing-compare' => [
                'label' => 'Pricing comparison',
                'description' => 'Plans side by side with feature lists.',
                'icon' => 'ri-table-line',
                'section' => self::section('default', 'lg', [
                    self::widget('pricing-compare', [
                        'title' => 'Compare plans',
                        'subtitle' => 'Enter the current prices and included features for each plan.',
                        'items' => [],
                    ]),
                ]),
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $widgets
     * @return array<string, mixed>
     */
    private static function section(string $background, string $padding, array $widgets): array
    {
        return [
            'id' => 'preset-section',
            'layout' => 'full',
            'padding' => $padding,
            'background' => $background,
            'anchor' => '',
            'class' => '',
            'style' => [],
            'columns' => [['width' => 12, 'widgets' => $widgets]],
        ];
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private static function widget(string $type, array $props): array
    {
        return ['id' => 'preset-'.$type, 'type' => $type, 'props' => $props, 'style' => []];
    }
}
