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
    }
}
