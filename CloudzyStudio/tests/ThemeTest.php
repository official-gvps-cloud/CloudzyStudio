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
use Illuminate\Support\Facades\Facade;
use Modules\Addons\CloudzyStudio\CloudzyStudioModule;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Theme;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ThemeTest extends TestCase
{
    private Manager $db;
    private bool $active = true;

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Container();
        Container::setInstance($app);
        Facade::setFacadeApplication($app);
        $app->instance('request', Request::create('/'));
        $app->instance('encrypter', new Encrypter(random_bytes(32), 'AES-256-CBC'));
        $app->instance('cache', new Repository(new ArrayStore()));
        $addons = $this->createStub(AddonManager::class);
        $addons->method('isActive')->willReturnCallback(
            fn (string $name): bool => $name === Settings::ADDON && $this->active
        );
        $app->instance(AddonManager::class, $addons);
        $this->db = new Manager($app);
        $this->db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->db->bootEloquent();
        $app->instance('db', $this->db->getDatabaseManager());
        $this->db->getConnection()->getSchemaBuilder()->create('addon_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('addon');
            $table->string('setting');
            $table->text('value');
            $table->timestamps();
            $table->unique(['addon', 'setting']);
        });
        foreach (['style', 'layout', 'branding'] as $key) {
            $this->seed($key, ['schema' => Settings::SCHEMA]);
        }
    }

    private function seed(string $key, array $value): void
    {
        AddonSetting::setSetting(Settings::ADDON, $key, json_encode($value, JSON_THROW_ON_ERROR));
    }

    public function test_page_and_route_seo_share_one_settings_fetch_and_follow_core_activation(): void
    {
        $defaultFooter = Settings::footer();
        Settings::saveFooter(['description' => 'Saved footer', 'show_domains' => false, 'payments' => []]);
        Settings::saveNavPromo(['text' => 'Saved promo', 'button_label' => 'Go', 'button_url' => '/sale']);
        $this->seed('page', ['sections' => [['columns' => [['widgets' => [['type' => 'heading']]]]]]]);
        $routes = ['home' => 'home', 'client.login' => 'login', 'client.register' => 'register', 'client.home' => 'dashboard'];
        $seo = [];
        foreach ($routes as $key) {
            $seo[$key] = ['title' => "Title $key", 'description' => "Description $key", 'image' => "/$key.png"];
        }
        $this->seed('seo', ['seo' => $seo]);
        $connection = $this->db->getConnection();
        $connection->enableQueryLog();
        $this->assertTrue(Page::isActive(Theme::page()));
        $this->assertSame('Saved footer', Settings::footer()['description']);
        $this->assertSame('Saved promo', Settings::navPromo()['text']);
        Settings::decoration();
        foreach ($routes as $route => $key) {
            $this->assertSame($seo[$key], Theme::seo($route));
            $this->assertSame($seo[$key], Theme::viewModel($route)['seo']);
        }
        $this->assertNull(Theme::seo('unknown'));
        $this->assertCount(1, $connection->getQueryLog());

        $module = new CloudzyStudioModule();
        $module->deactivate();
        $this->active = false; // Core changes the flag after the callback.
        $this->assertSame($defaultFooter, Settings::footer());
        $this->assertSame(Settings::NAV_PROMO_DEFAULTS, Settings::navPromo());
        $this->assertSame(Page::empty(), Settings::page());
        $this->assertSame(Page::empty(), Theme::page());
        $this->assertNull(Theme::seo('home'));
        $this->assertNull(Theme::viewModel('home'));
        $this->assertCount(1, $connection->getQueryLog());
        $module->activate();
        $this->active = true;
        $this->assertSame('Saved footer', Settings::footer()['description']);
        $this->assertSame('Saved promo', Settings::navPromo()['text']);
        $this->assertTrue(Page::isActive(Theme::page()));
        $this->assertSame($seo['home'], Theme::seo('home'));
    }

    public function test_writes_reset_and_request_changes_invalidate_both_caches(): void
    {
        $this->assertNull(Theme::viewModel('home')['seo']);
        Settings::saveSeo('home', ['title' => 'Saved']);
        $this->assertSame('Saved', Theme::viewModel('home')['seo']['title']);
        $this->seed('seo', ['seo' => ['home' => ['title' => 'Next']]]);
        app()->instance('request', Request::create('/'));
        $this->assertSame('Next', Theme::viewModel('home')['seo']['title']);
        Settings::savePage(['sections' => [['columns' => [['widgets' => [['type' => 'heading']]]]]]]);
        $this->assertTrue(Page::isActive(Theme::page()));
        Settings::resetPage();
        $this->assertSame(Page::empty(), Theme::page());
        Settings::resetAll();
        $this->assertNull(Theme::seo('home'));
    }

    public function test_legacy_looks_preserve_existing_names_and_resolve_repeated_collisions(): void
    {
        $name = str_repeat('é', 60);
        $prefix = str_repeat('é', 56);
        $existing = [$name => ['saved_at' => 'original'], "$prefix (2)" => ['saved_at' => 'second']];
        $this->seed('styles', ['styles' => $existing]);
        $look = ['name' => $name, 'payload' => ['appearance' => ['preset' => 'cumulus']]];
        $this->seed('legacy_looks', ['legacy' => [$look + ['saved_at' => 'third'], $look + ['saved_at' => 'fourth']]]);
        $styles = Settings::styles();
        $this->assertCount(4, $styles);
        $this->assertSame($existing, array_intersect_key($styles, $existing));
        $this->assertSame('third', $styles["$prefix (3)"]['saved_at']);
        $this->assertSame('fourth', $styles["$prefix (4)"]['saved_at']);
        $this->assertNull(AddonSetting::getSetting(Settings::ADDON, 'legacy_looks'));
        $this->assertSame($styles, Settings::styles());
    }

    public function test_identical_legacy_looks_keep_distinct_names_without_timestamps(): void
    {
        $looks = [
            ['name' => 'First Look', 'payload' => ['appearance' => ['preset' => 'mint']]],
            ['name' => 'Second Look', 'payload' => ['appearance' => ['preset' => 'mint']]],
        ];
        $this->seed('legacy_looks', ['legacy' => $looks]);

        $styles = Settings::styles();
        $this->assertArrayHasKey('First Look', $styles);
        $this->assertArrayHasKey('Second Look', $styles);
        $this->assertSame($styles['First Look']['inputs'], $styles['Second Look']['inputs']);
        $this->assertNull(AddonSetting::getSetting(Settings::ADDON, 'legacy_looks'));
    }

    public function test_failed_legacy_cleanup_rolls_back_the_styles_write(): void
    {
        $this->seed('legacy_looks', ['legacy' => [
            ['name' => 'Parked', 'payload' => ['appearance' => ['preset' => 'mint']]],
        ]]);
        $this->db->getConnection()->statement(
            "CREATE TRIGGER block_legacy_delete BEFORE DELETE ON addon_settings "
            ."WHEN OLD.setting = 'legacy_looks' BEGIN SELECT RAISE(ABORT, 'blocked'); END"
        );

        try {
            Settings::styles();
            $this->fail('The blocked cleanup must abort the conversion.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('blocked', $exception->getMessage());
        }

        $this->assertNull(AddonSetting::getSetting(Settings::ADDON, 'styles'));
        $this->assertNotNull(AddonSetting::getSetting(Settings::ADDON, 'legacy_looks'));

        $this->db->getConnection()->statement('DROP TRIGGER block_legacy_delete');
        $styles = Settings::styles();
        $this->assertArrayHasKey('Parked', $styles);
        $this->assertSame($styles, Settings::styles());
    }

    public function test_footer_and_promo_share_widget_link_rules(): void
    {
        foreach (['/path', '#anchor', 'https://example.test/path', 'http://example.test'] as $url) {
            Settings::saveFooter(['url' => $url]);
            Settings::saveNavPromo(['button_url' => $url]);
            $this->assertSame($url, Settings::footer()['url']);
            $this->assertSame($url, Settings::navPromo()['button_url']);
        }
        foreach (['//host', '/\\host', "/\t/host", 'javascript:alert(1)', 'https://'] as $url) {
            $this->seed('footer', ['footer' => ['url' => $url]]);
            $this->seed('nav_promo', ['nav_promo' => ['button_url' => $url]]);
            Settings::clearCache();
            $this->assertSame('', Settings::footer()['url']);
            $this->assertSame(Settings::NAV_PROMO_DEFAULTS['button_url'], Settings::navPromo()['button_url']);
        }
    }
}
