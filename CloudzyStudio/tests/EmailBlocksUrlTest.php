<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Illuminate\Container\Container;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Modules\Addons\CloudzyStudio\Support\EmailBlocks;
use PHPUnit\Framework\TestCase;

/**
 * Site-relative button URLs are absolutized at render time. Email clients
 * have no site context, so a stored "/client" path must leave the renderer
 * as the install's own absolute URL — the same url() helper core's mailables
 * resolve their links with. Absolute schemes (http, https, mailto) and
 * {merge_field} placeholders pass through untouched.
 *
 * The bare-Application boot mirrors EmailRenderContextRegistrationTest: a
 * config repository + request give the URL generator a root, so the test
 * proves the absolutized href without a database.
 */
final class EmailBlocksUrlTest extends TestCase
{
    private ?Container $previousContainer = null;
    private $previousFacadeApp = null;

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->previousFacadeApp);
        Container::setInstance($this->previousContainer);
        parent::tearDown();
    }

    private function bootApp(string $root): Application
    {
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApp = Facade::getFacadeApplication();

        $app = new Application(sys_get_temp_dir());
        $app->instance('files', new Filesystem());
        $dispatcher = new \Illuminate\Events\Dispatcher($app);
        $app->instance('events', $dispatcher);
        $app->instance('router', new Router($dispatcher, $app));
        $app->instance('request', Request::create($root));
        $app->instance('config', new \Illuminate\Config\Repository([
            'app' => [
                'url' => $root,
                'key' => 'base64:'.base64_encode(random_bytes(32)),
            ],
        ]));

        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        Container::setInstance($app);

        return $app;
    }

    public function test_a_site_relative_button_is_absolutized_against_the_install_root(): void
    {
        $this->bootApp('https://panel.example.test');

        $html = EmailBlocks::render("[Open the client area](/client)\n\n[Mail us](mailto:billing@example.test)");

        $this->assertStringContainsString('href="https://panel.example.test/client" rel="noopener"', $html);
        $this->assertStringContainsString('href="mailto:billing@example.test" rel="noopener"', $html);

        // Paths with query strings and fragments keep them.
        $withQuery = EmailBlocks::render('[Open](/client/invoices?x=1#top)');
        $this->assertStringContainsString('href="https://panel.example.test/client/invoices?x=1#top"', $withQuery);

        // Render URL helper agrees with the rendered href.
        $this->assertSame('https://panel.example.test/client', EmailBlocks::renderUrl('/client'));
        $this->assertSame('https://panel.example.test/client', EmailBlocks::absoluteUrl('/client'));
    }

    public function test_absolute_urls_and_merge_placeholders_pass_through_untouched(): void
    {
        $this->bootApp('https://panel.example.test');

        $this->assertSame('https://elsewhere.test/pay', EmailBlocks::renderUrl('https://elsewhere.test/pay'));
        $this->assertSame('http://elsewhere.test/pay', EmailBlocks::renderUrl('http://elsewhere.test/pay'));
        $this->assertSame('mailto:billing@example.test', EmailBlocks::renderUrl('mailto:billing@example.test'));
        $this->assertSame('{add_card_url}', EmailBlocks::renderUrl('{add_card_url}'));

        // renderTemplate() (the outgoing path) absolutizes too: a stored
        // relative button renders clickable in a real mail client.
        $html = EmailBlocks::renderTemplate("[Open]({client_area_url})\n\n[Docs](/docs)", ['client_area_url' => 'https://panel.example.test/client']);
        $this->assertStringContainsString('href="https://panel.example.test/client" rel="noopener"', $html);
        $this->assertStringContainsString('href="https://panel.example.test/docs" rel="noopener"', $html);
    }

    public function test_an_unsafe_relative_path_still_never_becomes_a_link(): void
    {
        $this->bootApp('https://panel.example.test');

        $html = EmailBlocks::render('[Click](//evil.test)');

        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('Click', $html);
    }
}
