<?php

namespace Modules\Addons\CloudzyStudio\Support;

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
    /**
     * @param  string|null  $routeName  the current route name, for SEO
     * @return array{tokens: array{light: array<string, string>, dark: array<string, string>}, layout: array{navigation: string, side: string, mode: string, rail: bool, density: string, condensed: bool, sticky: bool, footer: string, boxed: bool}, branding: array{name: string, mark: string, tagline: string, logo: string, logo_url: string}, seo: array{title: string, description: string, image: string}|null, fonts_link: string, decoration: string}|null
     */
    public static function viewModel(?string $routeName): ?array
    {
        static $memo = [];
        $key = $routeName ?? '';
        if (array_key_exists($key, $memo)) {
            return $memo[$key];
        }

        try {
            $style = Settings::style();
            $view = [
                'tokens' => $style['tokens'],
                'layout' => Settings::layout(),
                'branding' => Settings::branding(),
                'seo' => Settings::seoForRoute($routeName),
                'fonts_link' => Style::fontsLink($style['inputs']),
                'decoration' => Settings::decoration(),
            ];
        } catch (\Throwable) {
            return $memo[$key] = null;
        }

        return $memo[$key] = $view;
    }
}
