<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Models\AddonSetting;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Modules\Addons\CloudzyStudio\Support\Settings;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** Pins the stored layout schema marker and its own-export validation path. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AppearanceSchemaCompatibilityTest extends TestCase
{
    private ?Container $previousContainer = null;

    private mixed $previousFacadeApplication = null;

    private Application $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();

        $this->app = new Application(dirname(__DIR__, 4));
        $this->app->instance('request', Request::create('/'));
        $this->app->instance('encrypter', new Encrypter(random_bytes(32), 'AES-256-CBC'));
        $this->app->instance('cache', new Repository(new ArrayStore()));
        Container::setInstance($this->app);

        $capsule = new Manager($this->app);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->bootEloquent();
        $this->app->instance('db', $capsule->getDatabaseManager());
        $this->app->instance('db.schema', $capsule->getConnection()->getSchemaBuilder());
        Facade::setFacadeApplication($this->app);

        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('addon');
            $table->string('setting');
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['addon', 'setting']);
        });
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previousContainer);
        Facade::setFacadeApplication($this->previousFacadeApplication);
        parent::tearDown();
    }

    public function test_saved_layout_schema_marker_is_written_and_accepted_by_appearance_export(): void
    {
        // Seed the schema-2 rows first, as the real Style screen does before a
        // layout save, so the one-time legacy migration cannot overwrite it.
        Settings::style();
        Settings::saveLayout(Settings::LAYOUT_DEFAULTS);

        $raw = AddonSetting::getSetting(Settings::ADDON, 'layout');
        $stored = json_decode((string) $raw, true, Settings::MAX_IMPORT_DEPTH, JSON_THROW_ON_ERROR);
        $this->assertSame(Settings::SCHEMA, $stored['schema'] ?? null, 'saveLayout must retain its stored schema marker');

        $export = Settings::exportAppearance();
        $this->assertSame(Settings::SCHEMA, $export['layout']['schema'] ?? null, 'the stored layout marker must survive export');
        $this->assertTrue(Settings::isValidAppearanceExport($export), 'the current schema marker must be accepted by the import validator');
        $this->assertTrue(Settings::importAppearance($export), 'the exported layout must round-trip through the validator and save path');
    }
}
