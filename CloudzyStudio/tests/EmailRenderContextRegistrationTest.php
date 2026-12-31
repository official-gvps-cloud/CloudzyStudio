<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Modules\Addons\CloudzyStudio\CloudzyStudioServiceProvider;
use Modules\Addons\CloudzyStudio\Support\EmailRenderContext;
use PHPUnit\Framework\TestCase;

/**
 * The capture listener must be invoked before core's ApplyEmailTemplate on
 * MessageSending. Core registers its `$listen` map from an application
 * `booting` callback (which Laravel fires before any provider's boot()), so
 * the provider re-registers the event's existing listeners with the capture
 * first. This test boots a bare Application to prove the resulting order.
 */
final class EmailRenderContextRegistrationTest extends TestCase
{
    public function test_the_capture_listener_runs_before_core_apply_email_template(): void
    {
        $previousContainer = Container::getInstance();
        $previousFacadeApp = Facade::getFacadeApplication();

        $app = new Application(sys_get_temp_dir());
        $app->instance('files', new Filesystem());
        $dispatcher = new Dispatcher($app);
        $app->instance('events', $dispatcher);
        $app->instance('router', new Router($dispatcher, $app));
        $app->instance('request', Request::create('/'));

        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        Container::setInstance($app);

        // Mirrors Illuminate\Foundation\Support\Providers\EventServiceProvider:
        // core listeners are added from an application `booting` callback,
        // which runs before every provider's boot().
        $app->booting(function () use ($dispatcher): void {
            $dispatcher->listen(MessageSending::class, \App\Listeners\ApplyEmailTemplate::class);
            $dispatcher->listen(MessageSending::class, \App\Listeners\BrandEmailSubject::class);
        });

        try {
            $app->register(CloudzyStudioServiceProvider::class);
            $app->boot();

            $listeners = array_values($dispatcher->getRawListeners()[MessageSending::class] ?? []);
            $this->assertSame(
                [
                    [EmailRenderContext::class, 'capture'],
                    \App\Listeners\ApplyEmailTemplate::class,
                    \App\Listeners\BrandEmailSubject::class,
                ],
                $listeners
            );
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($previousFacadeApp);
            Container::setInstance($previousContainer);
        }
    }
}
