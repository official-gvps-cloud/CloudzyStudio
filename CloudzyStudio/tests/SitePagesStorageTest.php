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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\SitePages;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Storage-backed save/reset/restore for the managed pages. The suite had no
 * DB-backed SitePages coverage: transactions and rollback, size-aware
 * history pruning, duplicate collapse, per-key lock serialization and the
 * restore round trip all run against an in-memory SQLite here, never against
 * the development database.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SitePagesStorageTest extends TestCase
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
        // double stands in (the addon writes/reads must be observable here).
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
    }

    /** @param array<int, array<string, mixed>> $sections */
    private function document(array $sections): array
    {
        return ['schema' => Page::SCHEMA, 'sections' => $sections];
    }

    private function section(string $text, string $id = 'sec-1'): array
    {
        return [
            'id' => $id,
            'layout' => 'full',
            'columns' => [['width' => 12, 'widgets' => [
                ['id' => 'w-'.md5($text), 'type' => 'heading', 'props' => ['text' => $text, 'level' => '2']],
            ]]],
        ];
    }

    /**
     * A valid (sanitizeable) document whose stored JSON is roughly $bytes
     * large: the html widget cap is 8000 characters, a column keeps 20
     * widgets, so the size is built from sections of smaller full columns —
     * one section per ~25 KB, keeping the granularity fine enough for the
     * pruning arithmetic.
     */
    private function bigDocument(int $bytes): array
    {
        $widgetChars = 1100;
        $widgetsPerSection = 20;
        $perSection = ($widgetChars + 40) * $widgetsPerSection;
        $sections = max(1, (int) ceil($bytes / $perSection));
        $out = [];
        for ($s = 0; $s < $sections; $s++) {
            $widgets = [];
            for ($w = 0; $w < $widgetsPerSection; $w++) {
                $widgets[] = [
                    'id' => 'w-'.$s.'-'.$w,
                    'type' => 'html',
                    'props' => ['html' => '<p>'.str_repeat('x', $widgetChars).'</p>'],
                ];
            }
            $out[] = ['id' => 'sec-'.$s, 'layout' => 'full', 'columns' => [['width' => 12, 'widgets' => $widgets]]];
        }

        return ['schema' => Page::SCHEMA, 'sections' => $out];
    }

    public function test_save_stores_payload_history_and_round_trips(): void
    {
        $saved = SitePages::save('about', [
            'title' => 'About us',
            'description' => 'Studio page',
            'document' => self::document([self::section('Hello studio')]),
        ]);

        $this->assertSame('About us', $saved['title']);
        $stored = SitePages::storedPayload('about');
        $this->assertNotNull($stored);
        $this->assertSame('About us', $stored['title']);
        $this->assertTrue(SitePages::isActive($stored));

        $revisions = SitePages::revisions('about');
        $this->assertCount(1, $revisions);
        $this->assertSame('Before save', $revisions[0]['label']);
        $this->assertTrue($revisions[0]['empty'], 'the first save snapshots the absent previous state');
    }

    public function test_failed_page_write_rolls_the_history_snapshot_back(): void
    {
        $existing = SitePages::save('ssl', [
            'document' => self::document([self::section('Existing')]),
        ]);
        $this->assertNotNull($existing);
        $before = SitePages::revisions('ssl');
        $this->assertCount(1, $before);

        // A page row above MAX_ROW_BYTES fails writeJson INSIDE the save
        // transaction: the outgoing-state snapshot taken in the same
        // transaction rolls back with it, so no dangling history row and no
        // half-saved state survive.
        try {
            SitePages::save('ssl', [
                'title' => 'too big',
                'document' => self::bigDocument((int) (SitePages::MAX_ROW_BYTES * 1.2)),
            ]);
            $this->fail('A page above the row cap must fail the save.');
        } catch (\LengthException $exception) {
            $this->assertStringContainsString('storage limit', $exception->getMessage());
        }

        $this->assertSame(1, count(SitePages::revisions('ssl')), 'history unchanged after the failed save');
        $stored = SitePages::storedPayload('ssl');
        $this->assertNotNull($stored);
        $this->assertSame('Existing', $stored['document']['sections'][0]['columns'][0]['widgets'][0]['props']['text']);
        $this->assertSame(2, AddonSetting::where('addon', SitePages::ADDON)->count(), 'exactly the page row and its history row remain');
    }

    public function test_reset_records_the_dropped_state_and_restores_it(): void
    {
        SitePages::save('mail-setup', ['document' => self::document([self::section('Guide')])]);
        SitePages::reset('mail-setup');

        $this->assertNull(SitePages::storedPayload('mail-setup'));
        $revisions = SitePages::revisions('mail-setup');
        $this->assertCount(2, $revisions);
        $this->assertSame('Before reset', $revisions[0]['label']);
        $this->assertFalse($revisions[0]['empty'], 'the dropped document is restorable');

        $restored = SitePages::restoreRevision('mail-setup', $revisions[0]['id']);
        $this->assertNotNull($restored);
        $this->assertTrue(SitePages::isActive($restored ?? null));
        $this->assertNotNull(SitePages::storedPayload('mail-setup'));
    }

    public function test_restore_of_the_empty_state_re_applies_the_reset(): void
    {
        SitePages::reset('about');
        $revisions = SitePages::revisions('about');
        $this->assertSame('Before reset', $revisions[0]['label']);

        $restored = SitePages::restoreRevision('about', $revisions[0]['id']);
        $this->assertNull($restored);
        $this->assertNull(SitePages::storedPayload('about'));
    }

    public function test_identical_states_collapse_instead_of_stacking(): void
    {
        $payload = ['document' => self::document([self::section('Same')])];
        SitePages::save('about', $payload);
        SitePages::save('about', $payload);
        SitePages::save('about', $payload);

        // First save snapshots the absent state; the two later saves of the
        // identical document collapse onto the previous rows.
        $revisions = SitePages::revisions('about');
        $this->assertCount(2, $revisions);
        $labels = array_column($revisions, 'label');
        $this->assertSame(['Before save', 'Before save'], $labels);
    }

    public function test_history_prunes_oldest_snapshots_when_the_row_overflows(): void
    {
        // Each payload snapshot ~40% of the cap. The tiny "absent state"
        // snapshot fits alongside, but the fourth save overflows the cell
        // and the OLDEST snapshots are pruned, not the save rejected.
        $big = self::bigDocument((int) (SitePages::MAX_ROW_BYTES * 0.33));
        for ($i = 0; $i < 4; $i++) {
            SitePages::save('about', [
                'title' => 'v'.$i,
                'document' => $big,
            ]);
        }
        $revisions = SitePages::revisions('about');
        $this->assertCount(2, $revisions, 'the newest snapshots stay, the oldest were pruned');
        $entries = SitePages::historyEntries('about');
        $this->assertSame('v1', $entries[1]['payload']['title'] ?? null, 'oldest snapshots (v0, null) were pruned first');
        $this->assertSame('v2', $entries[0]['payload']['title'] ?? null, 'the newest snapshot leads');
    }

    public function test_a_single_oversized_snapshot_throws_instead_of_silently_truncating(): void
    {
        // One snapshot alone above the cap cannot be stored at any size: the
        // save fails with an actionable LengthException instead of silently
        // dropping snapshots forever.
        try {
            SitePages::save('about', [
                'title' => 'big',
                'document' => self::bigDocument((int) (SitePages::MAX_ROW_BYTES * 1.2)),
            ]);
            $this->fail('A snapshot above the row cap must surface as LengthException.');
        } catch (\LengthException $exception) {
            $this->assertStringContainsString('storage limit', $exception->getMessage());
        }
    }

    public function test_concurrent_saves_serialize_through_the_per_key_lock(): void
    {
        // The save takes the page's lock and releases it afterwards: the
        // same lock is free again for the next writer (re-acquirable), and a
        // second save blocks only for the first one's duration.
        SitePages::save('about', ['document' => self::document([self::section('First')])]);
        $lock = Cache::lock('cloudzy_studio:site_page_lock.'.md5('about'), 10);
        $this->assertTrue($lock->get(), 'the save released the page lock (no lock leaked)');
        $lock->release();

        // A competing writer holding the lock makes the save time out with
        // an actionable error instead of corrupting the read-modify-write.
        SitePages::save('ssl', ['document' => self::document([self::section('Ssl')])]);
        $holder = Cache::lock('cloudzy_studio:site_page_lock.'.md5('about'), 10);
        $this->assertTrue($holder->get());
        try {
            SitePages::save('about', ['document' => self::document([self::section('Second')])]);
            $this->fail('A save against a held lock must fail loudly, not silently race.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('retry in a moment', $exception->getMessage());
        } finally {
            $holder->release();
        }
        // Nothing from the failed save landed.
        $stored = SitePages::storedPayload('about');
        $this->assertSame('First', $stored['document']['sections'][0]['columns'][0]['widgets'][0]['props']['text']);
    }

    public function test_restore_history_items_replaces_a_pages_history(): void
    {
        SitePages::save('about', ['document' => self::document([self::section('v1')])]);
        $items = [[
            'id' => 'abcdef123456',
            'at' => '2026-01-01T00:00:00+00:00',
            'label' => 'Imported snapshot',
            'payload' => ['title' => 'Imported', 'document' => self::document([self::section('Imported body')])],
        ]];
        SitePages::restoreHistoryItems('about', $items);

        $entries = SitePages::historyEntries('about');
        $this->assertCount(1, $entries);
        $this->assertSame('abcdef123456', $entries[0]['id']);
        $this->assertSame('Imported snapshot', $entries[0]['label']);
        $this->assertSame('Imported', $entries[0]['payload']['title'] ?? null);
        $this->assertSame('Imported snapshot', SitePages::revisions('about')[0]['label']);
    }

    public function test_history_documents_expose_history_payloads_for_media_scans(): void
    {
        SitePages::save('about', ['document' => self::document([self::section('First')])]);
        $second = SitePages::save('about', ['document' => self::document([self::section('Second')])]);
        $this->assertNotNull($second);

        $documents = SitePages::historyDocuments('about');
        // Two snapshots exist: the Second save's "Before save" (the First
        // payload) and the First save's "Before save" (the absent state,
        // which carries no document). Only real payloads reach the scan.
        $this->assertCount(1, $documents);
        $this->assertSame('First', $documents[0]['document']['sections'][0]['columns'][0]['widgets'][0]['props']['text']);
    }
}
