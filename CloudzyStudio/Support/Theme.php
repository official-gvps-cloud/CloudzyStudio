<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Services\AddonManager;

/**
 * The one doorway between the theme and the addon.
 *
 * themes/cloudzy calls Theme::viewModel() from a single class_exists guard;
 * everything it needs — resolved tokens for both schemes, the layout,
 * branding and the current page's SEO — arrives in one array, memoized for
 * the request. No Blade file parses addon settings, no value is computed
 * twice, and nothing here can throw at the theme.
 */
final class Theme
{
    /** @var \WeakMap<\Illuminate\Http\Request, array<string, array>>|null */
    private static ?\WeakMap $views = null;

    public static function clearCache(): void
    {
        if (app()->bound('request') && is_object(request())) {
            if (self::$views !== null) {
                unset(self::$views[request()]);
            }
            return;
        }
        self::$views = null;
    }

    /**
     * Cache-busting version for the theme's CSS/JS: the manifest's
     * asset_version (independent of the release version), then the theme
     * version, then the addon version as a last resort.
     */
    public static function assetVersion(): string
    {
        try {
            $theme = app(\App\Services\ThemeManager::class)->getActive();
            if ($theme !== null) {
                $manifest = $theme->path.'/theme.json';
                if (is_file($manifest)) {
                    $json = json_decode((string) file_get_contents($manifest), true);
                    if (is_array($json) && is_string($json['asset_version'] ?? null) && $json['asset_version'] !== '') {
                        return $json['asset_version'];
                    }
                }

                return $theme->version;
            }
        } catch (\Throwable) {
        }

        return \Modules\Addons\CloudzyStudio\CloudzyStudioModule::VERSION;
    }

    public static function enabled(): bool
    {
        try {
            return app(AddonManager::class)->isActive(Settings::ADDON);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function page(): array
    {
        try {
            return Settings::page();
        } catch (\Throwable) {
            return Page::empty();
        }
    }

    public static function seo(?string $routeName): ?array
    {
        try {
            return self::enabled() ? Settings::seoForRoute($routeName) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  string|null  $routeName  the current route name, for SEO
     * @return array{tokens: array{light: array<string, string>, dark: array<string, string>}, layout: array{navigation: string, side: string, mode: string, rail: bool, density: string, condensed: bool, sticky: bool, footer: string, boxed: bool}, branding: array{name: string, mark: string, tagline: string, logo: string, logo_url: string}, seo: array{title: string, description: string, image: string}|null, fonts_link: string, decoration: string}|null
     */
    public static function viewModel(?string $routeName): ?array
    {
        try {
            if (! self::enabled()) {
                return null;
            }
            $request = app()->bound('request') ? request() : null;
            $key = $routeName ?? '';
            if ($request && isset(self::$views[$request][$key])) {
                return self::$views[$request][$key];
            }
            $style = Settings::style();
            $view = [
                'tokens' => $style['tokens'],
                'layout' => Settings::layout(),
                'branding' => Settings::branding(),
                'seo' => Settings::seoForRoute($routeName),
                'fonts_link' => Style::fontsLink($style['inputs']),
                'decoration' => Settings::decoration(),
            ];
            if ($request) {
                self::$views ??= new \WeakMap();
                self::$views[$request] ??= [];
                self::$views[$request][$key] = $view;
            }

            return $view;
        } catch (\Throwable) {
            return null;
        }
    }
}
