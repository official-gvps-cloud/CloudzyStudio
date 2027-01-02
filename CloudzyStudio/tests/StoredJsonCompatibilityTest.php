<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Models\AddonSetting;
use App\Services\AddonManager;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Modules\Addons\CloudzyStudio\Support\EmailHistory;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\SitePages;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Compatibility between rows written by the pre-StoredJson storage
 * implementations and the shared StoredJson helper read through the current
 * callers (Settings, SitePages and EmailHistory).
 *
 * All database work runs against an in-memory SQLite addon_settings table:
 * no live database, no provider calls and no network access.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StoredJsonCompatibilityTest extends TestCase
{
    private const ADDON = 'cloudzy_studio';

    private const MANIFEST = 'cloudzy-chunked-json-v1';

    private const CHUNK_SUFFIX = '.chunk.';

    private const CHUNK_BYTES = 30 * 1024;

    private ?Container $previousContainer = null;

    private mixed $previousFacadeApplication = null;

    private Container $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();

        $app = new Container();
        Container::setInstance($app);
        $this->app = $app;
        $app->instance('request', Request::create('https://stored-json.test/'));
        $capsule = new Manager($app);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->bootEloquent();
        $app->instance('db', $capsule->getDatabaseManager());
        $app->instance('db.schema', $capsule->getConnection()->getSchemaBuilder());
        $app->instance('encrypter', new Encrypter(random_bytes(32), 'AES-256-CBC'));
        $app->instance('cache', new Repository(new ArrayStore()));
        $app->instance(AddonManager::class, new class {
            public function isActive(string $addon): bool
            {
                return $addon === 'cloudzy_studio';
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

    protected function tearDown(): void
    {
        Container::setInstance($this->previousContainer);
        Facade::setFacadeApplication($this->previousFacadeApplication);
        parent::tearDown();
    }

    public function test_settings_reads_pre_refactor_single_and_chunked_rows(): void
    {
        $this->seedSingle('style', [
            'schema' => Settings::SCHEMA,
            'preset' => 'summit',
            'inputs' => [],
            'overrides' => ['light' => [], 'dark' => []],
        ]);
        $homepage = $this->largeDocument(4);
        $this->seedChunked('page', $homepage);

        $style = Settings::style();
        $this->assertSame(Settings::SCHEMA, $style['schema']);
        $this->assertSame('summit', $style['preset']);

        $stored = Settings::page();
        $this->assertCount(4, $stored['sections']);
        $firstWidget = $stored['sections'][0]['columns'][0]['widgets'][0];
        $this->assertSame('w-0-0', $firstWidget['id']);
        $this->assertStringContainsString(str_repeat('x', 100), $firstWidget['props']['html']);
    }

    public function test_site_pages_reads_pre_refactor_single_and_chunked_rows_and_history(): void
    {
        $this->seedSingle('site_page.about', [
            'schema' => SitePages::SCHEMA,
            'title' => 'Legacy about',
            'description' => 'Legacy description',
            'document' => $this->smallDocument('Legacy about body'),
            'updated_at' => '2026-01-01T00:00:00+00:00',
        ]);
        $sslDocument = $this->largeDocument(4);
        $this->seedChunked('site_page.ssl', [
            'schema' => SitePages::SCHEMA,
            'title' => 'Legacy ssl',
            'description' => 'Legacy ssl description',
            'document' => $sslDocument,
            'updated_at' => '2026-01-01T00:00:00+00:00',
        ]);
        $this->seedChunked('site_page_history.about', [
            'schema' => SitePages::SCHEMA,
            'items' => [[
                'id' => 'abcdef123456',
                'at' => '2026-01-01T00:00:00+00:00',
                'label' => 'Before save',
                'payload' => [
                    'title' => 'History about',
                    'description' => 'History description',
                    'document' => $this->largeDocument(3),
                ],
            ]],
        ]);

        SitePages::clearCache();

        $about = SitePages::storedPayload('about');
        $this->assertNotNull($about);
        $this->assertSame('Legacy about', $about['title']);
        $this->assertSame('Legacy description', $about['description']);
        $this->assertSame('Legacy about body', $about['document']['sections'][0]['columns'][0]['widgets'][0]['props']['text']);

        $ssl = SitePages::storedPayload('ssl');
        $this->assertNotNull($ssl);
        $this->assertSame('Legacy ssl', $ssl['title']);
        $this->assertCount(4, $ssl['document']['sections']);

        $published = SitePages::publishedAll();
        $this->assertArrayHasKey('about', $published);
        $this->assertArrayHasKey('ssl', $published);
        $this->assertSame('Legacy ssl', $published['ssl']['title']);
        $this->assertCount(4, $published['ssl']['document']['sections']);
        $this->assertSame('Legacy about', SitePages::published('about')['title'] ?? null);
        $this->assertSame('Legacy ssl', SitePages::published('ssl')['title'] ?? null);

        $entries = SitePages::historyEntries('about');
        $this->assertCount(1, $entries);
        $this->assertSame('abcdef123456', $entries[0]['id']);
        $this->assertSame('Before save', $entries[0]['label']);
        $this->assertSame('History about', $entries[0]['payload']['title'] ?? null);
        $this->assertCount(3, $entries[0]['payload']['document']['sections'] ?? []);
        $this->assertSame('abcdef123456', SitePages::revisions('about')[0]['id'] ?? null);
    }

    public function test_email_history_reads_pre_refactor_single_and_chunked_rows(): void
    {
        $this->seedSingle('email_history.7', [
            'schema' => EmailHistory::SCHEMA,
            'items' => [
                [
                    'id' => 'aaaaaaaaaaaa',
                    'saved_at' => '2026-01-01T00:00:00+00:00',
                    'subject' => 'Newer subject',
                    'message' => 'Newer body',
                ],
                [
                    'id' => 'bbbbbbbbbbbb',
                    'saved_at' => '2026-01-01T00:00:00+00:00',
                    'subject' => 'Older subject',
                    'message' => 'Older body',
                ],
            ],
        ]);

        $message = str_repeat('m', 20000);
        $items = [];
        for ($index = 0; $index < 4; $index++) {
            $items[] = [
                'id' => sprintf('%012x', $index + 1),
                'saved_at' => '2026-01-01T00:00:00+00:00',
                'subject' => 'Chunked subject '.$index,
                'message' => $message,
            ];
        }
        $this->seedChunked('email_history.8', [
            'schema' => EmailHistory::SCHEMA,
            'items' => $items,
        ]);

        $single = EmailHistory::snapshots(7);
        $this->assertCount(2, $single);
        $this->assertSame('aaaaaaaaaaaa', $single[0]['id']);
        $this->assertSame('Newer subject', $single[0]['subject']);
        $this->assertSame('Older subject', $single[1]['subject']);
        $this->assertSame('Newer subject', EmailHistory::summaries(7)[0]['subject'] ?? null);
        $this->assertSame('Older body', EmailHistory::find(7, 'bbbbbbbbbbbb')['message'] ?? null);

        $chunked = EmailHistory::snapshots(8);
        $this->assertCount(4, $chunked);
        $this->assertSame('000000000001', $chunked[0]['id']);
        $this->assertSame('Chunked subject 2', $chunked[2]['subject']);
        $this->assertSame(20000, strlen($chunked[3]['message']));
        $this->assertSame('Chunked subject 3', EmailHistory::find(8, '000000000004')['subject'] ?? null);
    }

    public function test_settings_malformed_manifests_still_throw_loudly_for_strict_stores(): void
    {
        // Only the public homepage read degrades to the default page (a
        // corrupt document must not break the theme); every other stored
        // document keeps failing loudly with caller-specific messages so an
        // unreadable store never silently answers defaults to the admin
        // screens either. Saved styles are the strict probe here.
        $validJson = $this->encode(['schema' => Settings::SCHEMA, 'styles' => []]);
        $cases = [
            'manifest' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 0, 'bytes' => strlen($validJson), 'sha256' => hash('sha256', $validJson)],
                [],
                'Cloudzy Studio stored document manifest is invalid.',
            ],
            'incomplete' => [
                $this->manifest($validJson, 2),
                [substr($validJson, 0, 10)],
                'Cloudzy Studio stored document is incomplete.',
            ],
            'exceeds' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 1, 'bytes' => 1, 'sha256' => hash('sha256', 'x')],
                [str_repeat('a', 32 * 1024 * 1024 + 1)],
                'Cloudzy Studio stored document exceeds its limit.',
            ],
            'integrity' => (static function () use ($validJson): array {
                $manifest = [
                    '_cloudzy_storage' => self::MANIFEST,
                    'chunks' => 1,
                    'bytes' => strlen($validJson),
                    'sha256' => hash('sha256', 'different-content'),
                ];

                return [$manifest, [$validJson], 'Cloudzy Studio stored document failed integrity validation.'];
            })(),
            'json' => (static function (): array {
                $json = '{broken';

                return [
                    ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 1, 'bytes' => strlen($json), 'sha256' => hash('sha256', $json)],
                    [$json],
                    'Cloudzy Studio stored document is not valid JSON.',
                ];
            })(),
        ];

        foreach ($cases as $reason => [$manifest, $chunks, $expected]) {
            AddonSetting::where('addon', self::ADDON)->delete();
            Settings::clearCache();
            $this->storeManifest('styles', $manifest, $chunks);

            try {
                Settings::styles();
                $this->fail($reason.' manifest must fail loudly in Settings.');
            } catch (\RuntimeException $exception) {
                $this->assertSame($expected, $exception->getMessage(), $reason.' message');
            } catch (\Throwable $exception) {
                $this->fail($reason.' manifest threw '.get_class($exception).' instead of RuntimeException: '.$exception->getMessage());
            }
        }
    }

    public function test_a_corrupted_homepage_manifest_degrades_to_the_default_page(): void
    {
        // One corrupted row on the public homepage must never 500 the theme:
        // every unreadable stored document answers the PNLCS default
        // sections exactly like an absent row would. The import path keeps
        // rejecting bad payloads loudly (test below); only this read bends.
        Settings::savePage($this->smallDocument('Real homepage'));
        Settings::clearCache();
        $stored = Settings::page();
        $this->assertSame('Real homepage', $stored['sections'][0]['columns'][0]['widgets'][0]['props']['text']);

        $validJson = $this->encode(['schema' => Settings::SCHEMA, 'sections' => []]);
        $cases = [
            'manifest' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 0, 'bytes' => strlen($validJson), 'sha256' => hash('sha256', $validJson)],
                [],
            ],
            'incomplete' => [
                $this->manifest($validJson, 2),
                [substr($validJson, 0, 10)],
            ],
            'exceeds' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 1, 'bytes' => 1, 'sha256' => hash('sha256', 'x')],
                [str_repeat('a', Settings::MAX_IMPORT_BYTES + 1)],
            ],
            'integrity' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 1, 'bytes' => strlen($validJson), 'sha256' => hash('sha256', 'different-content')],
                [$validJson],
            ],
            'json' => (static function (): array {
                $json = '{broken';

                return [
                    ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 1, 'bytes' => strlen($json), 'sha256' => hash('sha256', $json)],
                    [$json],
                ];
            })(),
        ];

        foreach ($cases as $reason => [$manifest, $chunks]) {
            $this->clearKey('page');
            Settings::clearCache();
            $this->storeManifest('page', $manifest, $chunks);

            $page = Settings::page();
            $this->assertSame(Page::empty(), $page, $reason.' manifest must degrade to the default page');
            $this->assertFalse(Page::isActive($page), $reason.' page must not drive the homepage');
        }
    }

    public function test_the_import_path_still_rejects_bad_payloads_loudly(): void
    {
        // The homepage read bends; the configuration import does not. The
        // validator refuses malformed payloads wholesale and importAll()
        // answers false without writing a single row.
        $good = [
            'schema' => Settings::SCHEMA,
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-studio',
            'style' => ['schema' => Settings::SCHEMA, 'preset' => 'clearwater', 'inputs' => [], 'overrides' => ['light' => [], 'dark' => []]],
            'layout' => [],
            'branding' => [],
        ];
        $this->assertTrue(Settings::isValidFullExport($good));

        $badPayloads = [
            'schema' => ['schema' => 1, 'addon' => Settings::ADDON, 'kind' => 'cloudzy-studio'] + $good,
            'addon' => ['addon' => 'other'] + $good,
            'kind' => ['kind' => 'other'] + $good,
            'style' => ['style' => 'nope'] + $good,
            'preset' => ['style' => ['schema' => Settings::SCHEMA, 'preset' => 'no-such-preset', 'inputs' => [], 'overrides' => ['light' => [], 'dark' => []]], 'styles' => [], 'layout' => []],
            'site_pages' => ['site_pages' => 'nope'] + $good,
        ];
        foreach ($badPayloads as $reason => $payload) {
            $this->assertFalse(Settings::isValidFullExport($payload), $reason.' payload must be rejected');
            $this->assertFalse(Settings::importAll($payload), $reason.' import must refuse');
        }

        $this->assertSame([], AddonSetting::getForAddon(self::ADDON), 'the refused imports must not write anything');
    }

    public function test_site_pages_malformed_manifests_degrade_to_absent_without_hiding_siblings(): void
    {
        $this->seedSingle('site_page.about', [
            'schema' => SitePages::SCHEMA,
            'title' => 'Good about',
            'description' => '',
            'document' => $this->smallDocument('Good about body'),
            'updated_at' => '2026-01-01T00:00:00+00:00',
        ]);
        $validJson = $this->encode([
            'schema' => SitePages::SCHEMA,
            'title' => 'Unreadable ssl',
            'description' => '',
            'document' => $this->smallDocument('Unreadable body'),
            'updated_at' => '2026-01-01T00:00:00+00:00',
        ]);
        $goodHash = hash('sha256', $validJson);
        $cases = [
            'manifest' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 0, 'bytes' => strlen($validJson), 'sha256' => $goodHash],
                [],
            ],
            'incomplete' => [
                $this->manifest($validJson, 2),
                [substr($validJson, 0, 10)],
            ],
            'exceeds' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 1, 'bytes' => 1, 'sha256' => hash('sha256', 'x')],
                [str_repeat('a', SitePages::MAX_ROW_BYTES + 1)],
            ],
            'integrity' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 1, 'bytes' => strlen($validJson), 'sha256' => hash('sha256', 'different-content')],
                [$validJson],
            ],
            'json' => (static function (): array {
                $json = '{broken';

                return [
                    ['_cloudzy_storage' => 'cloudzy-chunked-json-v1', 'chunks' => 1, 'bytes' => strlen($json), 'sha256' => hash('sha256', $json)],
                    [$json],
                ];
            })(),
        ];

        foreach ($cases as $reason => [$manifest, $chunks]) {
            $this->clearKey('site_page.ssl');
            $this->clearKey('site_page_history.ssl');
            SitePages::clearCache();
            $this->storeManifest('site_page.ssl', $manifest, $chunks);
            $this->storeManifest('site_page_history.ssl', $manifest, $chunks);
            SitePages::clearCache();

            $this->assertNull(SitePages::storedPayload('ssl'), $reason.' storedPayload');
            $this->assertNull(SitePages::published('ssl'), $reason.' published');
            $this->assertSame([], SitePages::revisions('ssl'), $reason.' revisions');
            $this->assertSame([], SitePages::historyEntries('ssl'), $reason.' historyEntries');

            $published = SitePages::publishedAll();
            $this->assertArrayHasKey('about', $published, $reason.' keeps the healthy sibling');
            $this->assertArrayNotHasKey('ssl', $published, $reason.' hides the unreadable row');
            $this->assertSame('Good about', $published['about']['title'] ?? null);
        }
    }

    public function test_email_history_malformed_manifests_return_no_history(): void
    {
        $this->seedSingle('email_history.7', [
            'schema' => EmailHistory::SCHEMA,
            'items' => [[
                'id' => 'abcdef123456',
                'saved_at' => '2026-01-01T00:00:00+00:00',
                'subject' => 'Good history',
                'message' => 'Good body',
            ]],
        ]);
        $validJson = $this->encode([
            'schema' => EmailHistory::SCHEMA,
            'items' => [[
                'id' => 'abcdef123456',
                'saved_at' => '2026-01-01T00:00:00+00:00',
                'subject' => 'Unreadable history',
                'message' => 'Unreadable body',
            ]],
        ]);
        $cases = [
            'manifest' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 0, 'bytes' => strlen($validJson), 'sha256' => hash('sha256', $validJson)],
                [],
            ],
            'incomplete' => [
                $this->manifest($validJson, 2),
                [substr($validJson, 0, 10)],
            ],
            'exceeds' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 1, 'bytes' => 1, 'sha256' => hash('sha256', 'x')],
                [str_repeat('a', EmailHistory::MAX_ROW_BYTES + 1)],
            ],
            'integrity' => [
                ['_cloudzy_storage' => self::MANIFEST, 'chunks' => 1, 'bytes' => strlen($validJson), 'sha256' => hash('sha256', 'different-content')],
                [$validJson],
            ],
            'json' => (static function (): array {
                $json = '{broken';

                return [
                    ['_cloudzy_storage' => 'cloudzy-chunked-json-v1', 'chunks' => 1, 'bytes' => strlen($json), 'sha256' => hash('sha256', $json)],
                    [$json],
                ];
            })(),
        ];

        foreach ($cases as $reason => [$manifest, $chunks]) {
            $this->clearKey('email_history.9');
            $this->storeManifest('email_history.9', $manifest, $chunks);

            $this->assertSame([], EmailHistory::snapshots(9), $reason.' snapshots');
            $this->assertSame([], EmailHistory::summaries(9), $reason.' summaries');
            $this->assertNull(EmailHistory::find(9, 'abcdef123456'), $reason.' find');
            $this->assertSame('Good history', EmailHistory::snapshots(7)[0]['subject'] ?? null, $reason.' sibling');
        }
    }

    public function test_settings_save_rolls_back_partial_chunk_writes(): void
    {
        $this->seedSingle('page', $this->smallDocument('Old homepage'));
        $this->seedSingle('page_revisions', ['schema' => 1, 'items' => []]);
        $before = $this->snapshotRows();
        $this->createChunkFailureTriggers('page');

        try {
            Settings::savePage($this->largeDocument(5));
            $this->fail('The simulated partial chunk failure must abort the save.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('simulated partial chunk write failure', $exception->getMessage());
        }

        $this->assertSame($before, $this->snapshotRows(), 'manifest, first chunk and the history snapshot must roll back together');
        $this->assertSame(0, $this->chunkRowCount('page'));
        Settings::clearCache();
        $page = Settings::page();
        $this->assertSame('Old homepage', $page['sections'][0]['columns'][0]['widgets'][0]['props']['text']);
        $this->assertSame([], Settings::pageRevisions());
    }

    public function test_site_pages_save_rolls_back_partial_chunk_updates_and_history(): void
    {
        $this->seedChunked('site_page.about', [
            'schema' => SitePages::SCHEMA,
            'title' => 'Old about',
            'description' => '',
            'document' => $this->largeDocument(4),
            'updated_at' => '2026-01-01T00:00:00+00:00',
        ]);
        $this->seedSingle('site_page_history.about', [
            'schema' => SitePages::SCHEMA,
            'items' => [[
                'id' => '111111111111',
                'at' => '2026-01-01T00:00:00+00:00',
                'label' => 'Existing snapshot',
                'payload' => [
                    'title' => 'Existing history page',
                    'description' => '',
                    'document' => $this->smallDocument('Existing history body'),
                ],
            ]],
        ]);
        $before = $this->snapshotRows();
        $oldChunkCount = $this->chunkRowCount('site_page.about');
        $this->assertGreaterThan(1, $oldChunkCount);
        $this->createChunkFailureTriggers('site_page.about');

        try {
            SitePages::save('about', [
                'title' => 'New about',
                'description' => '',
                'document' => $this->largeDocument(5),
            ]);
            $this->fail('The simulated partial chunk update failure must abort the save.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('simulated partial chunk write failure', $exception->getMessage());
        }

        $this->assertSame($before, $this->snapshotRows(), 'page manifest, updated chunks and the new snapshot must roll back');
        $this->assertSame($oldChunkCount, $this->chunkRowCount('site_page.about'));
        SitePages::clearCache();
        $stored = SitePages::storedPayload('about');
        $this->assertSame('Old about', $stored['title'] ?? null);
        $this->assertCount(4, $stored['document']['sections'] ?? []);
        $entries = SitePages::historyEntries('about');
        $this->assertCount(1, $entries);
        $this->assertSame('111111111111', $entries[0]['id']);
        $this->assertSame('Existing history page', $entries[0]['payload']['title'] ?? null);
    }

    public function test_email_history_push_rolls_back_partial_chunk_updates(): void
    {
        $message = str_repeat('m', 20000);
        $items = [];
        for ($index = 0; $index < 4; $index++) {
            $items[] = [
                'id' => sprintf('%012x', $index + 1),
                'saved_at' => '2026-01-01T00:00:00+00:00',
                'subject' => 'Old subject '.$index,
                'message' => $message,
            ];
        }
        $this->seedChunked('email_history.7', [
            'schema' => EmailHistory::SCHEMA,
            'items' => $items,
        ]);
        $before = $this->snapshotRows();
        $oldChunkCount = $this->chunkRowCount('email_history.7');
        $this->assertGreaterThan(1, $oldChunkCount);
        $this->createChunkFailureTriggers('email_history.7');

        try {
            EmailHistory::push(7, 'New subject', 'New body');
            $this->fail('The simulated partial chunk update failure must abort the history push.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('simulated partial chunk write failure', $exception->getMessage());
        }

        $this->assertSame($before, $this->snapshotRows(), 'the old history manifest and chunks must be restored');
        $this->assertSame($oldChunkCount, $this->chunkRowCount('email_history.7'));
        $snapshots = EmailHistory::snapshots(7);
        $this->assertCount(4, $snapshots);
        $this->assertSame('Old subject 0', $snapshots[0]['subject']);
        $this->assertSame('Old subject 3', $snapshots[3]['subject']);
    }

    public function test_email_history_chunked_row_rewritten_as_single_removes_stale_chunks(): void
    {
        $message = str_repeat('m', 18000);
        $this->seedChunked('email_history.7', [
            'schema' => EmailHistory::SCHEMA,
            'items' => [
                [
                    'id' => '111111111111',
                    'saved_at' => '2026-01-01T00:00:00+00:00',
                    'subject' => 'First subject',
                    'message' => $message,
                ],
                [
                    'id' => '222222222222',
                    'saved_at' => '2026-01-01T00:00:00+00:00',
                    'subject' => 'Second subject',
                    'message' => $message,
                ],
            ],
        ]);
        $this->assertGreaterThan(1, $this->chunkRowCount('email_history.7'));

        $this->assertTrue(EmailHistory::forget(7, '111111111111'));

        $this->assertSame(0, $this->chunkRowCount('email_history.7'), 'rewriting chunked data as one row must delete every stale chunk');
        $this->assertSame([], $this->chunkKeys('email_history.7'));
        $raw = AddonSetting::getSetting(self::ADDON, 'email_history.7');
        $this->assertIsString($raw);
        $decoded = json_decode($raw, true);
        $this->assertIsArray($decoded);
        $this->assertArrayNotHasKey('_cloudzy_storage', $decoded);
        $this->assertSame(EmailHistory::SCHEMA, $decoded['schema'] ?? null);
        $this->assertCount(1, $decoded['items'] ?? []);
        $this->assertSame('222222222222', $decoded['items'][0]['id'] ?? null);

        $snapshots = EmailHistory::snapshots(7);
        $this->assertCount(1, $snapshots);
        $this->assertSame('Second subject', $snapshots[0]['subject']);
        $this->assertSame(18000, strlen($snapshots[0]['message']));
    }

    public function test_site_pages_save_removes_chunks_beyond_the_new_manifest_count(): void
    {
        $this->seedChunked('site_page.about', [
            'schema' => SitePages::SCHEMA,
            'title' => 'Many chunks',
            'description' => '',
            'document' => $this->largeDocument(8),
            'updated_at' => '2026-01-01T00:00:00+00:00',
        ]);
        $oldChunks = $this->chunkRowCount('site_page.about');
        $this->assertGreaterThan(1, $oldChunks);
        SitePages::clearCache();

        SitePages::save('about', [
            'title' => 'Fewer chunks',
            'description' => '',
            'document' => $this->largeDocument(3),
        ]);
        SitePages::clearCache();

        $newChunks = $this->chunkRowCount('site_page.about');
        $this->assertGreaterThan(1, $newChunks, 'the rewritten page must still be chunked to exercise stale cleanup');
        $this->assertLessThan($oldChunks, $newChunks);
        $manifest = $this->manifestFor('site_page.about');
        $this->assertSame($newChunks, $manifest['chunks'] ?? null);
        $expectedKeys = [];
        for ($index = 0; $index < $newChunks; $index++) {
            $expectedKeys[] = $this->chunkKey('site_page.about', $index);
        }
        $this->assertSame($expectedKeys, $this->chunkKeys('site_page.about'), 'chunks beyond the new manifest count must be deleted');

        $stored = SitePages::storedPayload('about');
        $this->assertNotNull($stored);
        $this->assertSame('Fewer chunks', $stored['title']);
        $this->assertCount(3, $stored['document']['sections'] ?? []);
    }

    public function test_settings_reset_page_deletes_chunked_manifest_and_all_chunks(): void
    {
        $this->seedChunked('page', $this->largeDocument(4));
        $this->assertGreaterThan(1, $this->chunkRowCount('page'));
        $this->assertGreaterThan(1, $this->manifestFor('page')['chunks'] ?? null);

        Settings::resetPage();
        Settings::clearCache();

        $this->assertNull(AddonSetting::getSetting(self::ADDON, 'page'));
        $this->assertSame(0, $this->chunkRowCount('page'));
        $this->assertSame([], $this->chunkKeys('page'));
        $this->assertSame(Page::empty(), Settings::page());
        $revisions = Settings::pageRevisions();
        $this->assertCount(1, $revisions);
        $this->assertSame('Before reset', $revisions[0]['label']);
        $this->assertCount(4, $revisions[0]['document']['sections'] ?? []);
    }

    public function test_settings_page_round_trips_utf8_split_inside_a_30kib_chunk_boundary(): void
    {
        $document = $this->utf8BoundaryDocument(0);
        $expectedDocument = null;
        $expectedJson = null;
        for ($shift = 0; $shift <= 2; $shift++) {
            $candidate = $this->utf8BoundaryDocument($shift);
            $sanitized = Page::sanitize($candidate);
            $json = $this->encode($sanitized, Settings::MAX_IMPORT_DEPTH);
            if (strlen($json) > self::CHUNK_BYTES && (ord($json[self::CHUNK_BYTES]) & 0xC0) === 0x80) {
                $document = $candidate;
                $expectedDocument = $sanitized;
                $expectedJson = $json;
                break;
            }
        }
        $this->assertNotNull($expectedJson, 'fixture must place the 30 KiB boundary inside a multi-byte UTF-8 character');
        $this->assertGreaterThan(60000, strlen(Crypt::encryptString($expectedJson)), 'fixture must require chunking');

        Settings::savePage($document);
        Settings::clearCache();

        $manifest = $this->manifestFor('page');
        $chunks = $this->chunkValues('page');
        $this->assertGreaterThan(1, count($chunks));
        $this->assertSame(count($chunks), $manifest['chunks'] ?? null);
        $this->assertSame(strlen($expectedJson), $manifest['bytes'] ?? null);
        $this->assertSame(hash('sha256', $expectedJson), $manifest['sha256'] ?? null);
        foreach ($chunks as $chunk) {
            $this->assertTrue(mb_check_encoding($chunk, 'UTF-8'), 'each stored chunk must be valid UTF-8');
            $this->assertLessThanOrEqual(self::CHUNK_BYTES, strlen($chunk));
        }
        $this->assertLessThan(self::CHUNK_BYTES, strlen($chunks[0]), 'the split must stop before the character crossing 30 KiB');
        $this->assertSame($expectedJson, implode('', $chunks));

        $stored = Settings::page();
        $expectedWidgets = $expectedDocument['sections'][0]['columns'][0]['widgets'];
        $actualWidgets = $stored['sections'][0]['columns'][0]['widgets'] ?? [];
        $this->assertCount(2, $actualWidgets);
        foreach ([0, 1] as $index) {
            $this->assertSame($expectedWidgets[$index]['props']['html'], $actualWidgets[$index]['props']['html'] ?? null);
        }
        $this->assertStringContainsString('€', $actualWidgets[0]['props']['html'] ?? '');
        $this->assertStringContainsString('😀', $actualWidgets[1]['props']['html'] ?? '');
    }

    public function test_settings_non_chunkable_row_over_encrypted_cap_fails_without_changing_existing_data(): void
    {
        Settings::saveBranding([
            'name' => 'Existing brand',
            'mark' => 'EB',
            'tagline' => 'Existing tagline',
            'logo' => 'https://example.test/logo.png',
        ]);
        Settings::clearCache();
        $before = $this->snapshotRows();

        try {
            Settings::saveBranding([
                'name' => 'Oversized',
                'tagline' => 'Oversized tagline',
                'logo' => 'https://example.test/'.str_repeat('a', 70000),
            ]);
            $this->fail('A non-chunkable branding row over the encrypted cap must fail.');
        } catch (\LengthException $exception) {
            $this->assertSame(
                'Cloudzy Studio value exceeds the encrypted addon_settings TEXT limit.',
                $exception->getMessage()
            );
        }

        $this->assertSame($before, $this->snapshotRows(), 'the failed write must leave the existing row untouched and create no chunks');
        $this->assertSame(0, $this->chunkRowCount('branding'));
        $this->assertSame([], $this->chunkKeys('branding'));
        Settings::clearCache();
        $branding = Settings::branding();
        $this->assertSame('Existing brand', $branding['name']);
        $this->assertSame('https://example.test/logo.png', $branding['logo']);
    }

    /** @return array<string, mixed> */
    private function smallDocument(string $text): array
    {
        return [
            'schema' => Page::SCHEMA,
            'sections' => [[
                'id' => 'sec-1',
                'layout' => 'full',
                'columns' => [['width' => 12, 'widgets' => [[
                    'id' => 'w-'.md5($text),
                    'type' => 'heading',
                    'props' => ['text' => $text, 'level' => '2'],
                ]]]],
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function largeDocument(int $sections): array
    {
        $out = [];
        for ($section = 0; $section < $sections; $section++) {
            $widgets = [];
            for ($widget = 0; $widget < 20; $widget++) {
                $widgets[] = [
                    'id' => 'w-'.$section.'-'.$widget,
                    'type' => 'html',
                    'props' => ['html' => '<p>'.str_repeat('x', 1100).'</p>'],
                ];
            }
            $out[] = [
                'id' => 'sec-'.$section,
                'layout' => 'full',
                'columns' => [['width' => 12, 'widgets' => $widgets]],
            ];
        }

        return ['schema' => Page::SCHEMA, 'sections' => $out];
    }

    /** @param array<string, mixed> $value */
    private function encode(array $value, int $depth = 512): string
    {
        return json_encode(
            $value,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            $depth
        );
    }

    /** @return array<string, mixed> */
    private function utf8BoundaryDocument(int $shift): array
    {
        return [
            'schema' => Page::SCHEMA,
            'sections' => [[
                'id' => 'sec-utf8',
                'layout' => 'full',
                'columns' => [[
                    'width' => 12,
                    'widgets' => [
                        [
                            'id' => 'utf8-1',
                            'type' => 'html',
                            'props' => ['html' => '<p>'.str_repeat('€', 7500).'</p>'],
                        ],
                        [
                            'id' => 'utf8-2',
                            'type' => 'html',
                            'props' => ['html' => '<p>'.str_repeat('a', $shift).str_repeat('€', 7490).str_repeat('😀', 9).'</p>'],
                        ],
                    ],
                ]],
            ]],
        ];
    }

    /** @param array<string, mixed> $value */
    private function seedSingle(string $key, array $value): string
    {
        $json = $this->encode($value);
        AddonSetting::setSetting(self::ADDON, $key, $json);

        return $json;
    }

    /** @param array<string, mixed> $value */
    private function seedChunked(string $key, array $value): string
    {
        $json = $this->encode($value);
        $chunks = $this->splitChunks($json);
        $this->assertGreaterThan(1, count($chunks), 'fixture '.$key.' must span multiple chunks');
        $this->storeManifest($key, $this->manifest($json, count($chunks)), $chunks);

        return $json;
    }

    /** @return array<string, mixed> */
    private function manifest(string $json, int $chunks): array
    {
        return [
            '_cloudzy_storage' => self::MANIFEST,
            'chunks' => $chunks,
            'bytes' => strlen($json),
            'sha256' => hash('sha256', $json),
        ];
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  array<int, string>  $chunks
     */
    private function storeManifest(string $key, array $manifest, array $chunks): void
    {
        AddonSetting::setSetting(
            self::ADDON,
            $key,
            json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
        foreach ($chunks as $index => $chunk) {
            AddonSetting::setSetting(self::ADDON, $this->chunkKey($key, $index), $chunk);
        }
    }

    /** @return array<int, string> */
    private function splitChunks(string $json): array
    {
        $chunks = [];
        for ($offset = 0, $length = strlen($json); $offset < $length;) {
            $chunk = mb_strcut($json, $offset, self::CHUNK_BYTES, 'UTF-8');
            $this->assertNotSame('', $chunk, 'chunk splitting must make progress');
            $chunks[] = $chunk;
            $offset += strlen($chunk);
        }

        return $chunks;
    }

    private function chunkKey(string $key, int $index): string
    {
        return $key.self::CHUNK_SUFFIX.str_pad((string) $index, 4, '0', STR_PAD_LEFT);
    }

    /** @return array<string, mixed> */
    private function manifestFor(string $key): array
    {
        $raw = AddonSetting::getSetting(self::ADDON, $key);
        $this->assertIsString($raw);
        $decoded = json_decode($raw, true);
        $this->assertIsArray($decoded);
        $this->assertSame(self::MANIFEST, $decoded['_cloudzy_storage'] ?? null);

        return $decoded;
    }

    /** @return array<int, string> */
    private function chunkValues(string $key): array
    {
        $manifest = $this->manifestFor($key);
        $count = $manifest['chunks'] ?? null;
        $this->assertIsInt($count);
        $chunks = [];
        for ($index = 0; $index < $count; $index++) {
            $chunk = AddonSetting::getSetting(self::ADDON, $this->chunkKey($key, $index));
            $this->assertIsString($chunk);
            $chunks[] = $chunk;
        }

        return $chunks;
    }

    /** @return array<int, string> */
    private function chunkKeys(string $key): array
    {
        $prefix = $key.self::CHUNK_SUFFIX;
        $keys = [];
        foreach (AddonSetting::where('addon', self::ADDON)->pluck('setting')->all() as $setting) {
            if (str_starts_with((string) $setting, $prefix)) {
                $keys[] = (string) $setting;
            }
        }
        sort($keys);

        return $keys;
    }

    private function clearKey(string $key): void
    {
        $prefix = $key.self::CHUNK_SUFFIX;
        AddonSetting::where('addon', self::ADDON)
            ->where(function ($query) use ($key, $prefix): void {
                $query->where('setting', $key)
                    ->orWhereRaw('substr(setting, 1, ?) = ?', [strlen($prefix), $prefix]);
            })
            ->delete();
    }

    private function chunkRowCount(string $key): int
    {
        $prefix = $key.self::CHUNK_SUFFIX;

        return AddonSetting::where('addon', self::ADDON)
            ->whereRaw('substr(setting, 1, ?) = ?', [strlen($prefix), $prefix])
            ->count();
    }

    /** @return array<string, mixed> */
    private function snapshotRows(): array
    {
        $rows = AddonSetting::getForAddon(self::ADDON);
        ksort($rows);

        return $rows;
    }

    /**
     * Abort the transaction when the second chunk row is inserted or updated,
     * after the manifest and first chunk have already been written. The SQLite
     * trigger makes the failure real at the database layer, so DB::transaction
     * must roll back the partial write.
     */
    private function createChunkFailureTriggers(string $key): void
    {
        $target = $key.self::CHUNK_SUFFIX.'0001';
        $safe = str_replace('.', '_', $key);
        foreach (['INSERT', 'UPDATE'] as $operation) {
            $name = 'fail_partial_chunk_'.$safe.'_'.strtolower($operation);
            DB::statement(
                'CREATE TRIGGER '.$name.' BEFORE '.$operation.' ON addon_settings '
                ."WHEN NEW.addon = '".self::ADDON."' AND NEW.setting = '".$target."' "
                ."BEGIN SELECT RAISE(ABORT, 'simulated partial chunk write failure'); END"
            );
        }
    }
}
