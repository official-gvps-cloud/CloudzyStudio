<?php

namespace Modules\Addons\CloudzyStudio\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Addons\CloudzyStudio\Support\Takeover;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hands PNLCS's built-in Appearance editor over to Cloudzy Studio while the
 * Cloudzy theme is active.
 *
 * PNLCS registers its Appearance routes itself and has no hook for removing
 * them, so the addon pushes this middleware onto the core "web" group. Laravel
 * expands middleware groups when a request is dispatched, which means the
 * addon can cover routes it did not declare, with no core file edited.
 *
 * The middleware is a pass-through unless all of these hold:
 *  - the Cloudzy theme is the active theme (Takeover::active());
 *  - the request is an admin request and an admin is signed in;
 *  - the route is one of the 17 core Appearance routes.
 *
 * Core saves (colors, homepage sections, white-label, dark mode, logo,
 * favicon, theme CRUD) are refused: Studio has its own screens and its own
 * mirror controllers for the same settings. When Cloudzy is not the active
 * theme the core editor works exactly as shipped.
 */
class StudioOwnsAppearance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Takeover::active()) {
            return $next($request);
        }

        // Only an authenticated admin sees the takeover. Guests are left to
        // the core admin.auth middleware so the login redirect is unchanged.
        try {
            if (! auth('admin')->check()) {
                return $next($request);
            }
            // A signed-in admin without the settings permission must get the
            // core 403, not a redirect into a screen they cannot open.
            if (! auth('admin')->user()?->hasPermission('manage_settings')) {
                return $next($request);
            }
        } catch (\Throwable) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();
        if (! Takeover::ownsRoute($routeName)) {
            return $next($request);
        }

        // The Appearance page itself: send the operator to the Studio screen
        // the tab/hash they asked for now lives on. The hash never reaches
        // the server, so the page opens on Style by default; the footer
        // script maps the in-page tab clicks (which set the hash) as well.
        if ($routeName === 'admin.settings.appearance') {
            return redirect()->route(Takeover::targetForHash($request->input('tab')));
        }

        $target = Takeover::target((string) $routeName);
        if ($target === null) {
            return $next($request);
        }

        $message = 'Cloudzy Studio owns this setting while the Cloudzy theme is active.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'redirect' => route($target),
            ], 409);
        }

        return redirect()->route($target)->with('info', $message);
    }
}
