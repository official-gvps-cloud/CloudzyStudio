<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Models\AddonSetting;
use App\Models\Setting;
use App\Services\AddonManager;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Modules\Addons\CloudzyStudio\Support\Draft;
use Modules\Addons\CloudzyStudio\Support\Media;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\SitePages;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** Behavioral guard for every persisted/session source Media::isReferenced scans. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MediaReferenceCompatibilityTest extends TestCase
{
    private ?Container $previousContainer = null;

    private mixed $previousFacadeApplication = null;

    private Application $app;

    private Store $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();

        $this->app = new Application(dirname(__DIR__, 4));
        $this->app->instance('request', Request::create('https://studio-contract.test/'));
        $this->app->instance('encrypter', new Encrypter(random_bytes(32), 'AES-256-CBC'));
        $this->app->instance('cache', new Repository(new ArrayStore()));
        $this->app->instance(AddonManager::class, new class {
            public function isActive(string $addon): bool
            {
                return $addon === Settings::ADDON;
            }
        });
        $this->app->instance('session', $this->session = new Store('media-contract', new ArraySessionHandler(120)));
        Container::setInstance($this->app);

        $capsule = new Manager($this->app);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->bootEloquent();
        $this->app->instance('db', $capsule->getDatabaseManager());
        $this->app->instance('db.schema', $capsule->getConnection()->getSchemaBuilder());
        $this->app->instance('url', new UrlGenerator(new RouteCollection(), Request::create('https://studio-contract.test/')));
        Facade::setFacadeApplication($this->app);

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
        Setting::set('active_theme_slug', 'panelica');
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previousContainer);
        Facade::setFacadeApplication($this->previousFacadeApplication);
        parent::tearDown();
    }

    public function test_is_referenced_keeps_every_declared_media_source_live(): void
    {
        $sources = [
            'homepage page' => fn (string $path) => Settings::savePage($this->document($path)),
            'page library' => fn (string $path) => Settings::savePageToLibrary('media contract page', $this->document($path)),
            'section library' => fn (string $path) => Settings::saveSectionToLibrary('media contract section', $this->section($path)),
            'homepage revisions' => fn (string $path) => Settings::pushPageRevision($this->document($path)),
            'session draft' => fn (string $path) => Draft::put($this->document($path)),
            'Studio branding' => fn (string $path) => Settings::saveBranding(['logo' => $path]),
            'published site page' => fn (string $path) => SitePages::save('about', ['document' => $this->document($path)]),
            'site-page history' => function (string $path): void {
                SitePages::save('ssl', ['document' => $this->document($path)]);
                SitePages::reset('ssl');
            },
            'legal override' => fn (string $path) => SitePages::save('legal/terms', ['document' => $this->document($path)]),
        ];

        foreach ($sources as $label => $plant) {
            $path = 'branding/cloudzy/media-contract-'.str_replace(' ', '-', $label).'.webp';
            $plant($path);

            $this->assertTrue(Media::isReferenced($path), $label.' must protect a referenced upload');
        }

        $unrelated = 'branding/cloudzy/media-contract-unrelated.webp';
        AddonSetting::setSetting(Settings::ADDON, 'unrelated_media_contract', json_encode(['src' => $unrelated], JSON_THROW_ON_ERROR));
        $this->assertFalse(Media::isReferenced($unrelated), 'an unrelated addon_settings row is not a media source');
    }

    /** @return array<string, mixed> */
    private function document(string $path): array
    {
        return [
            'schema' => Page::SCHEMA,
            'sections' => [[
                'id' => 'media-section',
                'layout' => 'full',
                'columns' => [[
                    'width' => 12,
                    'widgets' => [[
                        'id' => 'media-widget',
                        'type' => 'image',
                        'props' => ['src' => $path, 'alt' => 'Contract image'],
                    ]],
                ]],
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function section(string $path): array
    {
        return $this->document($path)['sections'][0];
    }
}
