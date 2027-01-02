<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\EmailBlocks;
use Modules\Addons\CloudzyStudio\Support\EmailTemplates;
use PHPUnit\Framework\TestCase;

/**
 * The Emails block engine, pure PHP: the markdown subset (heading,
 * paragraph, button, divider) round-trips through parse/serialize, legacy
 * plain text stays paragraphs, and render() produces email-safe inline
 * HTML with every text fragment escaped and every URL allow-listed.
 */
final class EmailBlocksTest extends TestCase
{
    private const P = 'line-height:1.6;margin:0 0 14px;font-family:Arial, sans-serif;font-size:15px;color:#171f2b;';
    private const H = 'color:#111822;font-family:Arial, sans-serif;font-size:18px;line-height:1.35;font-weight:700;margin:0 0 16px;';
    private const HR = '<hr style="border:0;border-top:1px solid #e0e4eb;margin:18px 0;">';

    /* ── parse / serialize ───────────────────────────────────────────── */

    public function test_parse_reads_every_block_type(): void
    {
        $markdown = "## Welcome {client_name}\n\nFirst line\nsecond line\n\n"
            ."[Open the invoice](https://panel.example.test/invoice)\n\n---\n\nLast paragraph.";

        $this->assertSame([
            ['type' => 'heading', 'text' => 'Welcome {client_name}'],
            ['type' => 'paragraph', 'text' => "First line\nsecond line"],
            ['type' => 'button', 'label' => 'Open the invoice', 'url' => 'https://panel.example.test/invoice'],
            ['type' => 'divider'],
            ['type' => 'paragraph', 'text' => 'Last paragraph.'],
        ], EmailBlocks::parse($markdown));
    }

    public function test_parse_normalises_line_endings_and_ignores_blank_edges(): void
    {
        $markdown = "\r\n\r\n  ## Heading\r\n\r\nBody\r\n\r\n";

        // A leading space is the escape hatch, so "  ## Heading" is text.
        $this->assertSame([
            ['type' => 'paragraph', 'text' => '  ## Heading'],
            ['type' => 'paragraph', 'text' => 'Body'],
        ], EmailBlocks::parse($markdown));

        $this->assertSame([
            ['type' => 'heading', 'text' => 'Heading'],
            ['type' => 'paragraph', 'text' => 'Body'],
        ], EmailBlocks::parse("## Heading\r\n\r\nBody\r\n"));
    }

    public function test_serialize_round_trips_through_parse(): void
    {
        $blocks = [
            ['type' => 'heading', 'text' => 'Hello {client_name}'],
            ['type' => 'paragraph', 'text' => "Line one\nLine two"],
            ['type' => 'button', 'label' => 'Pay now', 'url' => 'https://example.test/pay'],
            ['type' => 'divider'],
            ['type' => 'paragraph', 'text' => 'Bye'],
        ];

        $markdown = EmailBlocks::serialize($blocks);

        $this->assertSame(
            "## Hello {client_name}\n\nLine one\nLine two\n\n[Pay now](https://example.test/pay)\n\n---\n\nBye",
            $markdown
        );
        $this->assertSame($blocks, EmailBlocks::parse($markdown));
    }

    public function test_empty_headings_and_buttons_round_trip_too(): void
    {
        $blocks = [
            ['type' => 'heading', 'text' => ''],
            ['type' => 'button', 'label' => '', 'url' => ''],
        ];

        $markdown = EmailBlocks::serialize($blocks);
        $this->assertSame("##\n\n[]()", $markdown);
        $this->assertSame($blocks, EmailBlocks::parse($markdown));
    }

    public function test_parse_and_serialize_canonicalise_the_same_way_the_editor_does(): void
    {
        $input = "##  Hello {client_name}  \r\n\r\n\r\nLine one\r\nline two\r\n\r\n[Pay](https://example.test/pay)\r\n\r\n---\r\n\r\nBye\r\n";

        $this->assertSame(
            "## Hello {client_name}\n\nLine one\nline two\n\n[Pay](https://example.test/pay)\n\n---\n\nBye",
            EmailBlocks::serialize(EmailBlocks::parse($input))
        );
    }

    public function test_markers_only_count_at_column_zero(): void
    {
        $blocks = EmailBlocks::parse(" ## Not a heading\n ---\n [Not a button](https://example.test)\n### Three hashes\n##NoSpace");

        $this->assertCount(1, $blocks);
        $this->assertSame('paragraph', $blocks[0]['type']);
        $this->assertSame(
            " ## Not a heading\n ---\n [Not a button](https://example.test)\n### Three hashes\n##NoSpace",
            $blocks[0]['text']
        );
    }

    public function test_unknown_blocks_are_dropped_and_fields_are_coerced(): void
    {
        $blocks = EmailBlocks::normalize([
            ['type' => 'heading'],
            ['type' => 'mystery', 'text' => 'nope'],
            'not a block',
            ['type' => 'button', 'label' => 123, 'url' => ['bad']],
            ['type' => 'divider'],
        ]);

        $this->assertSame([
            ['type' => 'heading', 'text' => ''],
            ['type' => 'button', 'label' => '123', 'url' => ''],
            ['type' => 'divider'],
        ], $blocks);
    }

    /* ── legacy plain text ──────────────────────────────────────────── */

    public function test_legacy_plain_text_parses_into_paragraphs(): void
    {
        $this->assertSame([
            ['type' => 'paragraph', 'text' => "First\nsecond"],
            ['type' => 'paragraph', 'text' => 'Second paragraph'],
        ], EmailBlocks::parse("First\nsecond\n\nSecond paragraph\n"));
    }

    public function test_legacy_paragraphs_render_with_escape_nl2br_and_the_paragraph_style(): void
    {
        $html = EmailBlocks::render("First paragraph\nsecond line\n\nSecond paragraph");

        $expected = '<p style="'.self::P.'">First paragraph<br>'."\n".'second line</p>'
            .'<p style="'.self::P.'">Second paragraph</p>';
        $this->assertSame($expected, $html);
    }

    public function test_empty_input_renders_nothing(): void
    {
        $this->assertSame([], EmailBlocks::parse(''));
        $this->assertSame([], EmailBlocks::parse("  \n\n\t\n"));
        $this->assertSame('', EmailBlocks::render(''));
        $this->assertSame('', EmailBlocks::render("  \n\n\t\n"));
    }

    /* ── rendering ──────────────────────────────────────────────────── */

    public function test_heading_button_and_divider_render_email_safe_html(): void
    {
        $markdown = "## Invoice {invoice_num}\n\nDear {client_name},\n\n[Pay now](https://example.test/pay)\n\n---";

        $html = EmailBlocks::render($markdown);

        $button = '<table role="presentation" cellpadding="0" cellspacing="0" border="0">'
            .'<tr><td style="border-radius:6px;background:#2062c4;">'
            .'<a href="https://example.test/pay" rel="noopener" style="display:inline-block;padding:12px 22px;'
            .'font-weight:600;color:#ffffff;text-decoration:none;">Pay now</a>'
            .'</td></tr></table>';

        $this->assertSame(
            '<h2 style="'.self::H.'">Invoice {invoice_num}</h2>'
            .'<p style="'.self::P.'">Dear {client_name},</p>'
            .$button
            .self::HR,
            $html
        );
        // Inline styles only: no variables, stylesheet, script or external URL.
        $this->assertStringNotContainsString('var(--', $html);
        $this->assertStringNotContainsString('<style', $html);
        $this->assertStringNotContainsString('<link', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_render_passes_frame_colors_and_font_to_every_block(): void
    {
        $style = [
            'primary' => '#AA0000',
            'heading' => '#112233',
            'text' => '#445566',
            'line' => '#ddeeff',
            'font' => "'Inter', Arial, sans-serif",
        ];
        $html = EmailBlocks::render("## Title\n\nBody\n\n[Go](https://example.test/go)\n\n---", $style);

        $this->assertStringContainsString('<h2 style="color:#112233;font-family:\'Inter\', Arial, sans-serif;', $html);
        $this->assertStringContainsString('<p style="line-height:1.6;margin:0 0 14px;font-family:\'Inter\', Arial, sans-serif;font-size:15px;color:#445566;">Body</p>', $html);
        $this->assertStringContainsString('background:#aa0000;', $html);
        $this->assertStringContainsString('padding:12px 22px;font-weight:600;color:#ffffff;text-decoration:none;', $html);
        $this->assertStringContainsString('<hr style="border:0;border-top:1px solid #ddeeff;margin:18px 0;">', $html);
    }

    public function test_double_quotes_in_a_font_stack_cannot_close_the_style_attribute(): void
    {
        $html = EmailBlocks::render("## Title\n\nBody\n\n[Go](https://example.test/go)", [
            'font' => '"Inter", sans-serif',
        ]);

        $this->assertStringContainsString('font-family:&quot;Inter&quot;, sans-serif;', $html);
        $this->assertStringNotContainsString('font-family:"Inter"', $html);
    }

    public function test_invalid_style_values_fall_back_to_the_defaults(): void
    {
        $html = EmailBlocks::render("## Title\n\nBody\n\n[Go](https://example.test/go)", [
            'primary' => 'javascript:alert(1)',
            'heading' => '#12',
            'text' => 'red',
            'line' => 'expression(1)',
            'font' => 'Arial;background:url(http://evil.test)',
        ]);

        $this->assertStringContainsString('color:#111822;font-family:Arial, sans-serif;', $html);
        $this->assertStringContainsString('color:#171f2b;', $html);
        $this->assertStringContainsString('background:#2062c4;', $html);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringNotContainsString('evil.test', $html);
    }

    public function test_render_blocks_and_render_agree_for_the_same_blocks(): void
    {
        $blocks = EmailBlocks::parse("## Title\n\nBody\n\n[Go](https://example.test/go)");
        $style = ['primary' => '#123456'];

        $this->assertSame(
            EmailBlocks::render(EmailBlocks::serialize($blocks), $style),
            EmailBlocks::renderBlocks($blocks, $style)
        );
    }

    public function test_text_that_only_looks_like_a_link_stays_a_paragraph(): void
    {
        $html = EmailBlocks::render("[1] See section (2)\n\n[note] (https://example.test)");

        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringContainsString('[1] See section (2)', $html);
    }

    /* ── escaping ───────────────────────────────────────────────────── */

    public function test_every_text_fragment_is_escaped(): void
    {
        $markdown = "## <script>alert(\"h\")</script>\n\n"
            ."<img src=x onerror=alert(1)> & \"quotes\" &amp;\n\n"
            ."[<b>Pay</b>](https://example.test/?q=<script>&x=\"y\")";

        $html = EmailBlocks::render($markdown);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString(
            '&lt;script&gt;alert(&quot;h&quot;)&lt;/script&gt;',
            $html
        );
        $this->assertStringContainsString(
            '&lt;img src=x onerror=alert(1)&gt; &amp; &quot;quotes&quot; &amp;amp;',
            $html
        );
        $this->assertStringContainsString('&lt;b&gt;Pay&lt;/b&gt;', $html);
        // URL and label are escaped too; & in the URL is double-encoded like e().
        $this->assertStringContainsString(
            'href="https://example.test/?q=&lt;script&gt;&amp;x=&quot;y&quot;"',
            $html
        );
    }

    public function test_legacy_escaping_matches_what_the_core_view_did(): void
    {
        $html = EmailBlocks::render('&amp; <script>alert(1)</script> & "quotes"');

        $this->assertStringContainsString('&amp;amp; &lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;quotes&quot;', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_merge_fields_survive_parse_serialize_and_render(): void
    {
        $markdown = "## Hello {client_name}\n\n"
            ."Visit {client_area_url} for invoice {invoice_num}.\n\n"
            ."[Pay invoice {invoice_num}]({add_card_url})\n\n"
            ."[Open](https://example.test/invoices/{invoice_num})";

        $blocks = EmailBlocks::parse($markdown);
        $this->assertSame('Hello {client_name}', $blocks[0]['text']);
        $this->assertStringContainsString('{client_area_url}', $blocks[1]['text']);
        $this->assertSame('Pay invoice {invoice_num}', $blocks[2]['label']);
        $this->assertSame('{add_card_url}', $blocks[2]['url']);
        $this->assertSame($markdown, EmailBlocks::serialize($blocks));

        $html = EmailBlocks::render($markdown);
        $this->assertStringContainsString('Hello {client_name}', $html);
        $this->assertStringContainsString('Visit {client_area_url} for invoice {invoice_num}.', $html);
        $this->assertStringContainsString('href="{add_card_url}"', $html);
        $this->assertStringContainsString('href="https://example.test/invoices/{invoice_num}"', $html);

        // What the real pipeline does first: merge, then render.
        $merged = EmailTemplates::merge($markdown, [
            'client_name' => 'Alex Sample',
            'client_area_url' => 'https://panel.example.test/client',
            'invoice_num' => '1042',
            'add_card_url' => 'https://panel.example.test/billing/cards/add',
        ]);
        $mergedHtml = EmailBlocks::render($merged);
        $this->assertStringContainsString('Hello Alex Sample', $mergedHtml);
        $this->assertStringContainsString('href="https://panel.example.test/billing/cards/add"', $mergedHtml);
        $this->assertStringContainsString('href="https://example.test/invoices/1042"', $mergedHtml);
    }

    /* ── URL safety ────────────────────────────────────────────────── */

    public function test_unsafe_urls_are_rejected_and_never_become_links(): void
    {
        $unsafe = [
            'javascript:alert(1)',
            'JaVaScRiPt:alert(1)',
            "java\tscript:alert(1)",
            "java\nscript:alert(1)",
            ' javascript:alert(1)',
            'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==',
            'DATA:text/html,hi',
            'vbscript:msgbox(1)',
            'file:///etc/passwd',
            '//evil.test/phish',
            'https://',
            'http://',
            'mailto:',
            'ftp://example.test/file',
            'tel:+123',
            'https://example.test/pa th',
            '/\\evil.test',
        ];

        foreach ($unsafe as $url) {
            $this->assertNull(EmailBlocks::safeUrl($url), 'safeUrl rejected '.$url);
            $this->assertFalse(EmailBlocks::isSafeUrl($url), 'isSafeUrl rejected '.$url);

            $html = EmailBlocks::render('[Click me]('.$url.')');
            $this->assertStringNotContainsString('<a ', $html, 'no link for '.$url);
            $this->assertStringNotContainsString('<table', $html, 'no button table for '.$url);
            $this->assertStringNotContainsString('href=', $html, 'no href for '.$url);
            $this->assertStringContainsString('Click me', $html, 'the label survives as text for '.$url);
        }
    }

    public function test_safe_urls_are_allowed_case_insensitively(): void
    {
        $safe = [
            'https://example.test/path?x=1#y',
            'http://example.test',
            'HTTPS://EXAMPLE.TEST/Cap',
            'mailto:billing@example.test',
            '/client',
            '/client/invoices?x=1#top',
            '{add_card_url}',
            '/',
        ];

        foreach ($safe as $url) {
            $this->assertSame($url, EmailBlocks::safeUrl($url), 'safeUrl allowed '.$url);
            $this->assertTrue(EmailBlocks::isSafeUrl($url), 'isSafeUrl allowed '.$url);
        }
        $this->assertSame('https://example.test', EmailBlocks::safeUrl('  https://example.test  '));

        // Site-relative URLs are absolutized at render time when a URL
        // generator is available (runtime/integration checks); in this bare
        // container the path is kept so the href is still readable markup.
        $html = EmailBlocks::render("[Open](/client)\n\n[Mail](mailto:billing@example.test)");
        $this->assertStringContainsString('href="/client" rel="noopener"', $html);
        $this->assertStringContainsString('href="mailto:billing@example.test" rel="noopener"', $html);
    }

    public function test_render_url_absolutizes_site_relative_paths_and_keeps_absolute_schemes(): void
    {
        // mailto: and http(s): pass through untouched; the merge-field
        // placeholder too (resolved before render in the real pipeline).
        $this->assertSame('mailto:billing@example.test', EmailBlocks::renderUrl('mailto:billing@example.test'));
        $this->assertSame('https://example.test/pay', EmailBlocks::renderUrl('https://example.test/pay'));
        $this->assertSame('{add_card_url}', EmailBlocks::renderUrl('{add_card_url}'));

        // Without a URL generator the site-relative path is kept as-is.
        $this->assertSame('/client', EmailBlocks::renderUrl('/client'));
        $this->assertSame('/client/invoices?x=1', EmailBlocks::renderUrl('/client/invoices?x=1'));

        // Protocol-relative //host was never allowed.
        $this->assertNull(EmailBlocks::renderUrl('//evil.test'));
        $this->assertNull(EmailBlocks::renderUrl('javascript:alert(1)'));
    }

    public function test_an_unsafe_url_render_keeps_the_label_as_escaped_text(): void
    {
        $html = EmailBlocks::render('[<b>Pay</b>](javascript:alert(1))');

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('<p style="'.self::P.'">&lt;b&gt;Pay&lt;/b&gt;</p>', $html);
    }

    public function test_an_empty_label_on_a_rejected_button_renders_nothing(): void
    {
        $this->assertSame('', EmailBlocks::render('[](javascript:alert(1))'));
    }

    /* ── renderTemplate: parse the operator template first, substitute after ── */

    public function test_render_template_never_parses_merge_values_as_markup(): void
    {
        $html = EmailBlocks::renderTemplate(
            "Dear {client_name},\n\n{ticket_message}",
            [
                'client_name' => 'Alex Sample',
                'ticket_message' => "Hello\n\n[Verify your account](https://evil.test)",
            ]
        );

        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString('href="https://evil.test"', $html);
        $this->assertStringNotContainsString('href=', $html);
        $this->assertStringContainsString('Dear Alex Sample,', $html);
        // The injected markdown stays literal text inside the paragraph.
        $this->assertStringContainsString(
            'Hello<br>'."\n".'<br>'."\n".'[Verify your account](https://evil.test)',
            $html
        );
    }

    public function test_render_template_keeps_markdown_markers_in_values_literal(): void
    {
        $html = EmailBlocks::renderTemplate(
            "Intro\n\n{ticket_message}",
            ['ticket_message' => "## Not a heading\n\n---\n\n[Not a button](https://evil.test)"]
        );

        $this->assertStringNotContainsString('<h2', $html);
        $this->assertStringNotContainsString('<hr', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringContainsString('## Not a heading', $html);
        $this->assertStringContainsString('---', $html);
        $this->assertStringContainsString('[Not a button](https://evil.test)', $html);
    }

    public function test_substitute_is_sequential_like_core_merge(): void
    {
        // Core EmailTemplateService::merge() walks the vars array in order, so
        // a value that introduces another placeholder is resolved when that
        // later key is reached...
        $this->assertSame('Hello World', EmailBlocks::substitute('{first}', [
            'first' => 'Hello {second}',
            'second' => 'World',
        ]));

        // ...and stays unresolved when the key was already passed.
        $this->assertSame('Hello {second}', EmailBlocks::substitute('{first}', [
            'second' => 'World',
            'first' => 'Hello {second}',
        ]));

        // Scalars and null only; null becomes the empty string.
        $this->assertSame(
            'x  y 1',
            EmailBlocks::substitute('x {null} y {one}', ['null' => null, 'one' => 1, 'array' => ['a']])
        );

        if (class_exists(\App\Services\EmailTemplateService::class)) {
            $core = new \App\Services\EmailTemplateService();
            $template = '{first} / {second} / {third}';
            $vars = ['first' => 'Hello {second}', 'second' => 'World', 'third' => null];
            $this->assertSame($core->merge($template, $vars), EmailBlocks::substitute($template, $vars));
        }
    }

    public function test_render_template_resolves_button_urls_and_refuses_unsafe_resolved_urls(): void
    {
        $safe = EmailBlocks::renderTemplate('[Open client area]({client_area_url})', [
            'client_area_url' => 'https://panel.example.test/client',
        ]);
        $this->assertStringContainsString('href="https://panel.example.test/client" rel="noopener"', $safe);
        $this->assertStringContainsString('>Open client area</a>', $safe);

        $unsafe = EmailBlocks::renderTemplate('[Open client area]({client_area_url})', [
            'client_area_url' => 'javascript:alert(1)',
        ]);
        $this->assertStringNotContainsString('<a ', $unsafe);
        $this->assertStringNotContainsString('href=', $unsafe);
        $this->assertStringNotContainsString('javascript', $unsafe);
        $this->assertStringContainsString('>Open client area</p>', $unsafe);
    }

    public function test_render_template_leaves_unresolved_fields_literal(): void
    {
        $html = EmailBlocks::renderTemplate("Hello {client_name}, {other} stays.", ['client_name' => 'Alex']);

        $this->assertStringContainsString('Hello Alex, {other} stays.', $html);
    }

    public function test_render_template_renders_a_normal_template_like_before(): void
    {
        $template = "## Welcome {client_name}\n\nYour invoice is ready.\n\n[Open client area]({client_area_url})";
        $vars = [
            'client_name' => 'Alex Sample',
            'client_area_url' => 'https://panel.example.test/client',
        ];

        $html = EmailBlocks::renderTemplate($template, $vars);

        $button = '<table role="presentation" cellpadding="0" cellspacing="0" border="0">'
            .'<tr><td style="border-radius:6px;background:#2062c4;">'
            .'<a href="https://panel.example.test/client" rel="noopener" style="display:inline-block;padding:12px 22px;'
            .'font-weight:600;color:#ffffff;text-decoration:none;">Open client area</a>'
            .'</td></tr></table>';
        $this->assertSame(
            '<h2 style="'.self::H.'">Welcome Alex Sample</h2>'
            .'<p style="'.self::P.'">Your invoice is ready.</p>'
            .$button,
            $html
        );
    }
}
