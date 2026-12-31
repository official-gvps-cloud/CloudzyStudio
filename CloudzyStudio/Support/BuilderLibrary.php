<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * The illustrated builder library: hosting- and agency-themed section
 * presets and starter templates built around the `illustration` widget's
 * original SVG artwork (animated banner, control panel, WordPress split,
 * migration scene, support desk and studio banner).
 *
 * Every composition is a plain page document in the exact shape
 * Page::sanitize() accepts and the Website builder's JSON maps consume, so
 * inserting one reuses the normal edit → save path. Entries carry a `group`
 * (hosting / agency) and are rendered with schematic wireframe previews
 * generated here, so the sidebar preview can never drift from the data.
 *
 * This class is additive: it never replaces the shipped SectionPresets or
 * PageTemplates, it extends them in the builder's sidebar.
 */
final class BuilderLibrary
{
    /** Group keys in sidebar order, with their panel headings. */
    public const GROUPS = ['hosting' => 'Hosting', 'agency' => 'Agency'];

    /**
     * Illustrated section presets, keyed for the `data-cz-section-preset`
     * attribute. Extra keys (`group`) are ignored by the builder JS.
     *
     * @return array<string, array{label: string, description: string, icon: string, group: string, section: array<string, mixed>}>
     */
    public static function presets(): array
    {
        return [
            'cz-banner-hero' => [
                'label' => 'Illustrated banner hero',
                'description' => 'Animated layered banner scene with an editable headline and button.',
                'icon' => 'ri-landscape-line',
                'group' => 'hosting',
                'section' => self::section('primary', 'xl', [
                    self::illustration('banner', [
                        'eyebrow' => 'Cloud hosting',
                        'title' => 'Your sites, on fast servers',
                        'text' => 'Launch on hardware built for speed. We migrate your existing sites, keep every stack patched and back everything up — so you can stay focused on the work that matters.',
                        'button_label' => 'Browse plans',
                        'button_url' => '/client/store',
                    ]),
                ]),
            ],
            'cz-domain-banner' => [
                'label' => 'Domain finder banner',
                'description' => 'Banner artwork above the live domain search with catalogue pricing.',
                'icon' => 'ri-global-line',
                'group' => 'hosting',
                'section' => self::section('default', 'lg', [
                    self::illustration('banner', [
                        'eyebrow' => 'Domains',
                        'title' => 'Claim a name for your next idea',
                    ]),
                    self::widget('domain-search', [
                        'title' => '',
                        'subtitle' => 'Live availability and transparent pricing on every domain we offer.',
                        'variant' => 'default',
                    ]),
                ]),
            ],
            'cz-wordpress-split' => [
                'label' => 'WordPress hosting split',
                'description' => 'WordPress migration artwork beside the managed-hosting benefits.',
                'icon' => 'ri-wordpress-line',
                'group' => 'hosting',
                'section' => self::section('default', 'lg', [], [
                    [6, [
                        self::illustration('wordpress', [
                            'eyebrow' => 'WordPress hosting',
                            'title' => 'From first post to full site',
                            'text' => 'Managed WordPress with automatic updates, staging and one-click restores — tuned for speed from the very first click.',
                            'button_label' => 'See WordPress plans',
                            'button_url' => '/client/store',
                        ]),
                    ]],
                    [6, [
                        self::widget('features', [
                            'title' => '',
                            'subtitle' => '',
                            'variant' => 'list',
                            'items' => [
                                ['icon' => 'ri-shield-check-line', 'title' => 'Hardened core', 'desc' => 'Automatic updates and malware scans.'],
                                ['icon' => 'ri-equalizer-line', 'title' => 'Tuned stack', 'desc' => 'PHP, caching and CDN defaults for WordPress.'],
                                ['icon' => 'ri-history-line', 'title' => 'One-click restore', 'desc' => 'Staging and backups built into the panel.'],
                            ],
                        ]),
                    ]],
                ]),
            ],
            'cz-migration-steps' => [
                'label' => 'Migration steps',
                'description' => 'Animated migration scene over a four-step timeline.',
                'icon' => 'ri-switch-line',
                'group' => 'hosting',
                'section' => self::section('default', 'lg', [
                    self::illustration('migration', [
                        'eyebrow' => 'Zero-drama moves',
                        'title' => 'We bring your sites over',
                        'text' => 'Switch hosts without the downtime drama. Our team transfers your sites and tests everything before anything goes live.',
                    ]),
                    self::widget('steps', [
                        'title' => 'Migration, step by step',
                        'variant' => 'timeline',
                        'items' => [
                            ['title' => 'Pick a plan', 'desc' => 'Choose the service that matches the workloads you move.'],
                            ['title' => 'Request the move', 'desc' => 'Send the current host details from the client area.'],
                            ['title' => 'We copy and test', 'desc' => 'Files, databases and mail are staged and checked.'],
                            ['title' => 'Switch over', 'desc' => 'Names point to the new home once you approve.'],
                        ],
                    ]),
                ]),
            ],
            'cz-control-panel' => [
                'label' => 'Control panel showcase',
                'description' => 'Control panel artwork beside the dashboard highlights.',
                'icon' => 'ri-dashboard-3-line',
                'group' => 'hosting',
                'section' => self::section('tinted', 'lg', [], [
                    [6, [
                        self::illustration('panel', [
                            'eyebrow' => 'The control panel',
                            'title' => 'Everything in one place',
                            'text' => 'Launch apps, watch usage and reach support — all without leaving the dashboard.',
                        ]),
                    ]],
                    [6, [
                        self::widget('features', [
                            'title' => '',
                            'subtitle' => '',
                            'variant' => 'list',
                            'items' => [
                                ['icon' => 'ri-flashlight-line', 'title' => 'One-click apps', 'desc' => 'Deploy Docker apps from the catalogue.'],
                                ['icon' => 'ri-pulse-line', 'title' => 'Live metrics', 'desc' => 'Traffic and resource graphs per service.'],
                                ['icon' => 'ri-lock-2-line', 'title' => 'SSL in a click', 'desc' => 'Issue and renew certificates from the panel.'],
                            ],
                        ]),
                    ]],
                ]),
            ],
            'cz-support-desk' => [
                'label' => 'Support desk split',
                'description' => 'Support artwork with the contact form one column away.',
                'icon' => 'ri-customer-service-2-line',
                'group' => 'hosting',
                'section' => self::section('default', 'lg', [], [
                    [6, [
                        self::illustration('support', [
                            'eyebrow' => 'Support',
                            'title' => 'Real humans, ready to help',
                            'text' => 'Send a message or open a ticket — questions reach the team directly, and answers come from people who know the platform.',
                            'button_label' => 'Contact support',
                            'button_url' => '/client/contact',
                        ]),
                    ]],
                    [6, [
                        self::widget('contact-form', [
                            'title' => 'Ask the team',
                            'subtitle' => '',
                            'button_label' => 'Send message',
                        ]),
                    ]],
                ]),
            ],
            'cz-stats-band' => [
                'label' => 'Stat counter band',
                'description' => 'Four numbers you keep honest, carried on a dark band.',
                'icon' => 'ri-bar-chart-grouped-line',
                'group' => 'hosting',
                'section' => self::section('dark', 'md', [
                    self::widget('stats', [
                        'title' => '',
                        'variant' => 'row',
                        'items' => [
                            ['value' => '', 'label' => 'Uptime last year'],
                            ['value' => '', 'label' => 'Sites we host'],
                            ['value' => '', 'label' => 'Tickets answered'],
                            ['value' => '', 'label' => 'Years in business'],
                        ],
                    ]),
                ]),
            ],
            'cz-faq-accordion' => [
                'label' => 'FAQ accordion',
                'description' => 'Boxed questions that settle the doubts before checkout.',
                'icon' => 'ri-question-answer-line',
                'group' => 'hosting',
                'section' => self::section('default', 'lg', [
                    self::widget('faq', [
                        'title' => 'Questions people ask first',
                        'subtitle' => 'If yours is missing, the support desk answers it in minutes.',
                        'variant' => 'boxed',
                        'items' => [
                            ['question' => 'How fast is my service ready?', 'answer' => 'Most plans provision automatically the moment payment lands; custom VPS images take minutes more.'],
                            ['question' => 'Can you move my sites for me?', 'answer' => 'Yes — send the current host details from the client area and the migration team stages and tests everything before the switch-over.'],
                            ['question' => 'What happens when I renew?', 'answer' => 'Services renew automatically for the same period; a cancellation request from the client area stops the next invoice.'],
                            ['question' => 'Is a backup included?', 'answer' => 'Backups come with the larger plans and can be added to the rest; the control panel shows the schedule for your service.'],
                            ['question' => 'Where do I get help?', 'answer' => 'Open a ticket in the client area or write from the contact page — both reach the same team.'],
                        ],
                    ]),
                ]),
            ],
            'cz-pricing-table' => [
                'label' => 'Pricing table',
                'description' => 'Three tiers side by side with a closing call to action.',
                'icon' => 'ri-price-tag-3-line',
                'group' => 'hosting',
                'section' => self::section('default', 'lg', [
                    self::widget('pricing-compare', [
                        'title' => 'Simple plans, real prices',
                        'subtitle' => 'The same platform on every tier — more room and more hands as you grow.',
                        'items' => [
                            ['plan' => 'Starter', 'price' => '$4.90 /mo', 'features' => 'One site|10 GB storage|Free SSL|Weekly backups'],
                            ['plan' => 'Growth', 'price' => '$9.90 /mo', 'features' => 'Five sites|50 GB storage|Free SSL and CDN|Daily backups'],
                            ['plan' => 'Scale', 'price' => '$19.90 /mo', 'features' => 'Unlimited sites|120 GB storage|Priority support|On-demand backups'],
                        ],
                    ]),
                    self::widget('cta', [
                        'title' => '',
                        'subtitle' => 'Every plan migrates your first site for free.',
                        'button_label' => 'Pick a plan',
                        'button_url' => '/client/store',
                        'variant' => 'plain',
                    ]),
                ]),
            ],
            'cz-newsletter-cta' => [
                'label' => 'Newsletter invite',
                'description' => 'Envelope artwork beside the signup form.',
                'icon' => 'ri-mail-open-line',
                'group' => 'hosting',
                'section' => self::section('tinted', 'lg', [], [
                    [6, [
                        self::illustration('mail', [
                            'eyebrow' => 'Stay in the loop',
                            'title' => 'One useful email a month',
                            'text' => 'Release notes, maintenance windows and short guides — no noise, unsubscribe anytime.',
                        ]),
                    ]],
                    [6, [
                        self::widget('newsletter', [
                            'title' => '',
                            'subtitle' => 'Delivered to your inbox, never sold onward.',
                            'button_label' => 'Subscribe',
                        ]),
                    ]],
                ]),
            ],
            'cz-contact-split' => [
                'label' => 'Contact split',
                'description' => 'The form next to the details people look for first.',
                'icon' => 'ri-contacts-book-2-line',
                'group' => 'hosting',
                'section' => self::section('default', 'lg', [], [
                    [6, [
                        self::widget('contact-form', [
                            'title' => 'Write to the team',
                            'subtitle' => 'Tell us what you run and what you need; a person answers.',
                            'button_label' => 'Send message',
                        ]),
                    ]],
                    [6, [
                        self::illustration('team', [
                            'eyebrow' => 'Support',
                            'title' => 'People who know the platform',
                            'text' => 'Tickets reach the engineers who work on the servers every day — not a script.',
                            'button_label' => 'Open a ticket',
                            'button_url' => '/client/tickets',
                        ]),
                    ]],
                ]),
            ],
            'cz-studio-banner' => [
                'label' => 'Agency banner',
                'description' => 'Animated studio scene behind your agency promise.',
                'icon' => 'ri-pen-nib-line',
                'group' => 'agency',
                'section' => self::section('default', 'xl', [
                    self::illustration('studio', [
                        'eyebrow' => 'Design studio',
                        'title' => 'Brands, sites and launches',
                        'text' => 'We design brands and build websites that move businesses forward — from the first sketch to launch day.',
                        'button_label' => 'Start a project',
                        'button_url' => '/client/contact',
                    ]),
                ]),
            ],
            'cz-service-cards' => [
                'label' => 'Service cards',
                'description' => 'Six illustrated service cards for agency offers.',
                'icon' => 'ri-layout-grid-line',
                'group' => 'agency',
                'section' => self::section('tinted', 'lg', [
                    self::widget('features', [
                        'title' => 'What we do',
                        'subtitle' => 'Six ways we help brands grow — from identity to ongoing care.',
                        'variant' => 'cards',
                        'items' => [
                            ['icon' => 'ri-palette-line', 'title' => 'Brand & identity', 'desc' => 'Positioning, naming and a visual system that scales.'],
                            ['icon' => 'ri-layout-4-line', 'title' => 'Web design', 'desc' => 'Interfaces people actually enjoy using.'],
                            ['icon' => 'ri-code-s-slash-line', 'title' => 'Development', 'desc' => 'Build and maintain software for the web.'],
                            ['icon' => 'ri-search-line', 'title' => 'SEO & content', 'desc' => 'Get found and keep readers with useful pages.'],
                            ['icon' => 'ri-smartphone-line', 'title' => 'Product & mobile', 'desc' => 'From prototype to store-ready applications.'],
                            ['icon' => 'ri-lifebuoy-line', 'title' => 'Care plans', 'desc' => 'Updates, monitoring and a team on call.'],
                        ],
                    ]),
                ]),
            ],
            'cz-benefits-stats' => [
                'label' => 'Benefits and stats',
                'description' => 'Benefit grid plus a stats band you fill with real numbers.',
                'icon' => 'ri-bar-chart-grouped-line',
                'group' => 'agency',
                'section' => self::section('default', 'lg', [
                    self::widget('features', [
                        'title' => 'Why teams pick us',
                        'subtitle' => 'A process you can plan around, senior people on the work, pricing with no surprises.',
                        'variant' => 'grid',
                        'items' => [
                            ['icon' => 'ri-route-line', 'title' => 'A clear process', 'desc' => 'Discovery to launch with reviews you can plan around.'],
                            ['icon' => 'ri-user-star-line', 'title' => 'Senior hands', 'desc' => 'The people in the pitch do the work.'],
                            ['icon' => 'ri-money-dollar-circle-line', 'title' => 'Plain pricing', 'desc' => 'Scoped proposals, no surprise invoices.'],
                        ],
                    ]),
                    self::widget('stats', [
                        'title' => '',
                        'variant' => 'row',
                        'items' => [],
                    ]),
                ]),
            ],
            'cz-reviews-carousel' => [
                'label' => 'Reviews wall',
                'description' => 'Quote cards with names you can swap for real customers.',
                'icon' => 'ri-double-quotes-l',
                'group' => 'agency',
                'section' => self::section('tinted', 'lg', [
                    self::widget('testimonials', [
                        'title' => 'What clients say',
                        'subtitle' => 'Three stories beat a wall of logos — swap in your own words.',
                        'variant' => 'cards',
                        'items' => [
                            ['quote' => 'Our store loads twice as fast since the move, and the migration did not cost us a single order.', 'name' => 'M. Keller', 'role' => 'Shop owner'],
                            ['quote' => 'They answered on a Friday evening and had the fix staged before Monday.', 'name' => 'R. Aydın', 'role' => 'Product lead'],
                            ['quote' => 'The first studio where the people in the pitch actually did the work.', 'name' => 'S. Novak', 'role' => 'Marketing director'],
                        ],
                    ]),
                ]),
            ],
            'cz-team-grid' => [
                'label' => 'Team grid',
                'description' => 'Team artwork above the people card grid.',
                'icon' => 'ri-team-line',
                'group' => 'agency',
                'section' => self::section('default', 'lg', [
                    self::illustration('team', [
                        'eyebrow' => 'The team',
                        'title' => 'Small team, senior hands',
                        'text' => 'Everyone who answers a brief has shipped the thing you are buying.',
                    ]),
                    self::widget('features', [
                        'title' => '',
                        'subtitle' => '',
                        'variant' => 'cards',
                        'items' => [
                            ['icon' => 'ri-compass-3-line', 'title' => 'Strategy', 'desc' => 'Positioning and a plan you can hold us to.'],
                            ['icon' => 'ri-palette-line', 'title' => 'Design', 'desc' => 'Identity and interfaces that age well.'],
                            ['icon' => 'ri-code-s-slash-line', 'title' => 'Build', 'desc' => 'Reviewed increments, staging from day one.'],
                            ['icon' => 'ri-lifebuoy-line', 'title' => 'Care', 'desc' => 'Monitoring, updates and a named contact.'],
                        ],
                    ]),
                ]),
            ],
        ];
    }

    /**
     * Illustrated starter templates, keyed for the `data-cz-page-template`
     * attributes. `accent` stays within the values the existing templates use.
     *
     * @return array<string, array{label: string, description: string, accent: string, group: string, document: array<string, mixed>}>
     */
    public static function templates(): array
    {
        return [
            'hosting-illustrated' => [
                'label' => 'Hosting · Illustrated',
                'description' => 'Banner hero, domain finder, service cards, cloud and VPS splits, WordPress, migration, SSL, control panel, backups, stats, FAQ, monitoring and support.',
                'accent' => 'primary',
                'group' => 'hosting',
                'document' => self::document([
                    self::section('primary', 'xl', [
                        self::illustration('banner', [
                            'eyebrow' => 'Cloud hosting',
                            'title' => 'Your sites, on fast servers',
                            'text' => 'Fast, managed hosting for sites of every size. We migrate your existing sites, keep every stack patched, backed up and online.',
                            'button_label' => 'Browse plans',
                            'button_url' => '/client/store',
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('domain-search', [
                            'title' => 'Find a domain',
                            'subtitle' => 'Live availability and transparent pricing — search your next name now.',
                            'variant' => 'default',
                        ]),
                    ]),
                    self::section('tinted', 'lg', [
                        self::widget('features', [
                            'title' => 'Service features',
                            'subtitle' => 'Everything you need to launch and grow, in one place.',
                            'variant' => 'cards',
                            'items' => [
                                ['icon' => 'ri-server-line', 'title' => 'Managed hosting', 'desc' => 'We keep the stack patched and tuned.'],
                                ['icon' => 'ri-cloud-line', 'title' => 'Cloud VPS', 'desc' => 'Root access when you want the wheel.'],
                                ['icon' => 'ri-global-line', 'title' => 'Domains', 'desc' => 'Search, transfer and manage in one place.'],
                                ['icon' => 'ri-wordpress-line', 'title' => 'WordPress', 'desc' => 'Staging, updates and one-click restores.'],
                                ['icon' => 'ri-apps-2-line', 'title' => 'Docker apps', 'desc' => 'Launch catalogue apps in seconds.'],
                                ['icon' => 'ri-switch-line', 'title' => 'Migrations', 'desc' => 'We move sites from your current host.'],
                            ],
                        ]),
                    ]),
                    self::section('default', 'lg', [], [
                        [6, [
                            self::illustration('cloud-servers', [
                                'eyebrow' => 'The platform',
                                'title' => 'Cloud that carries the load',
                                'text' => 'Your sites sit on a cloud platform that scales with traffic — no big-traffic panic, no surprise capacity planning.',
                            ]),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '',
                                'subtitle' => '',
                                'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-cloud-line', 'title' => 'Scales with traffic', 'desc' => 'Spiky launches handled without a call.'],
                                    ['icon' => 'ri-server-line', 'title' => 'Fast NVMe storage', 'desc' => 'Databases and media stay quick.'],
                                    ['icon' => 'ri-shield-keyhole-line', 'title' => 'Isolated per account', 'desc' => 'Your resources stay yours.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('tinted', 'lg', [], [
                        [6, [
                            self::illustration('vps-rack', [
                                'eyebrow' => 'Cloud VPS',
                                'title' => 'Root access when you want it',
                                'text' => 'Dedicated resources, full control and a console in the panel — VPS without the babysitting.',
                                'button_label' => 'See VPS plans',
                                'button_url' => '/client/store',
                            ]),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '',
                                'subtitle' => '',
                                'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-terminal-line', 'title' => 'Full root access', 'desc' => 'Install what your stack needs.'],
                                    ['icon' => 'ri-cpu-line', 'title' => 'Reserved resources', 'desc' => 'CPU and RAM are yours alone.'],
                                    ['icon' => 'ri-snapshot-line', 'title' => 'Snapshots', 'desc' => 'Capture and restore the whole machine.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('default', 'lg', [], [
                        [6, [
                            self::illustration('wordpress', [
                                'eyebrow' => 'WordPress hosting',
                                'title' => 'From first post to full site',
                                'text' => 'A plain page becomes a living site: automatic updates, staging and restores built in.',
                                'button_label' => 'See WordPress plans',
                                'button_url' => '/client/store',
                            ]),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '',
                                'subtitle' => '',
                                'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-shield-check-line', 'title' => 'Hardened core', 'desc' => 'Automatic updates and malware scans.'],
                                    ['icon' => 'ri-equalizer-line', 'title' => 'Tuned stack', 'desc' => 'PHP, caching and CDN defaults for WordPress.'],
                                    ['icon' => 'ri-history-line', 'title' => 'One-click restore', 'desc' => 'Staging and backups built into the panel.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('default', 'lg', [
                        self::illustration('migration', [
                            'eyebrow' => 'Zero-drama moves',
                            'title' => 'We bring your sites over',
                            'text' => 'From sign-up to switch-over, our migration team handles the heavy lifting — files, databases and mail.',
                        ]),
                        self::widget('steps', [
                            'title' => 'Migration, step by step',
                            'variant' => 'timeline',
                            'items' => [
                                ['title' => 'Pick a plan', 'desc' => 'Choose the service that matches the workloads you move.'],
                                ['title' => 'Request the move', 'desc' => 'Send the current host details from the client area.'],
                                ['title' => 'We copy and test', 'desc' => 'Files, databases and mail are staged and checked.'],
                                ['title' => 'Switch over', 'desc' => 'Names point to the new home once you approve.'],
                            ],
                        ]),
                    ]),
                    self::section('tinted', 'lg', [], [
                        [6, [
                            self::illustration('ssl-shield', [
                                'eyebrow' => 'Certificates',
                                'title' => 'HTTPS by default',
                                'text' => 'Certificates are issued and renewed on their own, on every domain in the panel — no setup, no expiry panic.',
                            ]),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '',
                                'subtitle' => '',
                                'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-lock-2-line', 'title' => 'Free on every plan', 'desc' => 'No certificate line item, ever.'],
                                    ['icon' => 'ri-refresh-line', 'title' => 'Auto-renewal', 'desc' => 'Renewed days before they could lapse.'],
                                    ['icon' => 'ri-shield-check-line', 'title' => 'One-click issue', 'desc' => 'From the panel for any hosted domain.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('tinted', 'lg', [], [
                        [6, [
                            self::illustration('panel', [
                                'eyebrow' => 'The control panel',
                                'title' => 'Everything in one place',
                                'text' => 'Launch apps, watch usage and reach support — all without leaving the dashboard.',
                            ]),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '',
                                'subtitle' => '',
                                'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-flashlight-line', 'title' => 'One-click apps', 'desc' => 'Deploy Docker apps from the catalogue.'],
                                    ['icon' => 'ri-pulse-line', 'title' => 'Live metrics', 'desc' => 'Traffic and resource graphs per service.'],
                                    ['icon' => 'ri-lock-2-line', 'title' => 'SSL in a click', 'desc' => 'Issue and renew certificates from the panel.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('default', 'lg', [], [
                        [6, [
                            self::illustration('backup', [
                                'eyebrow' => 'Backups and data',
                                'title' => 'Rest points, not regrets',
                                'text' => 'Scheduled backups plus on-demand snapshots; restore a file, a database or the whole service from the panel.',
                            ]),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '',
                                'subtitle' => '',
                                'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-database-2-line', 'title' => 'Managed databases', 'desc' => 'Tuned MariaDB with daily dumps.'],
                                    ['icon' => 'ri-history-line', 'title' => 'Point-in-time restore', 'desc' => 'Roll a site back to this morning.'],
                                    ['icon' => 'ri-global-line', 'title' => 'Edge CDN', 'desc' => 'Static assets served close to visitors.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('dark', 'md', [
                        self::widget('stats', ['title' => '', 'variant' => 'row', 'items' => []]),
                    ]),
                    self::section('default', 'lg', [
                        self::illustration('monitoring', [
                            'eyebrow' => 'Watched around the clock',
                            'title' => 'Uptime is a habit, not a promise',
                            'text' => 'Services are monitored from several networks; when something drifts, the on-call engineer usually knows before you do.',
                        ]),
                        self::widget('faq', [
                            'title' => 'Quick answers',
                            'subtitle' => '',
                            'variant' => 'boxed',
                            'items' => [
                                ['question' => 'Do you really migrate sites for free?', 'answer' => 'Yes — request the move from the client area and the migration team copies and tests everything before switch-over.'],
                                ['question' => 'What if I outgrow my plan?', 'answer' => 'Upgrades apply without a reinstall; the panel prorates the difference on the next invoice.'],
                                ['question' => 'Where does my data live?', 'answer' => 'In the data centre you pick at checkout; backups stay in the same region.'],
                            ],
                        ]),
                    ]),
                    self::section('default', 'lg', [], [
                        [6, [
                            self::illustration('support', [
                                'eyebrow' => 'Support',
                                'title' => 'Real humans, ready to help',
                                'text' => 'Route questions to your team with the form on the right or the client area tickets.',
                                'button_label' => 'Contact support',
                                'button_url' => '/client/contact',
                            ]),
                        ]],
                        [6, [
                            self::widget('contact-form', [
                                'title' => 'Ask the team',
                                'subtitle' => '',
                                'button_label' => 'Send message',
                            ]),
                        ]],
                    ]),
                    self::section('primary', 'md', [
                        self::widget('cta', [
                            'title' => 'Ready to launch?',
                            'subtitle' => 'Pick a plan and we will handle the rest.',
                            'button_label' => 'Create an account',
                            'button_url' => '/client/register',
                            'variant' => 'plain',
                        ]),
                    ]),
                ]),
            ],
            'agency-illustrated' => [
                'label' => 'Agency · Illustrated',
                'description' => 'Studio banner, service cards, process, benefits, team grid, stats band, reviews, FAQ, support split and contact.',
                'accent' => 'accent',
                'group' => 'agency',
                'document' => self::document([
                    self::section('default', 'xl', [
                        self::illustration('studio', [
                            'eyebrow' => 'Design studio',
                            'title' => 'Brands, sites and launches',
                            'text' => 'One senior team from first sketch to shipped product — strategy, design and build under one roof.',
                            'button_label' => 'Start a project',
                            'button_url' => '/client/contact',
                        ]),
                    ]),
                    self::section('tinted', 'lg', [
                        self::widget('features', [
                            'title' => 'What we do',
                            'subtitle' => 'Services that cover the full journey: brand, site, product and care.',
                            'variant' => 'cards',
                            'items' => [
                                ['icon' => 'ri-palette-line', 'title' => 'Brand & identity', 'desc' => 'Positioning, naming and a visual system that scales.'],
                                ['icon' => 'ri-layout-4-line', 'title' => 'Web design', 'desc' => 'Interfaces people actually enjoy using.'],
                                ['icon' => 'ri-code-s-slash-line', 'title' => 'Development', 'desc' => 'Build and maintain software for the web.'],
                                ['icon' => 'ri-search-line', 'title' => 'SEO & content', 'desc' => 'Get found and keep readers with useful pages.'],
                                ['icon' => 'ri-smartphone-line', 'title' => 'Product & mobile', 'desc' => 'From prototype to store-ready applications.'],
                                ['icon' => 'ri-lifebuoy-line', 'title' => 'Care plans', 'desc' => 'Updates, monitoring and a team on call.'],
                            ],
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('steps', [
                            'title' => 'How an engagement runs',
                            'variant' => 'default',
                            'items' => [
                                ['title' => 'Discovery', 'desc' => 'Goals, audience and constraints in one workshop.'],
                                ['title' => 'Design', 'desc' => 'Concepts you can click, not just look at.'],
                                ['title' => 'Build', 'desc' => 'Reviewed increments on a staging link.'],
                                ['title' => 'Launch & care', 'desc' => 'Ship, measure and keep improving.'],
                            ],
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('features', [
                            'title' => 'Why teams pick us',
                            'subtitle' => 'A process you can plan around, senior people on the work, pricing with no surprises.',
                            'variant' => 'grid',
                            'items' => [
                                ['icon' => 'ri-route-line', 'title' => 'A clear process', 'desc' => 'Discovery to launch with reviews you can plan around.'],
                                ['icon' => 'ri-user-star-line', 'title' => 'Senior hands', 'desc' => 'The people in the pitch do the work.'],
                                ['icon' => 'ri-money-dollar-circle-line', 'title' => 'Plain pricing', 'desc' => 'Scoped proposals, no surprise invoices.'],
                            ],
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::illustration('team', [
                            'eyebrow' => 'The team',
                            'title' => 'Small team, senior hands',
                            'text' => 'Everyone who answers a brief has shipped the thing you are buying — you will meet them in the first call.',
                        ]),
                        self::widget('features', [
                            'title' => '',
                            'subtitle' => '',
                            'variant' => 'cards',
                            'items' => [
                                ['icon' => 'ri-compass-3-line', 'title' => 'Strategy', 'desc' => 'Positioning and a plan you can hold us to.'],
                                ['icon' => 'ri-palette-line', 'title' => 'Design', 'desc' => 'Identity and interfaces that age well.'],
                                ['icon' => 'ri-code-s-slash-line', 'title' => 'Build', 'desc' => 'Reviewed increments, staging from day one.'],
                                ['icon' => 'ri-lifebuoy-line', 'title' => 'Care', 'desc' => 'Monitoring, updates and a named contact.'],
                            ],
                        ]),
                    ]),
                    self::section('dark', 'md', [
                        self::widget('stats', ['title' => '', 'variant' => 'row', 'items' => []]),
                    ]),
                    self::section('tinted', 'lg', [
                        self::widget('testimonials', [
                            'title' => 'What clients say',
                            'subtitle' => 'Replace these three quotes with your own customer stories.',
                            'variant' => 'cards',
                            'items' => [],
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('faq', [
                            'title' => 'Before you write to us',
                            'subtitle' => 'The questions every project starts with.',
                            'variant' => 'boxed',
                            'items' => [
                                ['question' => 'How does a project start?', 'answer' => 'With a short discovery call and a written proposal — scope, sequence and a price you can plan around.'],
                                ['question' => 'Who does the work?', 'answer' => 'The people you meet in the pitch. Nothing is handed down to a junior after the contract is signed.'],
                                ['question' => 'How do we stay in touch?', 'answer' => 'A shared board for decisions and a weekly review while work is in flight.'],
                                ['question' => 'What happens after launch?', 'answer' => 'A care plan covers monitoring, updates and a named contact — or we hand everything over cleanly.'],
                            ],
                        ]),
                    ]),
                    self::section('tinted', 'lg', [], [
                        [6, [
                            self::illustration('support', [
                                'eyebrow' => 'Support',
                                'title' => 'Stay close after launch',
                                'text' => 'Care plans keep sites current; the form on the right reaches the team directly.',
                                'button_label' => 'Contact support',
                                'button_url' => '/client/contact',
                            ]),
                        ]],
                        [6, [
                            self::widget('contact-form', [
                                'title' => 'Tell us about your project',
                                'subtitle' => 'Share a few details and the right person will get back to you.',
                                'button_label' => 'Send message',
                            ]),
                        ]],
                    ]),
                ]),
            ],
        ];
    }

    /**
     * Group an entries map (presets or templates, base library included) into
     * panel groups: hosting, agency, then everything else under $fallback.
     *
     * @param  array<string, array<string, mixed>>  $entries
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function grouped(array $entries, string $fallback = 'More'): array
    {
        $out = [];
        foreach (array_keys(self::GROUPS) as $group) {
            $out[self::GROUPS[$group]] = [];
        }
        foreach ($entries as $key => $entry) {
            $group = is_string($entry['group'] ?? null) ? $entry['group'] : '';
            if (isset(self::GROUPS[$group])) {
                $out[self::GROUPS[$group]][$key] = $entry;
            } else {
                $out[$fallback][$key] = $entry;
            }
        }
        foreach ($out as $label => $members) {
            if ($members === [] && $label !== $fallback) {
                unset($out[$label]);
            }
        }
        if (($out[$fallback] ?? []) === []) {
            unset($out[$fallback]);
        }

        return $out;
    }

    /* ── Wireframe previews ────────────────────────────────────────────────
       Schematic, scheme-aware SVGs generated from the same documents the
       builder inserts, so a preview can never drift from the composition.
       Pure geometry only: no text, no external assets, deterministic output. */

    /** Width every preview canvas shares. */
    private const PV_W = 120.0;
    private const PV_PAD = 4.0;
    private const PV_GAP = 2.5;

    /**
     * @param  array<string, mixed>  $section
     */
    public static function previewSection(array $section): string
    {
        $bandHeight = 46.0;

        return self::svg($bandHeight + 4.0, [
            self::band($section, 2.0, $bandHeight, true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public static function previewDocument(array $document): string
    {
        $sections = array_values(is_array($document['sections'] ?? null) ? $document['sections'] : []);
        $shown = array_slice($sections, 0, 3);
        $extra = max(0, count($sections) - count($shown));
        $parts = [];
        $y = 2.0;
        foreach ($shown as $section) {
            $parts[] = self::band($section, $y, 17.0, false);
            $y += 19.0;
        }
        if ($extra > 0) {
            $parts[] = '<rect class="czl-pv-pill" x="44" y="'.self::n($y).'" width="32" height="9" rx="4.5"/>'
                .'<rect class="czl-pv-ink" x="53" y="'.self::n($y + 3.5).'" width="14" height="2" rx="1"/>';
            $y += 11.0;
        }

        return self::svg($y + 2.0, $parts);
    }

    /**
     * @param  array<int, array<string, mixed>>  $parts
     */
    private static function svg(float $height, array $parts): string
    {
        return '<svg class="czl-pv" viewBox="0 0 '.self::n(self::PV_W).' '.self::n($height)
            .'" role="img" aria-hidden="true" focusable="false">'
            .'<rect class="czl-pv-canvas" x="0" y="0" width="'.self::n(self::PV_W).'" height="'.self::n($height).'" rx="6"/>'
            .implode('', $parts)
            .'</svg>';
    }

    /**
     * One section band with its columns' widget glyphs.
     *
     * @param  array<string, mixed>  $section
     */
    private static function band(array $section, float $y, float $height, bool $tall): string
    {
        $background = is_string($section['background'] ?? null) ? $section['background'] : 'default';
        $bgClass = match (true) {
            $background === 'primary' => ' czl-pv-band--primary',
            $background === 'dark' => ' czl-pv-band--dark',
            str_starts_with($background, '#') => ' czl-pv-band--plain',
            $background !== 'default' => ' czl-pv-band--tinted',
            default => ' czl-pv-band--plain',
        };
        $out = '<rect class="czl-pv-band'.$bgClass.'" x="0" y="'.self::n($y).'" width="'
            .self::n(self::PV_W).'" height="'.self::n($height).'" rx="4"/>';

        $columns = array_values(array_filter(
            is_array($section['columns'] ?? null) ? $section['columns'] : [],
            'is_array'
        ));
        if ($columns === []) {
            return $out;
        }

        $columnCount = count($columns);
        $defaultSpan = (int) floor(12 / $columnCount);
        $total = 0;
        $spans = [];
        foreach ($columns as $column) {
            $span = max(1, min(12, (int) ($column['width'] ?? $defaultSpan)));
            $spans[] = $span;
            $total += $span;
        }
        if ($total <= 0) {
            return $out;
        }

        $innerX = self::PV_PAD;
        $innerW = self::PV_W - self::PV_PAD * 2;
        $glyphLimit = $tall ? 3 : 2;
        $cursorY = $y + 4.0;
        $maxBottom = $y + 4.0;
        $glyphs = '';
        foreach ($columns as $i => $column) {
            $width = $innerW * ($spans[$i] / $total) - ($columnCount > 1 ? 2.5 : 0);
            $x = $innerX + array_sum(array_slice($spans, 0, $i)) * ($innerW / $total) + ($columnCount > 1 ? $i * 2.5 : 0);
            $widgets = array_slice(
                array_values(array_filter(is_array($column['widgets'] ?? null) ? $column['widgets'] : [], 'is_array')),
                0,
                $glyphLimit
            );
            $glyphY = $cursorY;
            foreach ($widgets as $widget) {
                $h = self::glyph($widget, $x, $glyphY, $width, $tall, $glyphs);
                $glyphY += $h + self::PV_GAP;
            }
            if ($widgets === []) {
                $glyphs .= '<rect class="czl-pv-muted" x="'.self::n($x).'" y="'.self::n($cursorY).'" width="'
                    .self::n($width).'" height="3" rx="1.5"/>';
                $glyphY = $cursorY + 5.0;
            }
            $maxBottom = max($maxBottom, $glyphY - self::PV_GAP);
        }
        $out .= $glyphs;

        // Overflow dots when a column carried more widgets than we drew.
        foreach ($columns as $i => $column) {
            $widgets = is_array($column['widgets'] ?? null) ? $column['widgets'] : [];
            if (count($widgets) > $glyphLimit) {
                $width = $innerW * ($spans[$i] / $total) - ($columnCount > 1 ? 2.5 : 0);
                $x = $innerX + array_sum(array_slice($spans, 0, $i)) * ($innerW / $total) + ($columnCount > 1 ? $i * 2.5 : 0);
                $dotsY = min($maxBottom + 1.5, $y + $height - 3.0);
                foreach ([0.0, 3.5, 7.0] as $dx) {
                    $out .= '<circle class="czl-pv-muted" cx="'.self::n($x + 1.5 + $dx).'" cy="'.self::n($dotsY).'" r="0.9"/>';
                }
            }
        }

        return $out;
    }

    /**
     * Draw one widget glyph; appends its primitives to `$svg` and returns the
     * height consumed.
     *
     * @param  array<string, mixed>  $widget
     */
    private static function glyph(array $widget, float $x, float $y, float $w, bool $tall, string &$svg): float
    {
        $type = (string) ($widget['type'] ?? '');
        $props = is_array($widget['props'] ?? null) ? $widget['props'] : [];
        $align = (string) ($props['align'] ?? 'left');
        $variant = (string) ($props['variant'] ?? '');
        $out = '';

        $rect = static function (float $bx, float $by, float $bw, float $bh, string $class, float $rx = 1.2): string {
            return '<rect class="'.$class.'" x="'.self::n($bx).'" y="'.self::n($by).'" width="'
                .self::n(max(0.5, $bw)).'" height="'.self::n($bh).'" rx="'.self::n($rx).'"/>';
        };
        $circle = static function (float $cx, float $cy, float $r, string $class): string {
            return '<circle class="'.$class.'" cx="'.self::n($cx).'" cy="'.self::n($cy).'" r="'.self::n($r).'"/>';
        };
        $centerX = static function (float $bw) use ($x, $w, $align): float {
            return $align === 'center' ? $x + max(0.0, ($w - $bw) / 2) : ($align === 'right' ? $x + max(0.0, $w - $bw) : $x);
        };

        switch ($type) {
            case 'heading':
                $bw = $w * ($tall ? 0.66 : 0.7);
                $out = $rect($centerX($bw), $y, $bw, 3.2, 'czl-pv-ink');
                $h = 5.0;
                break;

            case 'text':
                $out = $rect($centerX($w * 0.9), $y, $w * 0.9, 2.0, 'czl-pv-muted')
                    .$rect($centerX($w * 0.7), $y + 3.0, $w * 0.7, 2.0, 'czl-pv-muted');
                $h = 6.0;
                break;

            case 'button':
                $bw = min(22.0, $w * 0.4);
                $out = $rect($centerX($bw), $y, $bw, 5.0, 'czl-pv-accent', 2.5);
                $h = 6.0;
                break;

            case 'illustration':
                $h = $tall ? 14.0 : 10.0;
                $out = $rect($x, $y, $w, $h, 'czl-pv-art', 3.0);
                $cy = $y + $h / 2;
                switch ($variant) {
                    case 'banner': // layered waves + sun
                        $out .= $circle($x + $w - 8, $y + 3.5, 1.8, 'czl-pv-accent')
                            .'<path class="czl-pv-accent" d="M'.self::n($x + 3).' '.self::n($y + $h - 3)
                            .' q '.self::n($w * 0.22).' -5 '.self::n($w * 0.44).' 0 q '.self::n($w * 0.2).' 4.5 '.self::n($w * 0.4).' 0 v 2.5 h '.self::n(-$w * 0.86).' z" opacity="0.75"/>'
                            .'<path class="czl-pv-ink" d="M'.self::n($x + 3).' '.self::n($y + $h - 1.5)
                            .' q '.self::n($w * 0.26).' -4 '.self::n($w * 0.52).' 0 q '.self::n($w * 0.18).' 3 '.self::n($w * 0.32).' 0 v 1.2 h '.self::n(-$w * 0.86).' z" opacity="0.55"/>';
                        break;
                    case 'panel': // window with a gauge and bars
                        $out .= $rect($x + 3, $y + 2.5, $w - 6, $h - 5, 'czl-pv-card', 1.5)
                            .$circle($x + 6, $y + 5, 1.2, 'czl-pv-accent')
                            .$rect($x + 9, $y + 4.2, 10, 1.6, 'czl-pv-muted')
                            .$circle($x + $w - 10, $y + $h - 4.5, 2.2, 'czl-pv-accent')
                            .$rect($x + 6, $y + $h - 5.5, $w * 0.4, 1.8, 'czl-pv-muted');
                        break;
                    case 'wordpress': // plain card becoming a marked card, arrow between
                        $out .= $rect($x + 2.5, $y + 3, $w * 0.32, $h - 6, 'czl-pv-card', 1.5)
                            .$rect($x + $w * 0.66 - 2.5, $y + 3, $w * 0.32, $h - 6, 'czl-pv-card', 1.5)
                            .$circle($x + $w * 0.66 - 2.5 + $w * 0.16, $cy, 2.4, 'czl-pv-accent')
                            .'<path class="czl-pv-line" d="M'.self::n($x + $w * 0.36).' '.self::n($cy)
                            .' h '.self::n($w * 0.24).'" stroke-width="1.4" opacity="0.9"/>'
                            .$rect($x + 4.5, $y + 5.5, $w * 0.18, 1.6, 'czl-pv-muted');
                        break;
                    case 'migration': // two towers and a dotted route
                        $out .= $rect($x + 2.5, $y + 2.5, 6, $h - 5, 'czl-pv-card', 1.5)
                            .$rect($x + $w - 8.5, $y + 2.5, 6, $h - 5, 'czl-pv-card', 1.5)
                            .'<path class="czl-pv-line" d="M'.self::n($x + 10).' '.self::n($cy).' h '.self::n($w - 22)
                            .'" stroke-width="1.3" stroke-dasharray="2.5 2" opacity="0.9"/>'
                            .$circle($x + $w / 2, $cy, 1.7, 'czl-pv-accent');
                        break;
                    case 'support': // headset: head circle + band
                        $out .= $circle($x + $w / 2, $cy + 0.8, 2.6, 'czl-pv-accent')
                            .'<path class="czl-pv-line" d="M'.self::n($x + $w / 2 - 4.5).' '.self::n($cy)
                            .' a 4.5 4.5 0 0 1 9 0" stroke-width="1.4" opacity="0.85"/>'
                            .$rect($x + $w * 0.68, $y + 2.5, $w * 0.26, 1.8, 'czl-pv-muted')
                            .$rect($x + $w * 0.68, $y + 5.2, $w * 0.2, 1.8, 'czl-pv-muted');
                        break;
                    case 'cloud-servers': // cloud above three linked unit boxes
                        $out .= '<path class="czl-pv-accent" d="M'.self::n($x + $w * 0.3).' '.self::n($y + 3.2)
                            .' a 2.6 2.6 0 0 1 1 -5 a 3.4 3.4 0 0 1 6.4 0.5 a 2.2 2.2 0 0 1 0.4 4.5 z"/>'
                            .'<path class="czl-pv-line" d="M'.self::n($x + $w * 0.36).' '.self::n($y + 5.4)
                            .' L '.self::n($x + $w * 0.16).' '.self::n($y + $h - 2.5)
                            .' M'.self::n($x + $w * 0.42).' '.self::n($y + 5.4).' L '.self::n($x + $w * 0.5).' '.self::n($y + $h - 2.5)
                            .' M'.self::n($x + $w * 0.48).' '.self::n($y + 5.4).' L '.self::n($x + $w * 0.84).' '.self::n($y + $h - 2.5)
                            .'" stroke-width="1" stroke-dasharray="2 2" opacity="0.8"/>'
                            .$rect($x + $w * 0.06, $y + $h - 2.5, $w * 0.2, 2.5, 'czl-pv-card', 0.8)
                            .$rect($x + $w * 0.4, $y + $h - 2.5, $w * 0.2, 2.5, 'czl-pv-card', 0.8)
                            .$rect($x + $w * 0.74, $y + $h - 2.5, $w * 0.2, 2.5, 'czl-pv-card', 0.8);
                        break;
                    case 'vps-rack': // one tall chassis of unit rows
                        $out .= $rect($x + $w * 0.3, $y + 2, $w * 0.4, $h - 4, 'czl-pv-card', 1.5);
                        for ($row = 0; $row < 4; $row++) {
                            $out .= $rect($x + $w * 0.34, $y + 3.2 + $row * ($h - 6.4) / 4, $w * 0.32, 1.8, 'czl-pv-muted', 0.8)
                                .$circle($x + $w * 0.34 + 1.2, $y + 4.1 + $row * ($h - 6.4) / 4, 0.7, 'czl-pv-accent');
                        }
                        break;
                    case 'ssl-shield': // shield with a check
                        $out .= '<path class="czl-pv-accent" d="M'.self::n($x + $w / 2).' '.self::n($y + 1.8)
                            .' l '.self::n($w * 0.2).' '.self::n($h * 0.16).' v '.self::n($h * 0.3)
                            .' l -'.self::n($w * 0.2).' '.self::n($h * 0.3)
                            .' l -'.self::n($w * 0.2).' -'.self::n($h * 0.3)
                            .' v -'.self::n($h * 0.3).' z"/>'
                            .'<path class="czl-pv-card" d="M'.self::n($x + $w / 2 - 2.4).' '.self::n($cy - 0.4)
                            .' l 2 2.4 l 4 -4.4" stroke-width="1.3" fill="none"/>'
                            .$rect($x + $w * 0.74, $y + 3, $w * 0.2, 1.8, 'czl-pv-muted');
                        break;
                    case 'domain-globe': // globe meridians + orbit dot
                        $out .= $circle($x + $w / 2, $cy, 3.6, 'czl-pv-card')
                            .'<ellipse class="czl-pv-line" cx="'.self::n($x + $w / 2).'" cy="'.self::n($cy)
                            .'" rx="3.6" ry="1.4" stroke-width="0.9" fill="none" opacity="0.8"/>'
                            .'<ellipse class="czl-pv-line" cx="'.self::n($x + $w / 2).'" cy="'.self::n($cy)
                            .'" rx="1.6" ry="3.6" stroke-width="0.9" fill="none" opacity="0.8"/>'
                            .$circle($x + $w / 2 + 6.4, $cy - 1, 1, 'czl-pv-accent')
                            .$rect($x + $w * 0.72, $y + $h - 3, $w * 0.24, 2, 'czl-pv-muted', 1);
                        break;
                    case 'database': // stacked cylinders
                        for ($i = 0; $i < 3; $i++) {
                            $dy = $y + 2.6 + $i * 3.2;
                            $out .= '<ellipse class="czl-pv-card" cx="'.self::n($x + $w * 0.4).'" cy="'.self::n($dy).'" rx="5.2" ry="1.5"/>'
                                .'<path class="czl-pv-card" d="M'.self::n($x + $w * 0.4 - 5.2).' '.self::n($dy)
                                .' v 1.7 a 5.2 1.5 0 0 0 10.4 0 v -1.7" stroke-width="1" fill="none" opacity="0.9"/>';
                        }
                        $out .= $rect($x + $w * 0.66, $y + 3, $w * 0.28, 1.8, 'czl-pv-muted')
                            .$rect($x + $w * 0.66, $y + 5.8, $w * 0.2, 1.8, 'czl-pv-muted');
                        break;
                    case 'security-scan': // radar rings + sweep
                        $out .= $circle($x + $w / 2, $cy, 4.4, 'czl-pv-card')
                            .$circle($x + $w / 2, $cy, 2.6, 'czl-pv-card')
                            .'<path class="czl-pv-accent" d="M'.self::n($x + $w / 2).' '.self::n($cy)
                            .' L '.self::n($x + $w / 2).' '.self::n($cy - 4.4)
                            .' A 4.4 4.4 0 0 1 '.self::n($x + $w / 2 + 3.8).' '.self::n($cy - 2.2).' Z" opacity="0.8"/>'
                            .$circle($x + $w / 2 + 2.2, $cy - 2.6, 0.8, 'czl-pv-accent');
                        break;
                    case 'cdn': // hub + satellite nodes
                        $out .= $circle($x + $w / 2, $cy, 2.2, 'czl-pv-accent');
                        foreach ([0, 60, 120, 180, 240, 300] as $deg) {
                            $rad = deg2rad($deg);
                            $nx = $x + $w / 2 + cos($rad) * 6.4;
                            $ny = $cy + sin($rad) * 3.4;
                            $out .= $circle($nx, $ny, 1.1, 'czl-pv-card')
                                .'<path class="czl-pv-line" d="M'.self::n($x + $w / 2).' '.self::n($cy)
                                .' L '.self::n($nx).' '.self::n($ny).'" stroke-width="0.7" opacity="0.55"/>';
                        }
                        break;
                    case 'backup': // snapshot stack + refresh arc
                        for ($i = 0; $i < 3; $i++) {
                            $out .= $rect($x + 2.5 + $i * 2.2, $y + $h - 4.5 + $i * 1.1, $w * 0.3, 2.2, 'czl-pv-card', 0.8);
                        }
                        $out .= '<path class="czl-pv-accent" d="M'.self::n($x + $w * 0.66).' '.self::n($cy - 2.4)
                            .' a 2.6 2.6 0 1 0 2.2 4.2" stroke-width="1.2" fill="none"/>'
                            .$rect($x + $w * 0.78, $y + $h - 4.5, $w * 0.18, 1.8, 'czl-pv-muted');
                        break;
                    case 'monitoring': // heartbeat trace
                        $out .= '<path class="czl-pv-line" d="M'.self::n($x + 2.5).' '.self::n($cy)
                            .' h '.self::n($w * 0.18).' l 1.6 -2.6 l 2 3.6 l 1.6 -2.2 h '.self::n($w * 0.2)
                            .' l 1.6 -3.2 l 2.2 4.6 l 1.6 -3 h '.self::n($w * 0.14).'" stroke-width="1.3"/>'
                            .$circle($x + $w * 0.86, $cy - 1, 1.2, 'czl-pv-accent');
                        break;
                    case 'team': // three avatars on a line
                        for ($i = 0; $i < 3; $i++) {
                            $cx3 = $x + $w * (0.2 + 0.3 * $i);
                            $out .= $circle($cx3, $cy + 0.4, 1.9, 'czl-pv-accent')
                                .$rect($cx3 - 2.8, $cy + 2.6, 5.6, 1.8, 'czl-pv-muted', 0.8);
                        }
                        $out .= '<path class="czl-pv-line" d="M'.self::n($x + $w * 0.2).' '.self::n($cy + 0.4)
                            .' H '.self::n($x + $w * 0.8).'" stroke-width="0.9" stroke-dasharray="2 2" opacity="0.6"/>';
                        break;
                    case 'rocket': // nose cone + flame
                        $out .= '<path class="czl-pv-accent" d="M'.self::n($x + $w / 2).' '.self::n($y + 1.6)
                            .' l 3 4.6 l -3 8.4 l -3 -8.4 z"/>'
                            .$circle($x + $w / 2, $y + 5.6, 1, 'czl-pv-card')
                            .'<path class="czl-pv-line" d="M'.self::n($x + $w / 2 - 2.6).' '.self::n($y + $h - 2.2)
                            .' q 2.6 2.4 5.2 0" stroke-width="1.1" opacity="0.85"/>'
                            .$rect($x + $w * 0.72, $y + 3, $w * 0.22, 1.8, 'czl-pv-muted');
                        break;
                    case 'mail': // envelope + arrow
                        $out .= $rect($x + $w * 0.16, $y + 2.4, $w * 0.4, $h - 4.8, 'czl-pv-card', 1.2)
                            .'<path class="czl-pv-line" d="M'.self::n($x + $w * 0.16).' '.self::n($y + 3)
                            .' L '.self::n($x + $w * 0.36).' '.self::n($cy).' L '.self::n($x + $w * 0.56).' '.self::n($y + 3)
                            .'" stroke-width="1"/>'
                            .'<path class="czl-pv-line" d="M'.self::n($x + $w * 0.6).' '.self::n($cy).' h '.self::n($w * 0.3)
                            .'" stroke-width="1.2" stroke-dasharray="2 2"/>'
                            .$circle($x + $w * 0.92, $cy, 1.2, 'czl-pv-accent');
                        break;
                    case 'checkout': // card + wheels
                        $out .= $rect($x + $w * 0.42, $y + 2.4, $w * 0.44, $h - 6, 'czl-pv-card', 1.2)
                            .$rect($x + $w * 0.42, $y + 3.4, $w * 0.44, 1.6, 'czl-pv-accent', 0.8)
                            .$circle($x + $w * 0.28, $cy + 2.6, 1.1, 'czl-pv-muted')
                            .$circle($x + $w * 0.34, $cy + 2.6, 1.1, 'czl-pv-muted')
                            .'<path class="czl-pv-line" d="M'.self::n($x + 2).' '.self::n($y + 3.4)
                            .' h 4 l 2 6 h 6" stroke-width="1.1" fill="none"/>';
                        break;
                    default: // studio: pen nib and swatches
                        $out .= '<path class="czl-pv-accent" d="M'.self::n($x + $w / 2).' '.self::n($y + 2)
                            .' l 3.4 5.4 l -3.4 3.4 l -3.4 -3.4 z"/>'
                            .$circle($x + $w / 2, $y + 7.2, 0.9, 'czl-pv-card')
                            .$circle($x + $w - 7, $y + 3, 1.3, 'czl-pv-ink')
                            .$circle($x + $w - 11, $y + 3, 1.3, 'czl-pv-accent')
                            .$rect($x + 4, $y + $h - 3.5, $w * 0.3, 1.8, 'czl-pv-muted');
                        break;
                }
                break;

            case 'domain-search':
                $out = $rect($x, $y + 1, $w, 6, 'czl-pv-card', 3)
                    .$circle($x + $w - 3.5, $y + 4, 1.8, 'czl-pv-accent');
                $h = 8.0;
                break;

            case 'features':
            case 'promo-cards':
                $cardW = ($w - 5) / 3;
                for ($i = 0; $i < 3; $i++) {
                    $cx = $x + $i * ($cardW + 2.5);
                    $out .= $rect($cx, $y, $cardW, $tall ? 13 : 10, 'czl-pv-card', 2)
                        .$circle($cx + 3, $y + 3.2, 1.3, 'czl-pv-accent')
                        .$rect($cx + 2, $y + 6, $cardW - 4, 1.6, 'czl-pv-muted')
                        .$rect($cx + 2, $y + 8.4, $cardW - 6, 1.6, 'czl-pv-muted');
                }
                $h = $tall ? 13.0 : 10.0;
                break;

            case 'hosting-plans':
                $cardW = ($w - 5) / 3;
                for ($i = 0; $i < 3; $i++) {
                    $cx = $x + $i * ($cardW + 2.5);
                    $out .= $rect($cx, $y, $cardW, 13, 'czl-pv-card', 2)
                        .$rect($cx, $y, $cardW, 2.6, 'czl-pv-accent', 2)
                        .$rect($cx + 2, $y + 5, $cardW - 4, 1.6, 'czl-pv-muted')
                        .$rect($cx + 2, $y + 7.4, $cardW - 6, 1.6, 'czl-pv-muted')
                        .$rect($cx + $cardW / 2 - 3.5, $y + 9.8, 7, 2.2, 'czl-pv-accent', 1.1);
                }
                $h = 13.0;
                break;

            case 'steps':
            case 'stats':
                $stepW = $w / 3;
                for ($i = 0; $i < 3; $i++) {
                    $cx = $x + $stepW * $i + $stepW / 2;
                    $out .= $circle($cx, $y + 3.4, 2.1, 'czl-pv-accent')
                        .$rect($cx - $stepW * 0.3, $y + 7, $stepW * 0.6, 1.6, 'czl-pv-muted');
                    if ($i < 2) {
                        $out .= '<path class="czl-pv-line" d="M'.self::n($cx + 2.4).' '.self::n($y + 3.4)
                            .' H '.self::n($cx + $stepW - 2.4).'" stroke-width="1.1" opacity="0.6"/>';
                    }
                }
                $h = 7.0;
                break;

            case 'testimonials':
                $cardW = ($w - 2.5) / 2;
                for ($i = 0; $i < 2; $i++) {
                    $cx = $x + $i * ($cardW + 2.5);
                    $out .= $rect($cx, $y, $cardW, 9, 'czl-pv-card', 2)
                        .$rect($cx + 2, $y + 2, $cardW - 4, 1.6, 'czl-pv-muted')
                        .$rect($cx + 2, $y + 4.4, $cardW - 6, 1.6, 'czl-pv-muted')
                        .$circle($cx + 3.4, $y + 7.4, 1.1, 'czl-pv-accent');
                }
                $h = 9.0;
                break;

            case 'gallery':
            case 'logos':
            case 'video':
            case 'image':
            case 'html':
                $out = $rect($x, $y, $w, 9, 'czl-pv-card', 2)
                    .$circle($x + 5, $y + 3.4, 1.4, 'czl-pv-accent')
                    .'<path class="czl-pv-muted" d="M'.self::n($x + 3).' '.self::n($y + 7.5)
                    .' l 4 -3.4 l 3.4 2.6 l 3 -2 l 5 2.8 z"/>';
                $h = 9.0;
                break;

            case 'docker-apps':
                for ($row = 0; $row < 2; $row++) {
                    for ($i = 0; $i < 6; $i++) {
                        $out .= $circle($x + 2.5 + $i * ($w - 5) / 5, $y + 2 + $row * 4.4, 1.5, 'czl-pv-accent');
                    }
                }
                $h = 8.0;
                break;

            case 'contact-form':
            case 'newsletter':
                $out = $rect($x, $y, $w * 0.9, 2.2, 'czl-pv-muted')
                    .$rect($x, $y + 3.4, $w * 0.9, 2.2, 'czl-pv-muted')
                    .$rect($x, $y + 6.8, 14, 3.2, 'czl-pv-accent', 1.6);
                $h = 10.0;
                break;

            case 'faq':
            case 'pricing-compare':
                $out = $rect($x, $y, $w, 3, 'czl-pv-card', 1.5)
                    .$circle($x + $w - 2.5, $y + 1.5, 1.1, 'czl-pv-accent')
                    .$rect($x, $y + 4.5, $w, 3, 'czl-pv-card', 1.5)
                    .$circle($x + $w - 2.5, $y + 6, 1.1, 'czl-pv-accent');
                $h = 8.0;
                break;

            case 'tabs':
                for ($i = 0; $i < 3; $i++) {
                    $out .= $rect($x + $i * ($w * 0.3 + 1.5), $y, $w * 0.3, 4, 'czl-pv-muted', 2);
                }
                $h = 6.0;
                break;

            case 'cta':
                $bw = $w * 0.55;
                $out = $rect($centerX($bw), $y, $bw, 2.6, 'czl-pv-ink')
                    .$rect($x + $w / 2 - 8, $y + 3.6, 16, 3.4, 'czl-pv-accent', 1.7);
                $h = 7.0;
                break;

            case 'spacer':
                $h = 1.5;
                break;

            default:
                $out = $rect($centerX($w * 0.5), $y, $w * 0.5, 3, 'czl-pv-muted');
                $h = 5.0;
                break;
        }

        $svg .= $out;

        return $h;
    }

    /**
     * Format a coordinate for output.
     */
    private static function n(float $value): string
    {
        $rounded = round($value, 1);

        return (string) (abs($rounded - (float) (int) $rounded) < 0.05 ? (int) $rounded : $rounded);
    }

    /* ── Document builders (same shape as PageTemplates / SectionPresets) ── */

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, mixed>
     */
    private static function document(array $sections): array
    {
        foreach ($sections as $index => $section) {
            $sections[$index]['id'] = 'czl-sec-'.$index;
            foreach ($sections[$index]['columns'] as $c => $column) {
                foreach ($column['widgets'] as $w => $widget) {
                    $sections[$index]['columns'][$c]['widgets'][$w]['id'] = 'czl-w-'.$index.'-'.$c.'-'.$w;
                }
            }
        }

        return ['schema' => 1, 'sections' => $sections];
    }

    /**
     * A full-width section, or a split section built from [$span, $widgets]
     * pairs when $splits is provided.
     *
     * @param  array<int, array<string, mixed>>  $widgets
     * @param  array<int, array{0: int, 1: array<int, array<string, mixed>>}>|null  $splits
     * @return array<string, mixed>
     */
    private static function section(string $background, string $padding, array $widgets, ?array $splits = null): array
    {
        if ($splits !== null) {
            $columns = [];
            foreach ($splits as [$span, $columnWidgets]) {
                $columns[] = ['width' => max(1, min(12, (int) $span)), 'widgets' => $columnWidgets];
            }
        } else {
            $columns = [['width' => 12, 'widgets' => $widgets]];
        }

        return [
            'id' => '', 'layout' => count($columns) > 1 ? 'half' : 'full', 'padding' => $padding,
            'background' => $background,
            'anchor' => '', 'class' => '', 'style' => [], 'motion' => 'none', 'decor' => 'none',
            'overlap' => false, 'columns' => $columns,
        ];
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private static function illustration(string $variant, array $props): array
    {
        return self::widget('illustration', ['variant' => $variant] + $props);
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
