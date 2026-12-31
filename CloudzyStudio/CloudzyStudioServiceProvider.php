<?php

namespace Modules\Addons\CloudzyStudio;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Addons\CloudzyStudio\Http\Middleware\StudioOwnsAppearance;

class CloudzyStudioServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // The namespace is the addon's own: "cloudzy-studio::". The theme's
        // slug is "cloudzy", and one namespace must never stand for both.
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'cloudzy-studio');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');

        // PNLCS registers its Appearance routes itself and offers no hook to
        // remove them. Pushing onto the core "web" group lets the addon
        // intercept those routes from its own provider, without editing a
        // core file. Laravel expands middleware groups at dispatch, so this
        // applies to routes declared before this provider booted as well.
        // The middleware is a pass-through unless Cloudzy is the active theme.
        Route::pushMiddlewareToGroup('web', StudioOwnsAppearance::class);

        // Capture the operator's UNMERGED email template body when a message is
        // about to be sent, so the theme's emails/custom view can parse the
        // operator template first and substitute merge values after (see
        // Support\EmailRenderContext). This MUST run before core's
        // ApplyEmailTemplate listener.
        //
        // Core registers its listeners from an application `booting` callback
        // (Illuminate\Foundation\Support\Providers\EventServiceProvider::register()
        // -> $this->booting(...)), which Laravel fires BEFORE any provider's boot().
        // A plain Event::listen() here would therefore land after ApplyEmailTemplate.
        // Re-registering this event's existing raw listeners with the capture first
        // guarantees capture runs first while leaving every core listener
        // unchanged and in order. The capture only reads the event and never
        // modifies or cancels it.
        if (class_exists(\Illuminate\Mail\Events\MessageSending::class)) {
            $event = \Illuminate\Mail\Events\MessageSending::class;
            $capture = [\Modules\Addons\CloudzyStudio\Support\EmailRenderContext::class, 'capture'];
            try {
                $dispatcher = $this->app->make('events');
            } catch (\Throwable) {
                $dispatcher = null;
            }
            if (is_object($dispatcher)
                && method_exists($dispatcher, 'getRawListeners')
                && method_exists($dispatcher, 'forget')
                && method_exists($dispatcher, 'listen')) {
                $existing = $dispatcher->getRawListeners()[$event] ?? [];
                $dispatcher->forget($event);
                $dispatcher->listen($event, $capture);
                foreach ($existing as $listener) {
                    if ($listener === $capture) {
                        continue;
                    }
                    $dispatcher->listen($event, $listener);
                }
            } else {
                \Illuminate\Support\Facades\Event::listen($event, $capture);
            }
        }
    }
}
