<?php

namespace Modules\Addons\CloudzyStudio\Http\Controllers;

use App\Services\ThemeManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Modules\Addons\CloudzyStudio\Support\Takeover;

/**
 * The Theme tab: what Setup → Appearance → Themes used to do (list installed
 * themes, activate one, upload a theme ZIP, delete one, download one).
 *
 * It calls the same ThemeManager methods the core SettingController calls,
 * so activation still swaps the theme's colours, the full-admin check on
 * upload is the core's own, and the takeover ends the moment another theme
 * is activated (Takeover::active() reads the same setting).
 */
class ThemeController
{
    public function index(ThemeManager $themeManager)
    {
        return view('cloudzy-studio::admin.theme', [
            'themes' => $themeManager->getInstalled(),
            'activeSlug' => $themeManager->getActiveSlug(),
            'themeActive' => Takeover::active(),
            'fullAdmin' => (bool) auth('admin')->user()?->role?->is_full_admin,
        ]);
    }

    public function activate(Request $request, ThemeManager $themeManager)
    {
        $request->validate(['slug' => ['required', 'string', 'max:50']]);

        if ($themeManager->activate($request->input('slug'))) {
            return back()->with('success', 'Theme activated.');
        }

        return back()->with('error', 'Theme not found or invalid.');
    }

    /**
     * Uploading a theme is installing Blade code, so it keeps core's rule:
     * only a full administrator may do it.
     */
    public function install(Request $request, ThemeManager $themeManager)
    {
        if (! auth('admin')->user()?->role?->is_full_admin) {
            abort(403, 'Installing a theme requires a full administrator account.');
        }

        $request->validate(['theme_zip' => ['required', 'file', 'mimes:zip', 'max:20480']]);

        $result = $themeManager->install($request->file('theme_zip'));

        return $result['success']
            ? back()->with('success', 'Theme installed: '.($result['name'] ?? $result['slug'] ?? ''))
            : back()->with('error', $result['message'] ?? 'Theme install failed.');
    }

    public function delete(Request $request, ThemeManager $themeManager)
    {
        if (! auth('admin')->user()?->role?->is_full_admin) {
            abort(403, 'Deleting a theme requires a full administrator account.');
        }

        $request->validate([
            'slug' => ['required', 'string', 'max:50'],
            'confirm_delete' => ['required', 'accepted'],
        ]);

        $result = $themeManager->delete($request->input('slug'));

        return $result['success']
            ? back()->with('success', 'Theme deleted.')
            : back()->with('error', $result['message'] ?? 'Theme could not be deleted.');
    }

    /**
     * Stream a ZIP of an installed theme, the same archive the core
     * download route produced.
     */
    public function download(string $slug, ThemeManager $themeManager)
    {
        $themes = $themeManager->getInstalled();
        if (! isset($themes[$slug])) {
            return back()->with('error', 'Theme not found.');
        }

        $themePath = base_path('themes/'.$slug);
        $zipName = $slug.'-v'.($themes[$slug]->version ?? '1.0.0').'.zip';
        $directory = storage_path('app/private/cloudzy-downloads');
        File::ensureDirectoryExists($directory, 0700, true);
        $tmpZip = tempnam($directory, 'theme-');
        if ($tmpZip === false) {
            return back()->with('error', 'Could not create the theme archive.');
        }

        try {
            // tempnam may fall back to the system temp directory.
            if (realpath(dirname($tmpZip)) !== realpath($directory)) {
                return back()->with('error', 'Could not create the theme archive.');
            }

            $zip = new \ZipArchive();
            if ($zip->open($tmpZip, \ZipArchive::OVERWRITE) !== true) {
                return back()->with('error', 'Could not create the theme archive.');
            }

            try {
                $files = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($themePath, \RecursiveDirectoryIterator::SKIP_DOTS)
                );
                foreach ($files as $file) {
                    if ($file->isLink() || ! $file->isFile()) {
                        continue;
                    }
                    $path = $file->getPathname();
                    $entry = $slug.'/'.str_replace('\\', '/', substr($path, strlen($themePath) + 1));
                    if (! $zip->addFile($path, $entry)) {
                        return back()->with('error', 'Could not add a file to the theme archive.');
                    }
                }
            } finally {
                $closed = $zip->close();
            }

            if (! $closed || ! is_file($tmpZip) || ! chmod($tmpZip, 0600)) {
                return back()->with('error', 'Could not finalize the theme archive.');
            }

            $response = response()->download($tmpZip, $zipName)->deleteFileAfterSend(true);

            return $response;
        } finally {
            if (! isset($response) && is_file($tmpZip)) {
                unlink($tmpZip);
            }
        }
    }
}
