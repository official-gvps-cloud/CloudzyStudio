<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Services\ThemeManager;

/**
 * One source of truth for "Cloudzy Studio owns the PNLCS Appearance screen".
 *
 * Studio only takes over when the Cloudzy theme is the active theme. The
 * addon being active is implied: PNLCS only boots an addon's service provider
 * and hooks.php while the addon is active.
 *
 * Everything that needs the answer — the client-head hook, the admin footer
 * script and the Appearance-route middleware — reads it from here, so there
 * is no second copy of the slug check to drift.
 */
final class Takeover
{
    public const THEME_SLUG = 'cloudzy';

    /**
     * Core Appearance routes (PNLCS 1.37 routes/admin.php:358-382) and the
     * Studio screen each one is handed to. Every value is a route name.
     *
     * @var array<string, string>
     */
    private const ROUTE_TARGETS = [
        // The Appearance page itself is handled separately: the hash decides.
        'admin.settings.appearance.update' => 'cloudzy.admin.overview',
        'admin.settings.appearance.darkmode' => 'cloudzy.admin.overview',
        'admin.settings.appearance.whitelabel' => 'cloudzy.admin.brand',
        'admin.settings.appearance.logo' => 'cloudzy.admin.brand',
        'admin.settings.appearance.logo.remove' => 'cloudzy.admin.brand',
        'admin.settings.appearance.favicon' => 'cloudzy.admin.brand',
        'admin.settings.appearance.favicon.remove' => 'cloudzy.admin.brand',
        'admin.settings.appearance.sections' => 'cloudzy.admin.website',
        'admin.settings.appearance.sections.reorder' => 'cloudzy.admin.website',
        'admin.settings.appearance.sections.update' => 'cloudzy.admin.website',
        'admin.settings.appearance.sections.content' => 'cloudzy.admin.website',
        'admin.settings.appearance.sections.content.save' => 'cloudzy.admin.website',
        'admin.settings.appearance.theme.activate' => 'cloudzy.admin.theme',
        'admin.settings.appearance.theme.install' => 'cloudzy.admin.theme',
        'admin.settings.appearance.theme.delete' => 'cloudzy.admin.theme',
        'admin.settings.appearance.theme.download' => 'cloudzy.admin.theme',
    ];

    /**
     * Hash on the Appearance URL => Studio route. Themes and White-label used
     * to be two of its tabs; they now live on Studio's own screens.
     *
     * @var array<string, string>
     */
    private const HASH_TARGETS = [
        'colors' => 'cloudzy.admin.overview',
        'darkmode' => 'cloudzy.admin.overview',
        'builder' => 'cloudzy.admin.website',
        'themes' => 'cloudzy.admin.theme',
        'whitelabel' => 'cloudzy.admin.brand',
    ];

    /**
     * True when the Cloudzy theme is active. Never throws: the theme can be
     * missing or the container unavailable during install.
     */
    public static function active(): bool
    {
        try {
            return app(ThemeManager::class)->getActiveSlug() === self::THEME_SLUG;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * The route name that owns a core Appearance route, or null when Studio
     * does not take that route over.
     */
    public static function target(string $routeName): ?string
    {
        if ($routeName === 'admin.settings.appearance') {
            return 'cloudzy.admin.overview';
        }

        return self::ROUTE_TARGETS[$routeName] ?? null;
    }

    /**
     * The Studio route for the Appearance page's URL hash.
     */
    public static function targetForHash(?string $hash): string
    {
        $hash = ltrim((string) $hash, '#');

        return self::HASH_TARGETS[$hash] ?? 'cloudzy.admin.overview';
    }

    /**
     * True for a core Appearance route that Studio intercepts.
     */
    public static function ownsRoute(?string $routeName): bool
    {
        return $routeName !== null && self::target($routeName) !== null;
    }
}
