<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Illuminate\Container\Container;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\SitePages;
use PHPUnit\Framework\TestCase;

/**
 * Public page registry, payload sanitiser and the addon-disabled guard.
 * Storage-backed save/preview/reset flows run in the PNLCS integration
 * checks; these unit tests stay database-free.
 */
final class SitePagesTest extends TestCase
{
    public function test_registry_lists_the_three_managed_public_pages(): void
    {
        $pages = SitePages::all();

        $this->assertSame(['about', 'ssl', 'mail-setup'], array_slice(array_column($pages, 'key'), 0, 3));
        $this->assertSame(['/about', '/ssl', '/guides/mail-setup'], array_slice(array_column($pages, 'path'), 0, 3));
        $this->assertSame(['pages.about', 'pages.ssl', 'pages.mail-setup'], array_slice(array_column($pages, 'route'), 0, 3));

        foreach (array_slice($pages, 0, 3) as $page) {
            $this->assertSame($page, SitePages::find($page['key']));
            $this->assertTrue(SitePages::isValidKey($page['key']));
            $this->assertSame($page['route'], SitePages::routeFor($page['key']));
            $this->assertStringEndsWith('.blade.php', $page['core_view']);
        }
        $this->assertNull(SitePages::find('legal-terms'));
        $this->assertFalse(SitePages::isValidKey('legal-terms'));
        $this->assertNull(SitePages::routeFor('missing'));
    }

    /**
     * The registry carries one entry per legal document the merged core
     * registry serves (core DOCUMENTS plus the theme's `legal` block), and
     * the derived key list feeds isValidKey. In this bare container the core
     * classes may be absent; the guard then degrades to the base pages, so
     * both shapes are accepted here.
     */
    public function test_legal_documents_join_the_registry_when_core_is_available(): void
    {
        $pages = SitePages::all();
        $keys = SitePages::keys();
        $legalKeys = array_values(array_filter($keys, static fn (string $key): bool => str_starts_with($key, 'legal/')));

        if (! class_exists(\App\Http\Controllers\LegalController::class)
            || ! class_exists(\App\Support\LegalDocuments::class)) {
            // Bare container: no core classes, no legal entries, no throw.
            $this->assertSame([], $legalKeys);
            $this->assertSame(['about', 'ssl', 'mail-setup'], $keys);

            return;
        }

        $this->assertContains('legal/terms', $keys);
        $this->assertContains('legal/privacy', $keys);
        $this->assertNotContains('legal/nope', $keys);

        $terms = SitePages::find('legal/terms');
        $this->assertNotNull($terms);
        $this->assertSame('legal/terms', $terms['key']);
        $this->assertSame('/legal/terms', $terms['path']);
        $this->assertSame('legal.show', $terms['route']);
        $this->assertSame('legal', $terms['core_kind']);
        $this->assertArrayNotHasKey('core_view', $terms);
        $this->assertSame('', $terms['title_key']);
        $this->assertNotSame('', $terms['label']);
        // One document replaces the text in every language; the summary says so.
        $this->assertStringContainsString('every language', $terms['summary']);
        $this->assertTrue(SitePages::isValidKey('legal/terms'));
        $this->assertTrue(SitePages::isValidKey('legal/kvkk'));
        $this->assertFalse(SitePages::isValidKey('legal/unknown'));
        $this->assertFalse(SitePages::isValidKey('legal/terms/reset'));
        $this->assertSame('legal.show', SitePages::routeFor('legal/terms'));

        foreach ($legalKeys as $key) {
            $slug = substr($key, 6);
            $this->assertMatchesRegularExpression('/^[a-z0-9-]{1,40}$/', $slug);
            $this->assertSame('/legal/'.$slug, SitePages::find($key)['path']);
        }
    }

    public function test_legal_keys_take_the_same_payload_contract(): void
    {
        $this->assertNull(SitePages::published('legal/terms'));
        $this->assertNull(SitePages::storedPayload('legal/terms'));
        $this->assertSame([], SitePages::revisions('legal/terms'));

        $payload = SitePages::sanitize([
            'title' => 'Our terms',
            'description' => 'A published replacement for the shipped terms.',
            'document' => ['sections' => [[
                'layout' => 'full',
                'columns' => [['widgets' => [[
                    'type' => 'html',
                    'props' => ['html' => '<h2>1. Definitions</h2><p><strong>Service</strong> means hosting.</p><script>alert(1)</script>'],
                ]]]],
            ]]],
        ]);
        $this->assertTrue(SitePages::isActive($payload));
        $this->assertStringNotContainsString('script', $payload['document']['sections'][0]['columns'][0]['widgets'][0]['props']['html']);
        $this->assertStringContainsString('Definitions', $payload['document']['sections'][0]['columns'][0]['widgets'][0]['props']['html']);
    }

    public function test_sanitize_truncates_plain_fields_and_sanitises_the_document(): void
    {
        $payload = SitePages::sanitize([
            'title' => '  '.str_repeat('T', 200).'  ',
            'description' => '  '.str_repeat('D', 400).'  ',
            'document' => ['sections' => [[
                'layout' => 'full',
                'background' => 'javascript:alert(1)',
                'columns' => [['widgets' => [[
                    'type' => 'illustration',
                    'props' => [
                        'variant' => 'banner',
                        'title' => 'A title',
                        'button_url' => 'javascript:alert(1)',
                    ],
                ]]]],
            ]]],
        ]);

        $this->assertSame(160, mb_strlen($payload['title']));
        $this->assertSame(300, mb_strlen($payload['description']));
        $this->assertTrue(SitePages::isActive($payload));
        $this->assertTrue(Page::isActive($payload['document']));
        $section = $payload['document']['sections'][0];
        $this->assertSame('default', $section['background']);
        $this->assertSame('#', $section['columns'][0]['widgets'][0]['props']['button_url']);
        $this->assertSame('banner', $section['columns'][0]['widgets'][0]['props']['variant']);
    }

    public function test_empty_or_unknown_documents_are_kept_inactive(): void
    {
        $empty = SitePages::sanitize(['document' => ['sections' => []]]);
        $this->assertFalse(SitePages::isActive($empty));
        $this->assertSame(['schema' => 1, 'sections' => []], $empty['document']);

        $this->assertFalse(SitePages::isActive(null));
        $this->assertFalse(SitePages::isActive(['document' => ['sections' => []]]));
        $this->assertTrue(SitePages::isActive(['document' => Page::sanitize(['sections' => [[
            'layout' => 'full',
            'columns' => [['widgets' => [['type' => 'heading', 'props' => ['text' => 'Hello']]]]],
        ]]])]));
    }

    public function test_invalid_keys_never_reach_storage(): void
    {
        $this->assertNull(SitePages::published('not-a-page'));
        $this->assertNull(SitePages::storedPayload('not-a-page'));
        $this->assertSame([], SitePages::revisions('not-a-page'));
        $this->assertNull(SitePages::routeFor('not-a-page'));

        $this->expectException(\InvalidArgumentException::class);
        SitePages::save('not-a-page', ['document' => Page::empty()]);
    }

    public function test_published_overrides_stop_when_the_addon_is_disabled(): void
    {
        $previous = Container::getInstance();
        $container = new Container();
        $container->instance(\App\Services\AddonManager::class, new class {
            public function isActive(string $addon): bool
            {
                return false;
            }
        });
        Container::setInstance($container);
        try {
            $this->assertSame([], SitePages::publishedAll());
            $this->assertNull(SitePages::published('about'));
            $this->assertNull(SitePages::published('ssl'));
            $this->assertNull(SitePages::published('mail-setup'));
        } finally {
            Container::setInstance($previous);
        }
    }

    public function test_controller_routes_and_preview_agree_with_legal_key_rules(): void
    {
        $routes = (string) file_get_contents(dirname(__DIR__).'/routes.php');
        $controller = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/SitePageController.php');

        // Legal slugs may contain digits (SitePages::legalEntries validates
        // /^[a-z0-9-]{1,40}$/), so the route key must accept them too.
        $this->assertStringContainsString("'key' => '(?:legal/)?[a-z0-9-]+'", $routes);
        preg_match("/'key' => '([^']+)'/", $routes, $match);
        $this->assertSame(1, preg_match('#^'.($match[1] ?? '').'$#', 'legal/terms-2026'));

        // A legal entry has no translation key: the preview falls back to the
        // entry label instead of an empty title.
        $this->assertStringContainsString('$defaultTitle !== \'\' ? $defaultTitle : (string) $entry[\'label\']', $controller);
        // The posted document JSON is decoded with the bounded depth.
        $this->assertStringContainsString('json_decode($rawDocument, true, SitePages::MAX_IMPORT_DEPTH)', $controller);
    }

    /**
     * The registry replicates core's availability contract: the tr_only
     * statutory forms drop out unless Country is TR or TurkishLegalForms is
     * on — the same filter LegalController::published() applies, so Studio
     * never lists or manages a document core would 404. In this bare
     * container the Setting model may be unusable; the guard then keeps the
     * full list (the same degradation the filter's catch encodes).
     */
    public function test_registry_matches_core_tr_availability_contract(): void
    {
        $controller = (string) file_get_contents(dirname(__DIR__).'/Support/SitePages.php');
        // Inside a PNLCS install the core controller sits at <install>/app;
        // a bare checkout (no runtime) skips the core-side assertion.
        $corePath = dirname(__DIR__, 4).'/app/Http/Controllers/LegalController.php';
        $core = is_file($corePath) ? (string) file_get_contents($corePath) : '';

        $filterMatchesCore = $core === '' || (
            str_contains($core, "Setting::get('Country', '')")
            && str_contains($core, "Setting::get('TurkishLegalForms', '0')")
        );

        $this->assertStringContainsString('tr_only', $controller, 'the registry filters tr_only documents');
        $this->assertStringContainsString("Setting::get('Country', '')", $controller);
        $this->assertStringContainsString("Setting::get('TurkishLegalForms', '0')", $controller);
        $this->assertTrue($filterMatchesCore, 'core must still read the same two Setting keys');

        // The filter runs before the entries are built, so a tr_only slug is
        // absent whenever the settings resolve to non-Turkish (unverifiable
        // in a bare container without a DB — the storage-backed coverage
        // pins the contract on the source level here).
        foreach (SitePages::keys() as $key) {
            if (str_starts_with($key, 'legal/')) {
                $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', substr($key, 6), $key);
            }
        }
    }

    /**
     * The editor's widget defaults map is keyed by widget TYPE: the old
     * array_map produced numeric keys and the JS read defaults[type], so
     * every default was silently lost to the '' fallback.
     */
    public function test_widget_defaults_map_is_keyed_by_type(): void
    {
        $controller = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/SitePageController.php');
        $this->assertStringContainsString('array_combine(Widgets::types(), array_map(', $controller);

        $editor = (string) file_get_contents(dirname(__DIR__).'/resources/views/admin/site-page-editor.blade.php');
        $this->assertStringContainsString('data-sp-defaults', $editor);
    }

    public function test_preview_disables_and_falls_back_without_the_theme(): void
    {
        $controller = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/SitePageController.php');
        $editor = (string) file_get_contents(dirname(__DIR__).'/resources/views/admin/site-page-editor.blade.php');

        // The guard answers the admin screen instead of a 500 on the missing
        // theme partial, and the editor disables Preview in the same case.
        $this->assertStringContainsString("view()->exists('page.document')", $controller);
        $this->assertStringContainsString('site-page-preview-unavailable', $controller);
        $this->assertStringContainsString('@if(! $themeActive) disabled', $editor);
        $this->assertFileExists(dirname(__DIR__).'/resources/views/admin/site-page-preview-unavailable.blade.php');
    }
}
