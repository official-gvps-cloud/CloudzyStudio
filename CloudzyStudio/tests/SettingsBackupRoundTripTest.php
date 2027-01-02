<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Models\AddonSetting;
use App\Models\Setting;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Modules\Addons\CloudzyStudio\Support\EmailHistory;
use Modules\Addons\CloudzyStudio\Support\Media;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\SitePages;
use Modules\Addons\CloudzyStudio\Support\Style;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The full backup round trip: export (now including published site pages,
 * their per-page history, the homepage revision list and email history) →
 * Reset everything → import restores the pages, the history and the media
 * references. Old schema-2 exports without the new keys stay valid.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SettingsBackupRoundTripTest extends TestCase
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
        // The addon-active guard reads the core settings table through
        // AddonManager; the bare container has none, so an always-active
        // double stands in (page() and publishedAll() must serve rows here).
        $app->instance(\App\Services\AddonManager::class, new class {
            public function isActive(string $addon): bool
            {
                return true;
            }
        });
        Facade::setFacadeApplication($app);

        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('addon');
            $table->string('setting');
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['addon', 'setting']);
        });
        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('setting')->unique();
            $table->text('value')->nullable();
            $table->string('group')->default('general');
            $table->timestamps();
        });
    }

    private function document(string $text, string $image = ''): array
    {
        $widget = $image === ''
            ? ['id' => 'w-'.md5($text), 'type' => 'heading', 'props' => ['text' => $text]]
            : ['id' => 'w-'.md5($text), 'type' => 'image', 'props' => ['src' => $image, 'alt' => $text]];

        return ['schema' => Page::SCHEMA, 'sections' => [[
            'id' => 'sec-1',
            'layout' => 'full',
            'columns' => [['width' => 12, 'widgets' => [$widget]]],
        ]]];
    }

    public function test_old_schema_two_exports_without_the_new_keys_stay_valid(): void
    {
        $payload = [
            'schema' => Settings::SCHEMA,
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-studio',
            'style' => ['schema' => Settings::SCHEMA, 'preset' => 'clearwater', 'inputs' => Style::presetInputs('clearwater'), 'overrides' => ['light' => [], 'dark' => []]],
            'layout' => [],
            'branding' => [],
        ];
        $this->assertTrue(Settings::isValidFullExport($payload), 'exports written before site-page coverage remain importable');

        $payload['site_pages'] = 'not-an-array';
        $this->assertFalse(Settings::isValidFullExport($payload));
        unset($payload['site_pages']);

        $payload['site_pages'] = ['about' => ['title' => 't', 'document' => ['schema' => 1, 'sections' => []]]];
        $this->assertTrue(Settings::isValidFullExport($payload));

        $payload['site_pages'] = ['about' => ['title' => 't', 'document' => ['sections' => 'nope']]];
        $this->assertFalse(Settings::isValidFullExport($payload));

        $payload['site_page_history'] = 'nope';
        $this->assertFalse(Settings::isValidFullExport($payload));
        unset($payload['site_page_history'], $payload['site_pages']);

        $payload['page_revisions'] = ['schema' => Settings::SCHEMA, 'items' => 'nope'];
        $this->assertFalse(Settings::isValidFullExport($payload));

        $payload['page_revisions'] = ['schema' => Settings::SCHEMA, 'items' => [['id' => 'abcdef123456', 'at' => '', 'label' => '', 'document' => ['schema' => 1, 'sections' => []]]]];
        $this->assertTrue(Settings::isValidFullExport($payload));

        $payload['email_history'] = ['nope'];
        $this->assertFalse(Settings::isValidFullExport($payload));

        $payload['email_history'] = [3 => [['id' => 'abcdef123456', 'saved_at' => '', 'subject' => 's', 'message' => 'm']]];
        $this->assertTrue(Settings::isValidFullExport($payload));

        $payload['media'] = ['../escape.png'];
        $this->assertFalse(Settings::isValidFullExport($payload));

        $payload['media'] = ['branding/cloudzy/hero.webp'];
        $this->assertTrue(Settings::isValidFullExport($payload));
    }

    public function test_export_reset_import_round_trip_restores_pages_history_and_email_history(): void
    {
        SitePages::save('about', ['title' => 'About us', 'document' => self::document('Studio about', 'branding/cloudzy/about-hero.webp')]);
        SitePages::save('about', ['title' => 'About v2', 'document' => self::document('Second version')]);
        SitePages::save('legal/terms', ['title' => 'Our terms', 'document' => self::document('Terms body')]);
        EmailHistory::push(7, 'Old subject', 'Old message');
        EmailHistory::push(7, 'New subject', 'New message');

        $export = Settings::exportAll();
        $this->assertArrayHasKey('site_pages', $export);
        $this->assertArrayHasKey('about', $export['site_pages']);
        $this->assertArrayHasKey('legal/terms', $export['site_pages']);
        $this->assertArrayHasKey('site_page_history', $export);
        $this->assertCount(2, $export['site_page_history']['about'], 'both snapshots exported');
        $this->assertArrayHasKey('email_history', $export);
        $this->assertCount(2, $export['email_history'][7]);
        $this->assertArrayHasKey('page_revisions', $export);
        $this->assertContains('branding/cloudzy/about-hero.webp', $export['media'], 'referenced uploads are listed in the export');

        $this->assertTrue(Settings::isValidFullExport($export));

        // Reset everything: pages, history, email history all gone.
        Settings::resetAll();
        $this->assertNull(SitePages::storedPayload('about'));
        $this->assertSame([], SitePages::revisions('about'));
        $this->assertSame([], EmailHistory::snapshots(7));

        // Import restores the pages, their history and the email history.
        $this->assertTrue(Settings::importAll($export));
        $restored = SitePages::storedPayload('about');
        $this->assertNotNull($restored);
        $this->assertSame('About v2', $restored['title']);
        $this->assertSame('Our terms', SitePages::storedPayload('legal/terms')['title'] ?? null);
        $this->assertCount(2, SitePages::revisions('about'), 'per-page history restored');
        $this->assertCount(2, EmailHistory::snapshots(7), 'email history restored');
        $this->assertSame('Old subject', EmailHistory::snapshots(7)[1]['subject']);
    }

    public function test_media_protection_sees_a_published_site_page_reference(): void
    {
        $path = 'branding/cloudzy/page-hero.webp';
        SitePages::save('ssl', ['document' => self::document('Ssl page', $path)]);
        $this->assertTrue(Media::isReferenced($path), 'a published site page keeps its image protected');

        // History-only references protect the file too: the image may come
        // back when the snapshot is restored.
        SitePages::reset('ssl');
        $this->assertTrue(Media::isReferenced($path), 'a page-history snapshot still references the image');
    }

    public function test_email_history_row_measure_uses_the_writer_json_depth(): void
    {
        $nested = 'leaf';
        for ($depth = 0; $depth < 64; $depth++) {
            $nested = ['nested' => $nested];
        }

        $this->assertSame(PHP_INT_MAX, EmailHistory::rowBytes([[
            'id' => 'abcdef123456',
            'saved_at' => '2026-12-30T10:20:30+00:00',
            'subject' => 'Deep row',
            'message' => $nested,
        ]]), 'rows outside the writer depth must be treated as unencodable, not measured with json_encode’s default depth');
    }

    public function test_large_email_history_backup_is_chunked_and_restores_exact_snapshots(): void
    {
        $templateId = 81;
        $snapshots = [];
        for ($index = 0; $index < 8; $index++) {
            $snapshots[] = [
                'id' => sprintf('%012x', $index + 1),
                'saved_at' => sprintf('2026-12-%02dT12:34:56+00:00', $index + 1),
                'subject' => 'Before change '.$index,
                'message' => str_repeat(chr(65 + $index), 15000),
            ];
        }

        EmailHistory::restoreSnapshots($templateId, $snapshots);
        $manifest = json_decode((string) AddonSetting::getSetting(
            Settings::ADDON,
            EmailHistory::KEY_PREFIX.$templateId
        ), true, 64, JSON_THROW_ON_ERROR);
        $this->assertSame('cloudzy-chunked-json-v1', $manifest['_cloudzy_storage'] ?? null);
        $this->assertGreaterThan(1, $manifest['chunks'] ?? 0, 'the archive must exercise chunked storage');

        $export = Settings::exportAll();
        $this->assertSame($snapshots, $export['email_history'][$templateId] ?? null);
        Settings::resetAll();
        $this->assertSame([], EmailHistory::snapshots($templateId));

        $this->assertTrue(Settings::importAll($export));
        $this->assertSame($snapshots, EmailHistory::snapshots($templateId), 'ids, ordering, wording and saved_at values survive the round trip');
        $restoredManifest = json_decode((string) AddonSetting::getSetting(
            Settings::ADDON,
            EmailHistory::KEY_PREFIX.$templateId
        ), true, 64, JSON_THROW_ON_ERROR);
        $this->assertSame($manifest, $restoredManifest, 'the imported history remains chunked with the same manifest');
    }

    public function test_invalid_email_history_aborts_and_rolls_back_the_whole_import(): void
    {
        $templateId = 82;
        $snapshots = [[
            'id' => 'abcdef123456',
            'saved_at' => '2026-12-30T10:20:30+00:00',
            'subject' => 'Existing wording',
            'message' => 'Existing message',
        ]];
        EmailHistory::restoreSnapshots($templateId, $snapshots);
        $beforeStyle = Settings::style();
        $export = Settings::exportAll();
        $replacementPreset = null;
        foreach (array_keys(Style::presets()) as $preset) {
            if ($preset !== $beforeStyle['preset']) {
                $replacementPreset = $preset;
                break;
            }
        }
        $this->assertNotNull($replacementPreset);
        $export['style']['preset'] = $replacementPreset;
        $export['email_history'][$templateId][0]['id'] = 'not-a-valid-snapshot-id';
        $this->assertTrue(Settings::isValidFullExport($export), 'the deep email-history validation must fail inside the atomic import');

        try {
            Settings::importAll($export);
            $this->fail('Malformed archived email history must abort the full import.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('template #'.$templateId, $exception->getMessage());
            $this->assertStringContainsString('No configuration changes were committed.', $exception->getMessage());
        }

        $this->assertSame($beforeStyle['preset'], Settings::style()['preset'], 'earlier writes in the failed import roll back');
        $this->assertSame($snapshots, EmailHistory::snapshots($templateId), 'existing history remains unchanged');
    }

    public function test_over_budget_email_history_is_not_pruned_and_rolls_back_import(): void
    {
        $templateId = 84;
        $original = [[
            'id' => 'abcdef123456',
            'saved_at' => '2026-12-30T10:20:30+00:00',
            'subject' => 'Existing wording',
            'message' => 'Existing message',
        ]];
        EmailHistory::restoreSnapshots($templateId, $original);
        $beforeStyle = Settings::style();
        $export = Settings::exportAll();
        $replacementPreset = null;
        foreach (array_keys(Style::presets()) as $preset) {
            if ($preset !== $beforeStyle['preset']) {
                $replacementPreset = $preset;
                break;
            }
        }
        $this->assertNotNull($replacementPreset);
        $export['style']['preset'] = $replacementPreset;
        $oversized = [];
        for ($index = 0; $index < 8; $index++) {
            $oversized[] = [
                'id' => sprintf('%012x', $index + 100),
                'saved_at' => '2026-12-30T10:20:30+00:00',
                'subject' => 'Large snapshot '.$index,
                'message' => str_repeat('é', 20000),
            ];
        }
        $export['email_history'][$templateId] = $oversized;
        $this->assertGreaterThan(EmailHistory::MAX_ROW_BYTES, EmailHistory::rowBytes($oversized));
        $this->assertTrue(Settings::isValidFullExport($export), 'the storage-budget error must be raised inside the atomic import');

        try {
            Settings::importAll($export);
            $this->fail('An oversized but otherwise valid email history must fail instead of pruning snapshots.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('template #'.$templateId, $exception->getMessage());
            $this->assertStringContainsString('300000-byte storage limit', $exception->getMessage());
        }

        $this->assertSame($beforeStyle['preset'], Settings::style()['preset'], 'settings written before the history failure roll back');
        $this->assertSame($original, EmailHistory::snapshots($templateId), 'the existing history remains exact and is not replaced by a truncated list');
    }

    public function test_unavailable_turkish_legal_override_stays_in_backup_and_media_scans(): void
    {
        Setting::set('active_theme_slug', 'panelica');
        Setting::set('Country', 'TR');
        Setting::set('TurkishLegalForms', '0');
        SitePages::clearCache();
        $this->assertContains('legal/kvkk', SitePages::keys());

        $historyPath = 'branding/cloudzy/legal-history.webp';
        $currentPath = 'branding/cloudzy/legal-current.webp';
        SitePages::save('legal/kvkk', [
            'title' => 'KVKK notice',
            'document' => self::document('Older legal copy', $historyPath),
        ]);
        SitePages::save('legal/kvkk', [
            'title' => 'KVKK notice updated',
            'document' => self::document('Current legal copy', $currentPath),
        ]);

        Setting::set('Country', 'US');
        SitePages::clearCache();
        $this->assertNotContains('legal/kvkk', SitePages::keys(), 'the core public filter hides the Turkish-only slug');

        $export = Settings::exportAll();
        $this->assertSame('KVKK notice updated', $export['site_pages']['legal/kvkk']['title'] ?? null);
        $this->assertArrayHasKey('legal/kvkk', $export['site_page_history']);
        $this->assertContains($currentPath, $export['media']);
        $this->assertContains($historyPath, $export['media']);
        $this->assertTrue(Media::isReferenced($currentPath));
        $this->assertTrue(Media::isReferenced($historyPath));

        Settings::resetAll();
        $this->assertTrue(Settings::importAll($export), 'hidden legal storage keys remain valid import targets');
        $this->assertNotContains('legal/kvkk', SitePages::keys());
        $this->assertSame('KVKK notice updated', SitePages::storedPayload('legal/kvkk')['title'] ?? null);
        $this->assertSame($export['site_page_history']['legal/kvkk'], SitePages::historyEntries('legal/kvkk'));
        $this->assertTrue(Media::isReferenced($currentPath));
        $this->assertTrue(Media::isReferenced($historyPath));
    }

    public function test_site_page_import_locks_are_held_through_commit_and_released_afterward(): void
    {
        SitePages::save('about', ['document' => self::document('Before import')]);
        $lockName = 'cloudzy_studio:site_page_lock.'.md5('about');

        $result = SitePages::withLockedKeys(['ssl', 'about'], function () use ($lockName): bool {
            $this->assertFalse(Cache::lock($lockName, 30)->get(), 'a second lock owner cannot enter during the import');
            DB::transaction(function () use ($lockName): void {
                SitePages::save('about', ['document' => self::document('Imported under lock')]);
                $this->assertFalse(Cache::lock($lockName, 30)->get(), 'the lock remains held through the database commit');
            });
            $this->assertFalse(Cache::lock($lockName, 30)->get(), 'the surrounding import still owns the lock after its nested save commits');

            return true;
        });

        $this->assertTrue($result);
        $released = Cache::lock($lockName, 30);
        $this->assertTrue($released->get(), 'the page lock is released only after the import callback finishes');
        $released->release();
    }

    public function test_import_fails_closed_when_page_lock_storage_is_unavailable(): void
    {
        SitePages::save('about', ['title' => 'Existing page', 'document' => self::document('Before lock failure')]);
        $export = Settings::exportAll();
        $export['site_pages']['about']['title'] = 'Must not be written';

        $app = Container::getInstance();
        $app->instance('cache', new class {
            public function lock(string $name, int $seconds): never
            {
                throw new \RuntimeException('simulated lock store failure');
            }
        });
        Facade::clearResolvedInstance('cache');
        try {
            Settings::importAll($export);
            $this->fail('A configuration import must not write pages without their cache lock.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('Could not safely lock page "about"', $exception->getMessage());
            $this->assertStringContainsString('no configuration changes', $exception->getMessage());
        } finally {
            $app->instance('cache', new Repository(new ArrayStore()));
            Facade::clearResolvedInstance('cache');
        }

        $this->assertSame('Existing page', SitePages::storedPayload('about')['title'] ?? null);
    }

    public function test_public_site_page_read_queries_only_site_page_rows(): void
    {
        EmailHistory::restoreSnapshots(83, [[
            'id' => 'abcdef123456',
            'saved_at' => '2026-12-30T10:20:30+00:00',
            'subject' => 'A large email history row',
            'message' => str_repeat('h', 15000),
        ]]);
        SitePages::save('about', ['document' => self::document('Public page')]);
        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        try {
            SitePages::publishedAll();
            $queries = $connection->getQueryLog();
        } finally {
            $connection->disableQueryLog();
        }

        $addonQueries = array_values(array_filter(
            $queries,
            static fn (array $query): bool => str_contains(strtolower($query['query']), 'addon_settings')
        ));
        $this->assertCount(1, $addonQueries, 'the public registry is fetched in one bounded query');
        $this->assertContains('site_page.', $addonQueries[0]['bindings']);
        $this->assertNotContains('email_history.', $addonQueries[0]['bindings']);
        $this->assertNotContains('site_page_history.', $addonQueries[0]['bindings']);
    }

    public function test_reset_empties_every_category_the_confirm_dialog_names(): void
    {
        SitePages::save('about', ['document' => self::document('Body')]);
        Settings::savePage(self::document('Homepage'));
        EmailHistory::push(3, 's', 'm');
        Settings::resetAll();

        $this->assertSame([], SitePages::publishedAll());
        $this->assertSame(Page::empty(), Settings::page());
        $this->assertSame([], EmailHistory::snapshots(3));
    }
}
