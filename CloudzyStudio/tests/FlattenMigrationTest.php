<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Models\AddonSetting;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Modules\Addons\CloudzyStudio\Support\Settings;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FlattenMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__.'/../database/migrations/';

    protected function setUp(): void
    {
        parent::setUp();
        // Never bootstrap the host app or inherit its database or encryption key.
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
        (require self::MIGRATIONS.'2026_12_12_000000_create_cloudzy_studio_tables.php')->up();
    }

    private function flatten(): void
    {
        (require self::MIGRATIONS.'2026_12_15_000000_cloudzy_studio_schema2_flatten.php')->up();
        foreach (['cloudzy_looks', 'cloudzy_page_settings', 'cloudzy_page_revisions'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
    }

    public function test_merges_encrypted_looks_and_preserves_other_settings(): void
    {
        $old = ['name' => 'Parked', 'payload' => ['appearance' => ['preset' => 'mint']]];
        $new = [
            'name' => 'Été',
            'saved_at' => '2026-12-10 12:00:00',
            'payload' => ['appearance' => ['preset' => 'solar', 'overrides' => ['primary' => '#123456']]],
        ];
        AddonSetting::setSetting(Settings::ADDON, 'branding', '{"name":"Original"}');
        AddonSetting::setSetting('other', 'legacy_looks', 'unrelated');
        $untouched = DB::table('addon_settings')->orderBy('id')->pluck('value', 'id')->all();
        AddonSetting::setSetting(Settings::ADDON, 'legacy_looks', json_encode(['schema' => 2, 'legacy' => [$old]]));
        DB::table('cloudzy_looks')->insert([
            'name' => $new['name'], 'created_at' => $new['saved_at'], 'payload' => json_encode($new['payload']),
        ]);

        $this->flatten();
        $this->flatten(); // Already migrated: no duplicates.
        $this->assertSame($untouched, DB::table('addon_settings')->whereIn('id', array_keys($untouched))
            ->orderBy('id')->pluck('value', 'id')->all());
        $raw = DB::table('addon_settings')->where('addon', Settings::ADDON)->where('setting', 'legacy_looks')->value('value');
        $json = Crypt::decryptString($raw);
        $this->assertSame($json, AddonSetting::getSetting(Settings::ADDON, 'legacy_looks'));
        $this->assertSame(['schema' => 2, 'legacy' => [$old, $new]], json_decode($json, true));
        $styles = Settings::styles();
        $this->assertArrayHasKey('Parked', $styles);
        $this->assertSame($new['saved_at'], $styles['Été']['saved_at']);
        $this->assertSame('#123456', $styles['Été']['inputs']['primary']);
    }

    public function test_first_look_is_inserted_encrypted_and_visible_after_a_cached_read(): void
    {
        $this->assertSame([], Settings::styles());
        DB::table('cloudzy_looks')->insert(['name' => 'First', 'payload' => '{"appearance":{"preset":"mint"}}']);
        $this->flatten();
        $json = Crypt::decryptString(DB::table('addon_settings')->where('setting', 'legacy_looks')->value('value'));
        $this->assertSame('First', json_decode($json, true)['legacy'][0]['name']);
        $this->assertArrayHasKey('First', Settings::styles());
    }

    public function test_malformed_look_stops_migration_before_writes_or_drops(): void
    {
        DB::table('cloudzy_looks')->insert([
            ['name' => 'First', 'payload' => '{"appearance":{"preset":"mint"}}'],
            ['name' => 'Second', 'payload' => '{"appearance":'],
        ]);

        try {
            $this->flatten();
            $this->fail('Malformed legacy JSON must stop the migration.');
        } catch (\JsonException $exception) {
            $this->assertSame(JSON_ERROR_SYNTAX, $exception->getCode());
        }

        $this->assertSame(2, DB::table('cloudzy_looks')->count());
        $this->assertTrue(Schema::hasTable('cloudzy_page_settings'));
        $this->assertTrue(Schema::hasTable('cloudzy_page_revisions'));
        $this->assertSame(0, DB::table('addon_settings')->count());
    }

    public function test_retry_does_not_duplicate_already_parked_looks(): void
    {
        $parked = ['name' => 'Parked', 'saved_at' => null, 'payload' => ['appearance' => ['preset' => 'mint']]];
        AddonSetting::setSetting(Settings::ADDON, 'legacy_looks', json_encode(['schema' => 2, 'legacy' => [$parked]]));
        DB::table('cloudzy_looks')->insert([
            'name' => 'Parked',
            'payload' => json_encode(['appearance' => ['preset' => 'mint']]),
        ]);

        $this->flatten();

        $legacy = json_decode(AddonSetting::getSetting(Settings::ADDON, 'legacy_looks'), true)['legacy'];
        $this->assertSame([$parked], $legacy);
    }

    public function test_distinct_names_for_identical_looks_survive_merge_and_conversion(): void
    {
        $payload = json_encode(['appearance' => ['preset' => 'mint']]);
        DB::table('cloudzy_looks')->insert([
            ['name' => 'First Look', 'payload' => $payload],
            ['name' => 'Second Look', 'payload' => $payload],
        ]);

        $this->flatten();
        $this->flatten();

        $legacy = json_decode(AddonSetting::getSetting(Settings::ADDON, 'legacy_looks'), true)['legacy'];
        $this->assertSame(['First Look', 'Second Look'], array_column($legacy, 'name'));

        $styles = Settings::styles();
        $this->assertSame(['First Look', 'Second Look'], array_keys($styles));
        $this->assertSame($styles['First Look']['inputs'], $styles['Second Look']['inputs']);
    }

    public function test_empty_legacy_tables_are_removed_without_writing_settings(): void
    {
        $this->flatten();
        $this->assertSame(0, DB::table('addon_settings')->count());
    }
}
