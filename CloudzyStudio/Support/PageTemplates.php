<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * Full-page starter templates for the Website builder.
 *
 * Each template is a plain page document (the same shape Page::sanitize
 * accepts) assembled from section presets and widget defaults, so inserting
 * one is the exact same code path as editing by hand: sanitize on save.
 *
 * The documents flow the way a sales page should — hero, offer, proof, CTA —
 * and use the illustration widget's original artwork where a scene says
 * more than another card. Counters, reviews and logos are left empty: those
 * are the operator's own numbers and names to fill in.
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
                'description' => 'Illustrated hero, cloud split, feature grid, live plans, SSL split, steps, FAQ and a closing CTA.',
                'accent' => 'primary',
                'document' => self::document([
                    self::section('primary', 'xl', [
                        self::widget('hero', ['title' => 'Explore available services', 'subtitle' => 'Review the current catalogue and choose an option that fits.', 'button_label' => 'View plans', 'button_url' => '/client/store', 'align' => 'center', 'variant' => 'centered']),
                        self::widget('domain-search', ['title' => '', 'subtitle' => '', 'variant' => 'compact']),
                    ]),
                    self::section('default', 'lg', [], [
                        [6, [
                            self::widget('illustration', ['variant' => 'cloud-servers', 'eyebrow' => 'Cloud platform', 'title' => 'Built on fast, backed-up cloud', 'text' => 'Launch on hardware built for speed. Every service is monitored around the clock and backed up from the day it starts.', 'button_label' => 'Browse plans', 'button_url' => '/client/store']),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '', 'subtitle' => '', 'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-flashlight-line', 'title' => 'Provisions in minutes', 'desc' => 'Pay today, build tonight — no queue.'],
                                    ['icon' => 'ri-shield-check-line', 'title' => 'Free SSL included', 'desc' => 'Issued and renewed automatically.'],
                                    ['icon' => 'ri-customer-service-2-line', 'title' => 'Humans on support', 'desc' => 'Tickets reach the engineers who run the servers.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('default', 'lg', [
                        self::widget('features', [
                            'title' => 'Service features', 'subtitle' => 'Add details that match your current offer.', 'variant' => 'grid',
                            'items' => [
                                ['icon' => 'ri-server-line', 'title' => 'Managed hosting', 'desc' => 'Patched, tuned and monitored for you.'],
                                ['icon' => 'ri-cloud-line', 'title' => 'Cloud VPS', 'desc' => 'Root access with reserved resources.'],
                                ['icon' => 'ri-global-line', 'title' => 'Domains', 'desc' => 'Search, transfer and manage in one place.'],
                                ['icon' => 'ri-wordpress-line', 'title' => 'WordPress', 'desc' => 'Staging, updates and one-click restores.'],
                                ['icon' => 'ri-apps-2-line', 'title' => 'Docker apps', 'desc' => 'Launch catalogue apps in seconds.'],
                                ['icon' => 'ri-mail-line', 'title' => 'Email that delivers', 'desc' => 'IMAP, webmail and honest sending limits.'],
                            ],
                        ]),
                    ]),
                    self::section('tinted', 'lg', [
                        self::widget('hosting-plans', ['title' => 'Available plans', 'subtitle' => 'Live from the catalogue — prices update when you do.', 'product_type' => 'all', 'limit' => '6', 'variant' => 'cards']),
                    ]),
                    self::section('default', 'lg', [], [
                        [6, [
                            self::widget('illustration', ['variant' => 'ssl-shield', 'eyebrow' => 'Security', 'title' => 'HTTPS by default', 'text' => 'Certificates are issued and renewed on their own for every domain you host here — no setup, no expiry panic.', 'button_label' => 'Read the SSL guide', 'button_url' => '/ssl']),
                        ]],
                        [6, [
                            self::widget('steps', [
                                'title' => 'How to get started', 'variant' => 'default',
                                'items' => [
                                    ['title' => 'Browse services', 'desc' => 'Review the available services.'],
                                    ['title' => 'Choose an option', 'desc' => 'Select the option that matches your needs.'],
                                    ['title' => 'Complete your order', 'desc' => 'Review your details and continue to checkout.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('default', 'lg', [
                        self::widget('faq', [
                            'title' => 'Questions and answers', 'variant' => 'simple',
                            'items' => [
                                ['question' => 'How fast is my service ready?', 'answer' => 'Most plans provision automatically the moment payment lands; custom VPS images take minutes more.'],
                                ['question' => 'Can you move my sites for me?', 'answer' => 'Yes — request the migration from the client area and our team copies and tests everything before the switch-over.'],
                                ['question' => 'What happens when I renew?', 'answer' => 'Services renew automatically for the same period; a cancellation request from the client area stops the next invoice.'],
                                ['question' => 'Who answers my questions?', 'answer' => 'Tickets and the contact form reach the same team that runs the servers — people, not scripts.'],
                            ],
                        ]),
                    ]),
                    self::section('primary', 'md', [
                        self::widget('cta', ['title' => 'Ready to get started?', 'subtitle' => 'Choose an option to continue.', 'button_label' => 'Create an account', 'button_url' => '/client/register', 'variant' => 'plain']),
                    ]),
                ]),
            ],
            'storefront' => [
                'label' => 'Live hosting storefront',
                'description' => 'A neutral starter page with live domains, products, Docker apps, a payment split and a stats band.',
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
                        self::widget('domain-search', ['title' => 'Find a domain', 'subtitle' => 'Live availability and transparent pricing on every extension we offer.', 'variant' => 'default']),
                    ]),
                    self::section('tinted', 'lg', [
                        self::widget('hosting-plans', ['title' => 'Available products', 'subtitle' => 'Live from the catalogue — prices update when you do.', 'product_type' => 'all', 'limit' => '6', 'variant' => 'cards']),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('docker-apps', ['title' => 'Docker app catalogue', 'subtitle' => 'Launch from a maintained catalogue — configured, updated and one click away.', 'limit' => '24', 'variant' => 'showcase']),
                    ]),
                    self::section('tinted', 'lg', [], [
                        [6, [
                            self::widget('illustration', ['variant' => 'checkout', 'eyebrow' => 'Checkout', 'title' => 'Pay the way you already pay', 'text' => 'Card and bank transfer at checkout, invoices in your account, and a 30-day money-back window on hosting.', 'button_label' => 'Browse plans', 'button_url' => '/client/store']),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '', 'subtitle' => '', 'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-secure-payment-line', 'title' => 'Card details never stored', 'desc' => 'Payments run through a licensed, PCI DSS compliant institution.'],
                                    ['icon' => 'ri-flashlight-line', 'title' => 'Instant provisioning', 'desc' => 'Authorised payments activate the service automatically.'],
                                    ['icon' => 'ri-refund-2-line', 'title' => '30-day money back', 'desc' => 'On hosting, no reason required.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('dark', 'md', [
                        self::widget('stats', ['title' => '', 'variant' => 'row', 'items' => []]),
                    ]),
                    self::section('primary', 'md', [
                        self::widget('cta', ['title' => 'Ready to continue?', 'subtitle' => 'Create an account and the catalogue is one click away.', 'button_label' => 'Create an account', 'button_url' => '/client/register', 'variant' => 'plain']),
                    ]),
                ]),
            ],
            'agency' => [
                'label' => 'Agency',
                'description' => 'Split hero, services, team split, reviews, stats, FAQ and contact.',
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
                    self::section('tinted', 'lg', [], [
                        [6, [
                            self::widget('illustration', ['variant' => 'team', 'eyebrow' => 'The team', 'title' => 'Small team, senior hands', 'text' => 'The people in the pitch do the work — you will meet them in the first call and keep meeting them after launch.']),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '', 'subtitle' => '', 'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-route-line', 'title' => 'A clear process', 'desc' => 'Discovery to launch with reviews you can plan around.'],
                                    ['icon' => 'ri-money-dollar-circle-line', 'title' => 'Plain pricing', 'desc' => 'Scoped proposals, no surprise invoices.'],
                                    ['icon' => 'ri-lifebuoy-line', 'title' => 'Care after launch', 'desc' => 'Monitoring, updates and a named contact.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('default', 'lg', [
                        self::widget('testimonials', [
                            'title' => 'Customer testimonials', 'variant' => 'cards',
                            'items' => [],
                        ]),
                    ]),
                    self::section('dark', 'md', [
                        self::widget('stats', [
                            'title' => '', 'variant' => 'row',
                            'items' => [],
                        ]),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('faq', [
                            'title' => 'Before you write', 'variant' => 'simple',
                            'items' => [
                                ['question' => 'How does a project start?', 'answer' => 'With a short discovery call and a written proposal — scope, sequence and a price you can plan around.'],
                                ['question' => 'Who does the work?', 'answer' => 'The people you meet in the pitch; nothing is handed down after the contract is signed.'],
                                ['question' => 'What happens after launch?', 'answer' => 'A care plan covers monitoring and updates — or we hand everything over cleanly.'],
                            ],
                        ]),
                        self::widget('contact-form', ['title' => 'Tell us about your project', 'subtitle' => 'Add your contact details and response expectations.', 'button_label' => 'Send message']),
                    ]),
                ]),
            ],
            'developer' => [
                'label' => 'Developer / minimal',
                'description' => 'A clean personal page: intro, work, a launch note, newsletter.',
                'accent' => 'neutral',
                'document' => self::document([
                    self::section('default', 'xl', [
                        self::widget('hero', ['title' => 'Hi, I build tools for the web', 'subtitle' => 'Open-source developer working on small, sharp software.', 'button_label' => 'Read the blog', 'button_url' => '/client/knowledgebase', 'align' => 'left', 'variant' => 'compact']),
                    ]),
                    self::section('default', 'lg', [
                        self::widget('tabs', [
                            'title' => 'Selected work',
                            'items' => [
                                ['title' => 'Hosting tools', 'body' => 'Utilities that make a control panel feel smaller: one-off scripts, dashboards and exports.'],
                                ['title' => 'Small sites, fast', 'body' => 'Static-first builds that load in one round trip and stay cheap to run.'],
                                ['title' => 'Open source', 'body' => 'Libraries maintained in the open, documented enough to use without asking.'],
                            ],
                        ]),
                    ]),
                    self::section('tinted', 'lg', [], [
                        [6, [
                            self::widget('illustration', ['variant' => 'rocket', 'eyebrow' => 'Now', 'title' => 'What I am shipping next', 'text' => 'A small release every month: fixes first, features only when they earn their place.']),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '', 'subtitle' => '', 'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-git-branch-line', 'title' => 'In the open', 'desc' => 'Every commit and decision is public.'],
                                    ['icon' => 'ri-scales-3-line', 'title' => 'Plain licensing', 'desc' => 'Permissive where possible, honest everywhere.'],
                                    ['icon' => 'ri-lifebuoy-line', 'title' => 'Real issues, answered', 'desc' => 'Bug reports get a human reply.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('default', 'md', [
                        self::widget('newsletter', ['title' => 'Occasional updates', 'subtitle' => 'New posts and releases, no noise.', 'button_label' => 'Subscribe']),
                    ]),
                ]),
            ],
            'domains' => [
                'label' => 'Domain marketplace',
                'description' => 'Domain search with live extension pricing, a scene, answers and a CTA.',
                'accent' => 'primary',
                'document' => self::document([
                    self::section('primary', 'xl', [
                        self::widget('heading', ['text' => 'Find your next domain', 'level' => '1', 'align' => 'center']),
                        self::widget('domain-search', ['title' => '', 'subtitle' => 'Search using the enabled domain catalogue.', 'variant' => 'default']),
                    ]),
                    self::section('default', 'lg', [], [
                        [6, [
                            self::widget('illustration', ['variant' => 'domain-globe', 'eyebrow' => 'Every extension', 'title' => 'One name, kept safe', 'text' => 'Search, register and transfer from one place — renewal prices shown before you commit, WHOIS privacy where the registry allows it.']),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '', 'subtitle' => '', 'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-search-line', 'title' => 'Live search', 'desc' => 'Availability and pricing from the catalogue.'],
                                    ['icon' => 'ri-exchange-line', 'title' => 'Transfers handled', 'desc' => 'We walk the transfer with you.'],
                                    ['icon' => 'ri-lock-line', 'title' => 'WHOIS privacy', 'desc' => 'Where the registry allows it, on by default.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('tinted', 'md', [
                        self::widget('faq', [
                            'title' => 'Domain questions', 'variant' => 'boxed',
                            'items' => [
                                ['question' => 'How long does a transfer take?', 'answer' => 'Most transfers finish in a day once the current registrar releases the domain; the panel tracks each step.'],
                                ['question' => 'What does renewal cost?', 'answer' => 'The catalogue shows registration and renewal prices side by side — no surprise on year two.'],
                                ['question' => 'Can I move a domain to another registrar later?', 'answer' => 'Yes — unlock, request the code from the panel and the transfer follows the usual rules.'],
                            ],
                        ]),
                    ]),
                    self::section('primary', 'md', [
                        self::widget('cta', ['title' => 'Found the one?', 'subtitle' => 'Register it now and point it at your new service.', 'button_label' => 'Search domains', 'button_url' => '/client/domain-search', 'variant' => 'plain']),
                    ]),
                ]),
            ],
            'startup' => [
                'label' => 'Startup launch',
                'description' => 'Punchy hero, logo strip, stats, video, a launch scene and testimonials.',
                'accent' => 'accent',
                'document' => self::document([
                    self::section('default', 'xl', [
                        self::widget('hero', ['title' => 'Introduce your product', 'subtitle' => 'Share what it does and how people can get started.', 'button_label' => 'Get started', 'button_url' => '/client/register', 'align' => 'center', 'variant' => 'centered']),
                    ]),
                    self::section('default', 'sm', [
                        self::widget('logos', ['title' => 'Backed by teams at', 'items' => []]),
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
                    self::section('default', 'lg', [], [
                        [6, [
                            self::widget('illustration', ['variant' => 'rocket', 'eyebrow' => 'On the runway', 'title' => 'Shipping in public', 'text' => 'A release every month, changelogs written for humans and a roadmap you can actually read.']),
                        ]],
                        [6, [
                            self::widget('features', [
                                'title' => '', 'subtitle' => '', 'variant' => 'list',
                                'items' => [
                                    ['icon' => 'ri-flashlight-line', 'title' => 'Set up in minutes', 'desc' => 'No sales call between you and the product.'],
                                    ['icon' => 'ri-plug-line', 'title' => 'Fits your stack', 'desc' => 'APIs and webhooks for the parts you already run.'],
                                    ['icon' => 'ri-shield-check-line', 'title' => 'Secure by default', 'desc' => 'SSO, audit logs and sane limits.'],
                                ],
                            ]),
                        ]],
                    ]),
                    self::section('default', 'lg', [
                        self::widget('testimonials', [
                            'title' => 'Customer testimonials', 'variant' => 'quotes',
                            'items' => [],
                        ]),
                        self::widget('cta', ['title' => 'Join the first users', 'subtitle' => 'Early accounts keep their pricing for good.', 'button_label' => 'Get started', 'button_url' => '/client/register', 'variant' => 'plain']),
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
    private static function widget(string $type, array $props): array
    {
        return ['id' => '', 'type' => $type, 'props' => $props, 'style' => [], 'motion' => 'none'];
    }
}
