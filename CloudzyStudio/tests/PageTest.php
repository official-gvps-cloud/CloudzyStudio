<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\Url;
use PHPUnit\Framework\TestCase;

/**
 * Page document sanitiser — no PNLCS boot required.
 */
class PageTest extends TestCase
{
    public function test_widget_urls_reject_ambiguous_hosts_and_unsafe_schemes(): void
    {
        $unsafe = [
            '//host', '/\\host', "/\n/host", "\n/path", 'javascript:alert(1)',
            'data:text/html,bad', 'https://', 'https://bad host/path',
            'https://example.test/\\path', 'ftp://example.test/file', [],
        ];
        foreach ($unsafe as $url) {
            $this->assertSame('#', Page::url($url));
        }

        $safe = [
            '/path', '/über uns', '#anchor', '#über uns',
            'http://example.test', 'https://example.test/path?a=1&b=2',
            'https://example.test/über uns?q=hello world#a b',
            'https://例え.テスト/パス', 'https://bücher.example/über uns',
            'https://xn--r8jz45g.xn--zckzah/path',
        ];
        foreach ($safe as $url) {
            $this->assertSame($url, Page::url($url));
        }
    }

    public function test_empty_document_is_inactive(): void
    {
        $this->assertFalse(Page::isActive(null));
        $this->assertFalse(Page::isActive(Page::empty()));
        $this->assertFalse(Page::isActive(['schema' => 1, 'sections' => []]));
    }

    public function test_sanitize_keeps_known_widgets_and_layouts(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'id' => 'sec-1!',
                'layout' => 'half',
                'padding' => 'lg',
                'background' => 'tinted',
                'columns' => [
                    ['widgets' => [[
                        'id' => 'w1',
                        'type' => 'heading',
                        'props' => ['text' => 'Hello', 'level' => '2', 'align' => 'center'],
                    ]]],
                    ['widgets' => [[
                        'id' => 'w2',
                        'type' => 'button',
                        'props' => ['label' => 'Go', 'url' => '/client/register', 'style' => 'primary', 'align' => 'left'],
                    ]]],
                ],
            ]],
        ]);

        $this->assertTrue(Page::isActive($clean));
        $this->assertSame('half', $clean['sections'][0]['layout']);
        $this->assertCount(2, $clean['sections'][0]['columns']);
        $this->assertSame('heading', $clean['sections'][0]['columns'][0]['widgets'][0]['type']);
        $this->assertSame('Hello', $clean['sections'][0]['columns'][0]['widgets'][0]['props']['text']);
        $this->assertSame('/client/register', $clean['sections'][0]['columns'][1]['widgets'][0]['props']['url']);
    }

    public function test_sanitize_drops_unknown_widgets_and_layouts(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'nine-cols',
                'columns' => [[
                    'widgets' => [
                        ['type' => 'malware', 'props' => []],
                        ['type' => 'text', 'props' => ['text' => 'Safe', 'align' => 'left']],
                    ],
                ]],
            ]],
        ]);

        $this->assertSame('full', $clean['sections'][0]['layout']);
        $this->assertCount(1, $clean['sections'][0]['columns'][0]['widgets']);
        $this->assertSame('text', $clean['sections'][0]['columns'][0]['widgets'][0]['type']);
    }

    public function test_html_widget_strips_scripts_and_handlers(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [[
                        'type' => 'html',
                        'props' => [
                            'html' => '<p onclick="alert(1)">Hi</p><script>evil()</script><a href="javascript:alert(1)">x</a>',
                        ],
                    ]],
                ]],
            ]],
        ]);

        $html = $clean['sections'][0]['columns'][0]['widgets'][0]['props']['html'];
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', strtolower($html));
        $this->assertStringContainsString('<p>', $html);
    }

    public function test_html_widget_rejects_unquoted_and_encoded_unsafe_links(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [[
                        'type' => 'html',
                        'props' => [
                            'html' => '<a href=javascript:alert(1)>unquoted</a><a href="jav&#x61;script:alert(2)">encoded</a><a href="data:text/html,bad">data</a>',
                        ],
                    ]],
                ]],
            ]],
        ]);

        $html = $clean['sections'][0]['columns'][0]['widgets'][0]['props']['html'];
        $this->assertSame(3, substr_count($html, '<a>'));
        $this->assertStringNotContainsString('javascript:', strtolower($html));
        $this->assertStringNotContainsString('data:', strtolower($html));
    }

    public function test_html_widget_rejects_scheme_lookalikes_that_confuse_the_url_parser(): void
    {
        // parse_url() returns false for seriously malformed URLs; deciding
        // "no scheme" from that failure would keep javascript://:80x%0Aalert(1)
        // as a "relative" link, and browsers treat //:80x as a line comment.
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [[
                        'type' => 'html',
                        'props' => [
                            'html' => '<a href="javascript://:80x%0Aalert(1)">lookalike</a>'
                                .'<a href="JaVaScRiPt://:80x">mixed case</a>'
                                .'<a href="data://:80x">data lookalike</a>'
                                .'<a href="about/team">relative</a>',
                        ],
                    ]],
                ]],
            ]],
        ]);

        $html = $clean['sections'][0]['columns'][0]['widgets'][0]['props']['html'];
        $this->assertSame(1, substr_count($html, '<a href='), 'only the scheme-less relative link keeps its href: '.$html);
        $this->assertStringContainsString('<a href="about/team">relative</a>', $html);
        $this->assertStringNotContainsString('javascript:', strtolower($html));
        $this->assertStringNotContainsString('data:', strtolower($html));
    }

    public function test_html_widget_recovers_malformed_markup_and_drops_unapproved_attributes(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [[
                        'type' => 'html',
                        'props' => [
                            'html' => '<p class="evil" style="color:red" onmouseover=alert(1)>one <strong>two<a href=https://example.test title="ok" onclick="bad()">three</p>',
                        ],
                    ]],
                ]],
            ]],
        ]);

        $html = $clean['sections'][0]['columns'][0]['widgets'][0]['props']['html'];
        $this->assertStringContainsString('<p>one <strong>two<a href="https://example.test" title="ok">three</a></strong></p>', $html);
        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringNotContainsString('onmouseover', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('class=', $html);
    }

    public function test_html_widget_dom_fallback_matches_the_allowlist_contract(): void
    {
        if (! class_exists(\DOMDocument::class)) {
            $this->markTestSkipped('ext-dom is not installed.');
        }
        $method = new \ReflectionMethod(Page::class, 'sanitizeHtmlWithDom');
        $method->setAccessible(true);
        $html = $method->invoke(
            null,
            '<p onclick="alert(1)">Hi<script>evil()</script><a href="javascript:alert(1)">x</a> <a href="https://example.test">ok</a></p>'
        );

        $this->assertIsString($html);
        $this->assertStringContainsString('<p>Hi', $html);
        $this->assertStringContainsString('<a href="https://example.test">ok</a>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', strtolower($html));
    }

    public function test_html_widget_keeps_safe_legacy_formatting_and_links(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [[
                        'type' => 'html',
                        'props' => [
                            'html' => '<p><strong>Legacy</strong> <em>content</em> <a href="https://example.test/path?a=1&amp;b=2">link</a></p><ul><li>one</li></ul>',
                        ],
                    ]],
                ]],
            ]],
        ]);

        $html = $clean['sections'][0]['columns'][0]['widgets'][0]['props']['html'];
        $this->assertStringContainsString('<p><strong>Legacy</strong> <em>content</em> <a href="https://example.test/path?a=1&amp;b=2">link</a></p>', $html);
        $this->assertStringContainsString('<ul><li>one</li></ul>', $html);
    }

    public function test_html_widget_keeps_unicode_idn_space_and_contact_links(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [[
                        'type' => 'html',
                        'props' => [
                            'html' => '<a href="https://例え.テスト/パス">idn</a>'
                                .'<a href="https://example.test/über uns">space</a>'
                                .'<a href="mailto:hello@example.test">mail</a>'
                                .'<a href="tel:+15551234567">phone</a>'
                                .'<a href="docs/my page">relative</a>'
                                .'<a href="https://bad host/path">bad</a>',
                        ],
                    ]],
                ]],
            ]],
        ]);

        $html = $clean['sections'][0]['columns'][0]['widgets'][0]['props']['html'];
        $this->assertStringContainsString('<a href="https://例え.テスト/パス">idn</a>', $html);
        $this->assertStringContainsString('<a href="https://example.test/über uns">space</a>', $html);
        $this->assertStringContainsString('<a href="mailto:hello@example.test">mail</a>', $html);
        $this->assertStringContainsString('<a href="tel:+15551234567">phone</a>', $html);
        $this->assertStringContainsString('<a href="docs/my page">relative</a>', $html);
        $this->assertStringContainsString('<a>bad</a>', $html);
    }

    public function test_image_src_rejects_path_traversal(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [[
                        'type' => 'image',
                        'props' => ['src' => '../../etc/passwd', 'alt' => 'x'],
                    ]],
                ]],
            ]],
        ]);

        $this->assertSame('', $clean['sections'][0]['columns'][0]['widgets'][0]['props']['src']);
    }

    public function test_image_src_keeps_branding_path_and_https(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [
                        ['type' => 'image', 'props' => ['src' => 'branding/cloudzy/page-1.png', 'alt' => 'a']],
                        ['type' => 'image', 'props' => ['src' => 'branding/cloudzy/画像 1.png', 'alt' => 'b']],
                        ['type' => 'image', 'props' => ['src' => 'https://cdn.example/a.png', 'alt' => 'c']],
                        ['type' => 'image', 'props' => ['src' => 'https://例え.テスト/画像 1.png', 'alt' => 'd']],
                        ['type' => 'image', 'props' => ['src' => '//cdn.example/a.png', 'alt' => 'e']],
                        ['type' => 'image', 'props' => ['src' => 'https://cdn.example/a\\b.png', 'alt' => 'f']],
                        ['type' => 'image', 'props' => ['src' => 'branding\\cloudzy\\page.png', 'alt' => 'g']],
                        ['type' => 'image', 'props' => ['src' => 'branding/cloudzy/a\\..\\b.png', 'alt' => 'h']],
                    ],
                ]],
            ]],
        ]);

        $widgets = $clean['sections'][0]['columns'][0]['widgets'];
        $this->assertSame('branding/cloudzy/page-1.png', $widgets[0]['props']['src']);
        $this->assertSame('branding/cloudzy/画像 1.png', $widgets[1]['props']['src']);
        $this->assertSame('https://cdn.example/a.png', $widgets[2]['props']['src']);
        $this->assertSame('https://例え.テスト/画像 1.png', $widgets[3]['props']['src']);
        $this->assertSame('', $widgets[4]['props']['src']);
        $this->assertSame('', $widgets[5]['props']['src']);
        $this->assertSame('', $widgets[6]['props']['src']);
        $this->assertSame('', $widgets[7]['props']['src']);
    }

    public function test_no_intl_hostname_fallback_is_conservative_with_lengths(): void
    {
        foreach (['例え.テスト', 'bücher.example', 'xn--r8jz45g.xn--zckzah', 'example.test.', 'localhost'] as $host) {
            $this->assertNotNull(Url::asciiHost($host, true), $host);
        }

        $maxHost = str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61);
        $tooLongHost = $maxHost.'.xx';
        $unsafe = [
            '', '.', '..', 'example..', '.example', 'bad host', '-bad.example',
            'bad-.example', 'a_b.example', str_repeat('a', 64).'.example', $tooLongHost,
        ];
        foreach ($unsafe as $host) {
            $this->assertNull(Url::asciiHost($host, true), $host);
        }
        $this->assertSame($maxHost, Url::asciiHost($maxHost, true));
    }

    public function test_no_intl_fallback_validates_existing_ace_labels_like_idna(): void
    {
        foreach (['xn--bcher-kva.example', 'xn--fiqs8s', 'example.com'] as $host) {
            $this->assertNotNull(Url::asciiHost($host, true), $host);
        }

        foreach (['xn--aaaa', 'xn--', 'xn--%', 'xn--bcher-kva.xn--aaaa.example'] as $host) {
            $this->assertNull(Url::asciiHost($host, true), $host);
        }
    }

    public function test_widget_urls_share_the_hardened_url_helper_with_settings(): void
    {
        $cases = [
            'https://bücher.example/über uns' => 'https://bücher.example/über uns',
            'https://example。com/x' => 'https://example。com/x',
            'https://xn--r8jz45g.xn--zckzah/パス' => 'https://xn--r8jz45g.xn--zckzah/パス',
            '/un' => '/un',
            '#anchor' => '#anchor',
            '//host' => '#',
            'javascript:alert(1)' => '#',
            'https://bad host/' => '#',
            'https://' => '#',
            '' => '#',
            'ftp://example.test/file' => '#',
        ];
        foreach ($cases as $url => $expected) {
            $this->assertSame($expected, Page::url($url), $url);
        }
    }

    public function test_layout_column_count_is_enforced(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'thirds',
                'columns' => [
                    ['widgets' => []],
                ],
            ]],
        ]);

        $this->assertCount(3, $clean['sections'][0]['columns']);
    }

    public function test_style_overrides_are_whitelisted_and_clamped(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'style' => [
                    'color' => '#FF0000',
                    'fs' => '200px',          // out of range
                    'btn_fs' => '20px',
                    'max' => '720px',
                    'pad' => ['10px', '10px', '10px', '10px'],
                    'fw' => '999',            // not an allowed weight
                    'ta' => 'center',
                    'opacity' => 1.5,         // clamped to 1
                    'unknown' => 'x',         // dropped
                ],
                'columns' => [[
                    'widgets' => [[
                        'type' => 'heading',
                        'props' => ['text' => 'Hi'],
                        'style' => ['bg' => '#00FF00', 'radius' => '12px', 'hover' => ['lift' => '4px', 'color' => '#123456']],
                    ]],
                ]],
            ]],
        ]);

        $section = $clean['sections'][0];
        $this->assertSame('#ff0000', $section['style']['color']);
        $this->assertArrayNotHasKey('fs', $section['style']);
        $this->assertSame('20px', $section['style']['btn_fs']);
        $this->assertSame('720px', $section['style']['max']);
        $this->assertSame(['10px', '10px', '10px', '10px'], $section['style']['pad']);
        $this->assertArrayNotHasKey('fw', $section['style']);
        $this->assertSame('center', $section['style']['ta']);
        $this->assertSame('1', $section['style']['opacity']);
        $this->assertArrayNotHasKey('unknown', $section['style']);

        $widgetStyle = $section['columns'][0]['widgets'][0]['style'];
        $this->assertSame('#00ff00', $widgetStyle['bg']);
        $this->assertSame('12px', $widgetStyle['radius']);
        $this->assertSame('4px', $widgetStyle['hover']['lift']);
        $this->assertSame('#123456', $widgetStyle['hover']['color']);
    }

    public function test_style_rejects_injection_payloads(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'style' => [
                    'fs' => '18px;background:url(javascript:alert(1))',
                    'btn_fs' => '20px;background:url(javascript:alert(1))',
                    'color' => 'red;}body{display:none',
                    'pad' => ['1px', '2px', '3px', '4px;position:fixed'],
                    'bg' => 'url(https://evil.example/x.png)',
                ],
                'columns' => [[
                    'widgets' => [[
                        'type' => 'heading',
                        'props' => ['text' => 'Hi'],
                        'style' => ['hover' => ['bg' => 'expression(alert(1))', 'color' => 'javascript:alert(1)']],
                    ]],
                ]],
            ]],
        ]);

        $this->assertSame([], $clean['sections'][0]['style']);
        $this->assertSame([], $clean['sections'][0]['columns'][0]['widgets'][0]['style']);
    }

    public function test_style_vars_and_classes_only_emit_known_output(): void
    {
        $style = Page::sanitizeStyle([
            'color' => '#112233',
            'btn_fs' => '17px',
            'pad' => ['4px', '8px', '4px', '8px'],
            'ta' => 'center',
            'shadow' => 'md',
            'hover' => ['bg' => '#445566', 'lift' => '2px'],
        ]);

        $vars = Page::styleVars($style);
        $this->assertStringContainsString('--czw-el-color:#112233;', $vars);
        $this->assertStringContainsString('--czw-el-btn-fs:17px;', $vars);
        $this->assertStringContainsString('--czw-el-pad-t:4px;', $vars);
        $this->assertStringContainsString('--czw-el-pad-r:8px;', $vars);
        $this->assertStringContainsString('--czw-el-hover-bg:#445566;', $vars);
        $this->assertStringContainsString('--czw-el-hover-lift:2px;', $vars);

        $classes = Page::styleClasses($style);
        $this->assertStringContainsString('czw-el-color', $classes);
        $this->assertStringContainsString('czw-el-btn-fs', $classes);
        $this->assertStringContainsString('czw-el-ta', $classes);
        $this->assertStringContainsString('czw-el-shadow-md', $classes);
        $this->assertStringContainsString('czw-el-hover-bg', $classes);
        $this->assertStringContainsString('czw-el-hover-move', $classes);
    }

    public function test_widget_variant_is_whitelisted(): void
    {
        $clean = Page::sanitize([
            'sections' => [[
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [
                        ['type' => 'hero', 'props' => ['title' => 'A', 'variant' => 'split']],
                        ['type' => 'hero', 'props' => ['title' => 'B', 'variant' => 'evil']],
                        ['type' => 'text', 'props' => ['text' => 'C']],
                    ],
                ]],
            ]],
        ]);

        $widgets = $clean['sections'][0]['columns'][0]['widgets'];
        $this->assertSame('split', $widgets[0]['props']['variant']);
        $this->assertSame('centered', $widgets[1]['props']['variant']);
        $this->assertArrayNotHasKey('variant', $widgets[2]['props']);
    }

    public function test_native_homepage_sections_map_to_editable_widgets_or_are_skipped(): void
    {
        $hero = Page::mapSectionToWidgets('hero', [
            'title' => 'Homepage title',
            'description' => 'Existing site description',
            'badge_text' => 'Existing badge',
            'stat_1_text' => 'Existing stat',
            'callout_2_text' => 'Existing callout',
            'cta_text' => 'Continue',
            'cta_url' => '/client/register',
        ]);
        $heroProps = $hero['columns'][0]['widgets'][0]['props'];
        $this->assertSame('hero', $hero['columns'][0]['widgets'][0]['type']);
        $this->assertSame('Existing site description', $heroProps['description']);
        $this->assertSame('Existing badge', $heroProps['badge_text']);
        $this->assertSame('Existing stat', $heroProps['stat_1_text']);
        $this->assertSame('Existing callout', $heroProps['callout_2_text']);

        $domain = Page::mapSectionToWidgets('domain-search', [
            'title' => 'Find a domain',
            'subtitle' => 'Search available names',
            'placeholder' => 'yourname.example',
        ]);
        $this->assertSame('domain-search', $domain['columns'][0]['widgets'][0]['type']);
        $this->assertSame('yourname.example', $domain['columns'][0]['widgets'][0]['props']['placeholder']);

        $apps = Page::mapSectionToWidgets('docker-apps', [
            'title' => 'Available applications',
            'subtitle' => 'Browse the current catalogue',
            'limit' => '48',
            'point_1' => 'Operator-provided highlight',
        ]);
        $this->assertSame('docker-apps', $apps['columns'][0]['widgets'][0]['type']);
        $this->assertSame('48', $apps['columns'][0]['widgets'][0]['props']['limit']);
        $this->assertSame('Operator-provided highlight', $apps['columns'][0]['widgets'][0]['props']['point_1']);

        $infrastructure = Page::mapSectionToWidgets('infrastructure', [
            'title' => 'Infrastructure',
            'subtitle' => 'Operator-provided summary',
            'cards' => json_encode([['icon' => 'ri-server-line', 'title' => 'Configured feature', 'desc' => 'Configured detail']]),
        ]);
        $this->assertSame('features', $infrastructure['columns'][0]['widgets'][0]['type']);
        $this->assertSame('Configured feature', $infrastructure['columns'][0]['widgets'][0]['props']['items'][0]['title']);

        $hosting = Page::mapSectionToWidgets('hosting-plans', [
            'title' => 'Hosting products',
            'promo_title' => 'Existing promotion',
            'promo_text' => 'Existing promotion details',
            'promo_cta' => 'View plans',
            'promo_icon' => 'ri-gift-line',
        ]);
        $this->assertSame('hosting', $hosting['columns'][0]['widgets'][0]['props']['product_type']);
        $this->assertSame('Existing promotion', $hosting['columns'][0]['widgets'][0]['props']['aside_title']);

        $vps = Page::mapSectionToWidgets('vps-plans', [
            'title' => 'Server products',
            'visual_title' => 'Existing visual title',
            'visual_desc' => 'Existing visual description',
        ]);
        $this->assertSame('vps', $vps['columns'][0]['widgets'][0]['props']['product_type']);
        $this->assertSame('Existing visual description', $vps['columns'][0]['widgets'][0]['props']['aside_text']);

        $promos = Page::mapSectionToWidgets('promo-cards', [
            'cards' => json_encode([[
                'title' => 'Existing offer',
                'old_price' => '$10',
                'new_price' => '$8',
                'cta_text' => 'View offer',
                'cta_url' => '/client/store',
            ]]),
        ]);
        $this->assertSame('promo-cards', $promos['columns'][0]['widgets'][0]['type']);
        $this->assertSame('$8', $promos['columns'][0]['widgets'][0]['props']['items'][0]['new_price']);

        $stats = Page::mapSectionToWidgets('stats', [
            'items' => json_encode([['number' => '5', 'suffix' => '+', 'label' => 'Configured metric']]),
        ]);
        $this->assertSame('5+', $stats['columns'][0]['widgets'][0]['props']['items'][0]['value']);

        $testimonials = Page::mapSectionToWidgets('testimonials', [
            'subtitle' => 'Existing subtitle',
            'items' => json_encode([['text' => 'Existing quote', 'name' => 'Existing author', 'role' => 'Existing role']]),
        ]);
        $this->assertSame('Existing quote', $testimonials['columns'][0]['widgets'][0]['props']['items'][0]['quote']);
        $this->assertSame('Existing subtitle', $testimonials['columns'][0]['widgets'][0]['props']['subtitle']);

        $cta = Page::mapSectionToWidgets('cta-banner', [
            'title' => 'Existing CTA',
            'cta_text' => 'Continue',
            'cta_url' => '/client/register',
            'note_text' => 'Existing note',
        ]);
        $ctaProps = $cta['columns'][0]['widgets'][0]['props'];
        $this->assertSame('Continue', $ctaProps['button_label']);
        $this->assertSame('/client/register', $ctaProps['button_url']);
        $this->assertSame('Existing note', $ctaProps['note']);

        $this->assertNull(Page::mapSectionToWidgets('unsupported-native-section', ['title' => 'Do not turn this into a blank heading']));
    }

    public function test_import_placeholder_repair_preserves_other_content_and_only_replaces_untouched_placeholders(): void
    {
        $document = Page::sanitize(['sections' => [
            [
                'id' => 'seed-docker-apps',
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-app-heading',
                        'type' => 'heading',
                        'class' => 'keep-this',
                        'props' => ['text' => 'Docker Apps', 'level' => '2', 'align' => 'center'],
                    ]],
                ]],
            ],
            [
                'id' => 'custom-section',
                'layout' => 'full',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'custom-title',
                        'type' => 'heading',
                        'props' => ['text' => 'Operator custom title'],
                    ]],
                ]],
            ],
        ]]);

        $repaired = Page::repairImportedPlaceholders($document, [
            'docker-apps' => ['title' => 'Current app catalogue'],
        ]);

        $repairedWidget = $repaired['sections'][0]['columns'][0]['widgets'][0];
        $this->assertSame('docker-apps', $repairedWidget['type']);
        $this->assertSame('Current app catalogue', $repairedWidget['props']['title']);
        $this->assertSame('seed-app-heading', $repairedWidget['id']);
        $this->assertSame('keep-this', $repairedWidget['class']);
        $this->assertSame($document['sections'][1], $repaired['sections'][1]);

        $editedPlaceholder = $document;
        $editedPlaceholder['sections'][0]['columns'][0]['widgets'][0]['props']['text'] = 'My edited apps heading';
        $this->assertSame(
            $editedPlaceholder,
            Page::repairImportedPlaceholders($editedPlaceholder, ['docker-apps' => ['title' => 'Current app catalogue']])
        );
    }

    public function test_item_urls_are_sanitized_without_changing_price_copy(): void
    {
        $clean = Page::sanitize(['sections' => [[
            'layout' => 'full',
            'columns' => [['widgets' => [[
                'type' => 'promo-cards',
                'props' => ['items' => [[
                    'title' => 'Offer',
                    'new_price' => '$9.99',
                    'cta_url' => 'javascript:alert(1)',
                ]]],
            ]]]],
        ]]]);

        $item = $clean['sections'][0]['columns'][0]['widgets'][0]['props']['items'][0];
        $this->assertSame('$9.99', $item['new_price']);
        $this->assertSame('#', $item['cta_url']);
    }

    public function test_illustration_variants_whitelist_the_registry_and_default_to_the_banner(): void
    {
        // Phase-2 variants are stored keys; unknown values fall back to the
        // launch banner so old documents keep rendering.
        $accepted = ['banner', 'panel', 'wordpress', 'migration', 'support', 'studio'];
        foreach (['cloud-servers', 'vps-rack', 'ssl-shield', 'domain-globe', 'database', 'security-scan', 'cdn', 'backup', 'monitoring', 'team', 'rocket', 'mail', 'checkout'] as $variant) {
            $accepted[] = $variant;
            $clean = Page::sanitize(['sections' => [[
                'layout' => 'full',
                'columns' => [['widgets' => [[
                    'type' => 'illustration',
                    'props' => ['variant' => $variant],
                ]]]],
            ]]]);
            $this->assertSame($variant, $clean['sections'][0]['columns'][0]['widgets'][0]['props']['variant']);
        }
        $this->assertCount(19, $accepted);

        $clean = Page::sanitize(['sections' => [[
            'layout' => 'full',
            'columns' => [['widgets' => [[
                'type' => 'illustration',
                'props' => ['variant' => 'injected-payload'],
            ]]]],
        ]]]);
        $this->assertSame('banner', $clean['sections'][0]['columns'][0]['widgets'][0]['props']['variant']);
    }

    public function test_html_widget_keeps_allowlisted_tables_and_strips_the_rest(): void
    {
        $clean = Page::sanitize(['sections' => [[
            'layout' => 'full',
            'columns' => [['widgets' => [[
                'type' => 'html',
                'props' => ['html' =>
                    '<h2>2. Settings</h2>'
                    .'<table><thead><tr><th style="width:32%">Purpose</th></tr></thead>'
                    .'<tbody><tr><td onclick="alert(1)"><strong>IMAP</strong></td><td>993</td></tr></tbody></table>'
                    .'<ul><li><code>465</code> SSL</li></ul>'
                    .'<script>alert(2)</script>'
                    .'<div class="legal-note"><p>Note text survives the wrapper.</p></div>'
                ],
            ]]]],
        ]]]);

        $html = $clean['sections'][0]['columns'][0]['widgets'][0]['props']['html'];
        $this->assertStringContainsString('<h2>2. Settings</h2>', $html);
        $this->assertStringContainsString('<table><thead><tr><th>Purpose</th></tr></thead><tbody><tr><td><strong>IMAP</strong></td><td>993</td></tr></tbody></table>', $html);
        $this->assertStringContainsString('<ul><li><code>465</code> SSL</li></ul>', $html);
        $this->assertStringContainsString('<p>Note text survives the wrapper.</p>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('alert(2)', $html);
        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('class=', $html);
        $this->assertStringNotContainsString('div', $html);
    }

    public function test_editor_validation_accepts_twenty_widgets_and_rejects_the_twenty_first_without_changing_legacy_sanitizing(): void
    {
        $widget = ['type' => 'heading', 'props' => ['text' => 'Widget']];
        $raw = ['sections' => [[
            'layout' => 'full',
            'columns' => [['widgets' => array_fill(0, Page::MAX_WIDGETS_PER_COLUMN, $widget)]],
        ]]];

        $this->assertNull(Page::editorValidationError($raw));

        $raw['sections'][0]['columns'][0]['widgets'][] = $widget;
        $this->assertSame(
            'Section 1, column 1 has 21 widgets. A column can hold at most 20; move or remove widgets before saving. Your draft was not changed.',
            Page::editorValidationError($raw)
        );
        $this->assertCount(
            Page::MAX_WIDGETS_PER_COLUMN,
            Page::sanitize($raw)['sections'][0]['columns'][0]['widgets'],
            'the stored-row sanitiser keeps its existing cap; editor controllers must preflight writes'
        );
    }

    public function test_editor_validation_rejects_nonempty_overflow_columns_and_preserves_legacy_sanitizing(): void
    {
        $widget = ['type' => 'heading', 'props' => ['text' => 'Keep me']];
        $raw = ['sections' => [[
            'layout' => 'half',
            'columns' => [
                ['widgets' => [$widget]],
                ['widgets' => []],
                ['widgets' => [$widget]],
            ],
        ]]];

        $error = Page::editorValidationError($raw);
        $this->assertIsString($error);
        $this->assertStringContainsString('overflow column 3', $error);
        $this->assertStringContainsString('your draft was not changed', $error);

        $clean = Page::sanitize($raw);
        $this->assertCount(2, $clean['sections'][0]['columns']);
        $this->assertSame([], $clean['sections'][0]['columns'][1]['widgets']);
    }

    public function test_editor_validation_rejects_the_forty_first_section_before_the_legacy_cap(): void
    {
        $section = ['layout' => 'full', 'columns' => [['widgets' => []]]];
        $raw = ['sections' => array_fill(0, Page::MAX_SECTIONS + 1, $section)];

        $error = Page::editorValidationError($raw);
        $this->assertIsString($error);
        $this->assertStringContainsString('at most 40 sections', $error);
        $this->assertCount(Page::MAX_SECTIONS, Page::sanitize($raw)['sections']);
    }
}
