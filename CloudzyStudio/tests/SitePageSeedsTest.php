<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\SitePageSeeds;
use PHPUnit\Framework\TestCase;

/**
 * "Import PNLCS default": the pure converter turns rendered core page
 * markup (the `article.legal-body` body every shipped page shares) into a
 * sanitized page document. No database and no view boot here — the guarded
 * render half (which resolves the datasets and renders the core views) runs
 * inside the admin where the settings table exists.
 */
final class SitePageSeedsTest extends TestCase
{
    /** A fragment shaped like the shipped legal bodies and page articles. */
    private const BODY = <<<'HTML'
<article class="legal-body">
    <p>These Terms are made between the Company and the Customer. Creating an account means you accept this Agreement.</p>
    <h2>1. Definitions</h2>
    <p><strong>Service</strong> means hosting. See the <a href="https://example.test/legal/aup">Acceptable Use Policy</a>.</p>
    <ul>
        <li><strong>Bank transfer:</strong> our details appear in your client area.</li>
        <li><strong>Card:</strong> processed by a licensed institution.</li>
    </ul>
    <h2>2. Fees</h2>
    <table>
        <thead><tr><th>Purpose</th><th>Port</th></tr></thead>
        <tbody>
            <tr><td><strong>IMAP</strong></td><td>993</td></tr>
            <tr><td><strong>SMTP</strong></td><td>465</td></tr>
        </tbody>
    </table>
    <div class="legal-note"><p>Keeping your own copy of your Content is your responsibility.</p></div>
    <script>alert(1)</script>
    <p onclick="alert(2)">Handlers are stripped, the text stays.</p>
    <iframe src="https://example.test/frame"></iframe>
</article>
HTML;

    public function test_conversion_produces_a_sanitized_structured_document(): void
    {
        $document = SitePageSeeds::documentFromCoreHtml(self::BODY, 'Terms of Service');

        $this->assertTrue(Page::isActive($document));
        $this->assertSame(1, $document['schema']);
        $this->assertNotEmpty($document['sections']);

        $widgets = [];
        foreach ($document['sections'] as $section) {
            foreach ($section['columns'] as $column) {
                foreach ($column['widgets'] as $widget) {
                    $widgets[] = $widget;
                }
            }
        }

        // The visible page title leads, then heading/html pairs in order.
        $this->assertSame('heading', $widgets[0]['type']);
        $this->assertSame('Terms of Service', $widgets[0]['props']['text']);
        $this->assertSame('1', $widgets[0]['props']['level']);

        $types = array_column($widgets, 'type');
        $this->assertContains('heading', $types);
        $this->assertContains('html', $types);
        $this->assertNotContains('script', $types);

        $levels = [];
        foreach ($widgets as $widget) {
            if ($widget['type'] === 'heading') {
                $levels[] = $widget['props']['level'];
            }
        }
        $this->assertContains('2', $levels);

        $html = implode("\n", array_map(
            static fn (array $widget): string => $widget['type'] === 'html' ? $widget['props']['html'] : '',
            $widgets
        ));
        $this->assertStringContainsString('<strong>Service</strong> means hosting.', $html);
        $this->assertStringContainsString('href="https://example.test/legal/aup"', $html);
        $this->assertStringContainsString('<ul>', $html);
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('<td>993</td>', $html);
        $this->assertStringContainsString('Keeping your own copy of your Content is your responsibility.', $html);
        $this->assertStringContainsString('Handlers are stripped, the text stays.', $html);
        // Nothing executable, framed or handler-bearing survives.
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('frame', $html);
        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringNotContainsString('class=', $html);
    }

    public function test_empty_markup_yields_an_inactive_document(): void
    {
        $this->assertFalse(Page::isActive(SitePageSeeds::documentFromCoreHtml('', 'Title')));
        $this->assertFalse(Page::isActive(SitePageSeeds::documentFromCoreHtml(
            '<article class="legal-body"><script>alert(1)</script><p onclick="x()">   </p></article>',
            'Title'
        )));
    }

    public function test_long_bodies_split_into_sections_within_the_widget_caps(): void
    {
        $paragraphs = '';
        for ($i = 0; $i < 60; $i++) {
            $paragraphs .= '<h2>Section '.($i + 1).'</h2><p>'.str_repeat('Words of the shipped legal text. ', 40).'</p>';
        }
        // No title: the count below is exactly the body's own widgets.
        $document = SitePageSeeds::documentFromCoreHtml(
            '<article class="legal-body">'.$paragraphs.'</article>',
            ''
        );

        $this->assertGreaterThan(1, count($document['sections']));
        foreach ($document['sections'] as $section) {
            foreach ($section['columns'] as $column) {
                $this->assertNotEmpty($column['widgets']);
                $this->assertLessThanOrEqual(20, count($column['widgets']), 'Page::sanitize keeps at most 20 widgets');
            }
        }

        // Every widget survives sanitize (no silent tail drop).
        $this->assertCount(120, array_merge(...array_map(
            static fn (array $section): array => array_merge(...array_map(
                static fn (array $column): array => $column['widgets'],
                $section['columns']
            )),
            $document['sections']
        )));
    }

    public function test_unknown_pages_answer_null_without_throwing(): void
    {
        $this->assertNull(SitePageSeeds::import('not-a-page'));
    }

    public function test_seeder_defaults_come_from_the_entry(): void
    {
        $entry = [
            'key' => 'legal/terms',
            'label' => 'Terms of Service',
            'title_key' => '',
            'description_key' => '',
            'seed_description' => 'The obligations on you and on us when you use our services.',
        ];

        $this->assertSame('Terms of Service', SitePageSeeds::defaultTitle($entry));
        $this->assertSame('The obligations on you and on us when you use our services.', SitePageSeeds::defaultDescription($entry));

        $entry['title_key'] = 'client.pages.about_title';
        $entry['description_key'] = 'client.pages.about_description';
        // In a bare container there is no translator; an untranslated key must
        // fall back to the label instead of printing the key.
        $this->assertSame('Terms of Service', SitePageSeeds::defaultTitle($entry));
    }
}
