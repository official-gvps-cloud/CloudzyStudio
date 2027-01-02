<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Models\AddonSetting;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Modules\Addons\CloudzyStudio\Support\Decoration;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Style;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Illuminate\Database\Schema\Blueprint;

/**
 * The Style Builder's own config export/import: the shape whitelist that
 * gates the POST route, and a real export → import round trip. The
 * whitelist tests are pure PHP; the round trip runs against a bare
 * Eloquent sqlite container like SettingsBackupRoundTripTest.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AppearanceImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $app = new Container();
        Container::setInstance($app);
        $app->instance('request', Request::create('/'));
        $capsule = new Manager($app);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->bootEloquent();
        $app->instance('db', $capsule->getDatabaseManager());
        $app->instance('db.schema', $capsule->getConnection()->getSchemaBuilder());
        $app->instance('encrypter', new Encrypter(random_bytes(32), 'AES-256-CBC'));
        $app->instance('cache', new Repository(new ArrayStore()));
        Facade::setFacadeApplication($app);

        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('addon');
            $table->string('setting');
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['addon', 'setting']);
        });

        // Prime the storage exactly like a live install: the first style read
        // runs migrateLegacy(), which seeds the schema-2 rows and the marker.
        // Without this a saveLayout() written before any read would be
        // clobbered by the migration on the next exportAppearance().
        Settings::style();
    }

    /** The exact shape Settings::exportAppearance() streams, built from the real stored row. */
    private function appearance(): array
    {
        // A REAL layout row: saveLayout() writes the resolved row with its
        // schema marker, so the exported file always carries 'schema'.
        $guest = Settings::LAYOUT_DEFAULTS;
        $guest['guest_navigation'] = 'sidebar';
        $guest['guest_mode'] = 'dual';
        $guest['guest_footer'] = 'minimal';
        Settings::saveLayout($guest);

        return [
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-appearance',
            'schema' => Settings::SCHEMA,
            'exported_at' => '2026-12-30T00:00:00Z',
            'style' => [
                'preset' => 'clearwater',
                'inputs' => Style::presetInputs('clearwater'),
                'overrides' => [
                    'light' => ['primary' => '#2062C4'],
                    'dark' => [],
                ],
            ],
            'layout' => Settings::exportAppearance()['layout'],
            'decoration' => 'contour',
        ];
    }

    public function test_an_export_round_trips_through_the_shape_whitelist(): void
    {
        $this->assertTrue(Settings::isValidAppearanceExport($this->appearance()));
    }

    /** A true round trip: the exported file passes the whitelist and the import restores the saved values. */
    public function test_a_real_export_imports_without_rejection(): void
    {
        // Change everything away from the defaults so the import must restore it.
        $guest = Settings::LAYOUT_DEFAULTS;
        $guest['navigation'] = 'topbar';
        $guest['footer'] = 'minimal';
        $guest['condensed'] = true;
        $guest['guest_navigation'] = 'sidebar';
        $guest['guest_footer'] = 'minimal';
        Settings::saveLayout($guest);

        $export = Settings::exportAppearance();
        $this->assertTrue(Settings::isValidAppearanceExport($export), 'the app accepts its own export');
        $this->assertTrue(Settings::importAppearance($export));

        $layout = Settings::layout();
        $this->assertSame('topbar', $layout['navigation']);
        $this->assertSame('minimal', $layout['footer']);
        $this->assertTrue($layout['condensed']);
        $this->assertSame('sidebar', $layout['guest_navigation']);
        $this->assertSame('minimal', $layout['guest_footer']);
    }

    /** A partial layout section merges over the current row: guest overrides survive. */
    public function test_a_partial_import_merges_over_the_current_layout(): void
    {
        $guest = Settings::LAYOUT_DEFAULTS;
        $guest['navigation'] = 'sidebar';
        $guest['guest_navigation'] = 'topbar';
        $guest['guest_footer'] = 'minimal';
        Settings::saveLayout($guest);

        // Import a payload whose layout section only names the main
        // navigation; the guest_* keys it omits must keep their values.
        $payload = [
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-appearance',
            'schema' => Settings::SCHEMA,
            'style' => [],
            'layout' => ['navigation' => 'topbar'],
        ];
        $this->assertTrue(Settings::isValidAppearanceExport($payload));
        $this->assertTrue(Settings::importAppearance($payload));

        $layout = Settings::layout();
        $this->assertSame('topbar', $layout['navigation'], 'the named key applies');
        $this->assertSame('topbar', $layout['guest_navigation'], 'the omitted guest override survives');
        $this->assertSame('minimal', $layout['guest_footer'], 'the omitted guest override survives');
    }

    public function test_unknown_top_level_and_style_keys_are_rejected(): void
    {
        $payload = $this->appearance();
        $payload['branding'] = ['name' => 'Evil'];
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['style']['tokens'] = ['primary' => '#fff'];
        $this->assertFalse(Settings::isValidAppearanceExport($payload));
    }

    public function test_kind_addon_and_schema_must_match(): void
    {
        $payload = $this->appearance();
        $payload['kind'] = 'cloudzy-style';
        $this->assertFalse(Settings::isValidAppearanceExport($payload), 'the named-library kind cannot hit this import');

        $payload = $this->appearance();
        $payload['addon'] = 'other_addon';
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['schema'] = Settings::SCHEMA + 1;
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        unset($payload['style']);
        $this->assertFalse(Settings::isValidAppearanceExport($payload));
    }

    public function test_input_and_override_keys_are_whitelisted(): void
    {
        $payload = $this->appearance();
        $payload['style']['inputs']['mystery_knob'] = 1;
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['style']['inputs']['shadow_hue'] = '#123456';
        $this->assertTrue(Settings::isValidAppearanceExport($payload), 'the shadow hue input is a known key');

        $payload = $this->appearance();
        $payload['style']['overrides']['light']['made_up_token'] = '#fff';
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['style']['overrides']['dark']['primary'] = '#223344';
        $this->assertTrue(Settings::isValidAppearanceExport($payload));
    }

    public function test_layout_keys_are_limited_to_the_resolvable_whitelist(): void
    {
        $payload = $this->appearance();
        $payload['layout']['content_width'] = 'boxed';
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        unset($payload['layout']['guest_navigation']);
        $this->assertTrue(Settings::isValidAppearanceExport($payload), 'legacy rows without guest keys stay importable');
    }

    /** The export carries the stored row's schema marker; wrong schema values stay rejected. */
    public function test_layout_schema_is_accepted_only_at_the_current_schema(): void
    {
        $payload = $this->appearance();
        $payload['layout']['schema'] = Settings::SCHEMA;
        $this->assertTrue(Settings::isValidAppearanceExport($payload), 'the stored row schema round-trips');

        $payload = $this->appearance();
        $payload['layout']['schema'] = Settings::SCHEMA + 1;
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['layout']['schema'] = '2';
        $this->assertFalse(Settings::isValidAppearanceExport($payload), 'schema must be an int');
    }

    /** Wrongly-typed values are rejected at import validation, not silently coerced. */
    public function test_layout_boolean_values_must_be_real_booleans(): void
    {
        foreach (['condensed', 'boxed', 'rail', 'sticky'] as $key) {
            $payload = $this->appearance();
            $payload['layout'][$key] = 'true';
            $this->assertFalse(Settings::isValidAppearanceExport($payload), $key.'="true" string');

            $payload = $this->appearance();
            $payload['layout'][$key] = 'false';
            $this->assertFalse(Settings::isValidAppearanceExport($payload), $key.'="false" string');

            $payload = $this->appearance();
            $payload['layout'][$key] = 1;
            $this->assertFalse(Settings::isValidAppearanceExport($payload), $key.'=1 integer');

            $payload = $this->appearance();
            $payload['layout'][$key] = true;
            $this->assertTrue(Settings::isValidAppearanceExport($payload), $key.'=true boolean');
        }
    }

    /** Choice keys must be exact enum members; near-misses cannot ride through. */
    public function test_layout_enum_values_must_be_strict_members(): void
    {
        $cases = [
            'navigation' => ['topbar', 'mega'],
            'side' => ['right', 'center'],
            'mode' => ['dual', 'gallery'],
            'density' => ['compact', 'cozy'],
            'footer' => ['minimal', 'none'],
            'guest_navigation' => ['sidebar', 'mega'],
            'guest_mode' => ['rail', 'gallery'],
            'guest_footer' => ['standard', 'none'],
        ];
        foreach ($cases as $key => [$valid, $invalid]) {
            $payload = $this->appearance();
            $payload['layout'][$key] = $invalid;
            $this->assertFalse(Settings::isValidAppearanceExport($payload), $key.'='.$invalid);

            $payload = $this->appearance();
            $payload['layout'][$key] = $valid;
            $this->assertTrue(Settings::isValidAppearanceExport($payload), $key.'='.$valid);
        }

        // Guest keys also accept null (= inherit the main layout).
        $payload = $this->appearance();
        $payload['layout']['guest_navigation'] = null;
        $payload['layout']['guest_mode'] = null;
        $payload['layout']['guest_footer'] = null;
        $this->assertTrue(Settings::isValidAppearanceExport($payload), 'null guest overrides inherit');
    }

    public function test_decoration_must_be_a_stored_value(): void
    {
        $payload = $this->appearance();
        $payload['decoration'] = 'evil<script>';
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $payload['decoration'] = 'swirl';
        $this->assertTrue(Settings::isValidAppearanceExport($payload), 'the legacy alias still imports');
        $this->assertContains('swirl', Decoration::VALUES);
    }

    public function test_oversized_or_too_deep_payloads_are_rejected(): void
    {
        $payload = $this->appearance();
        $payload['style']['overrides']['light']['primary'] = str_repeat('x', Settings::APPEARANCE_EXPORT_LIMIT);
        $this->assertFalse(Settings::isValidAppearanceExport($payload));

        $payload = $this->appearance();
        $nested = 'leaf';
        for ($i = 0; $i < Settings::MAX_IMPORT_DEPTH + 1; $i++) {
            $nested = ['nested' => $nested];
        }
        $payload['layout'] = $nested;
        $this->assertFalse(Settings::isValidAppearanceExport($payload));
    }
}
