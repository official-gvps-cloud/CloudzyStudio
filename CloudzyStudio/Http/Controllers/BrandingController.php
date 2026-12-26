<?php

namespace Modules\Addons\CloudzyStudio\Http\Controllers;

use App\Models\Setting;
use App\Services\ThemeService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Modules\Addons\CloudzyStudio\Support\Branding;
use Modules\Addons\CloudzyStudio\Support\Catalog;
use Modules\Addons\CloudzyStudio\Support\Media;
use Modules\Addons\CloudzyStudio\Support\Settings;

/**
 * The Brand tab: Studio's own identity fields (name, mark, tagline, logo)
 * plus the PNLCS white-label settings, site logo and favicon that used to
 * live on Setup → Appearance.
 *
 * The PNLCS fields write the same core Setting keys the Appearance screen
 * wrote, so the admin bar, emails, invoices and the setup checklist keep
 * reading them without any core change.
 */
class BrandingController
{
    public function index()
    {
        $branding = Settings::branding();

        return view('cloudzy-studio::admin.brand', [
            'branding' => $branding,
            'defaultName' => company_name(),
            'navPromo' => Settings::navPromo(),
            'footerSettings' => Settings::footer(),
            'paymentOptions' => Catalog::paymentOptions(),
            'whitelabel' => [
                'company_name' => (string) Setting::get('whitelabel_company_name', ''),
                'company_url' => (string) Setting::get('whitelabel_company_url', ''),
                'support_email' => (string) Setting::get('whitelabel_support_email', ''),
                'copyright' => (string) Setting::get('whitelabel_copyright', ''),
                'remove_branding' => (string) Setting::get('whitelabel_remove_branding', '0') === '1',
            ],
            'logoPath' => (string) Setting::get('custom_logo_path', ''),
            'faviconPath' => (string) Setting::get('custom_favicon_path', ''),
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'mark' => ['nullable', 'string', 'max:2'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'logo' => ['nullable', 'file', 'max:2048', 'mimes:png,jpg,jpeg,webp'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $current = Settings::branding();
        $logo = $current['logo'];

        if ($request->boolean('remove_logo')) {
            $this->deleteUpload($logo);
            $logo = '';
        }
        if ($request->hasFile('logo')) {
            $logo = $this->store($request->file('logo'), $logo);
        }

        Settings::saveBranding([
            'name' => (string) $request->input('name', ''),
            'mark' => (string) $request->input('mark', ''),
            'tagline' => (string) $request->input('tagline', ''),
            'logo' => $logo,
        ]);

        return back()->with('success', 'Branding saved. The client portal picks it up on the next page load.');
    }

    /**
     * The Hosting mega-menu promotion card (text, button label/URL, on/off).
     * Stored as cloudzy_studio.nav_promo and read by the theme's navigation
     * override. Empty text or label hides the card on the homepage.
     */
    public function updateNavPromo(Request $request)
    {
        $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'text' => ['nullable', 'string', 'max:160'],
            'button_label' => ['nullable', 'string', 'max:60'],
            'button_url' => ['nullable', 'string', 'max:500'],
        ]);

        Settings::saveNavPromo([
            'enabled' => $request->boolean('enabled'),
            'text' => (string) $request->input('text', ''),
            'button_label' => (string) $request->input('button_label', ''),
            'button_url' => (string) $request->input('button_url', ''),
        ]);

        return back()->with('success', 'Hosting menu promotion saved.');
    }

    /**
     * Footer manager: override-only contact/description/copyright text plus
     * column/element visibility toggles. Empty text fields fall through to
     * homepage footer content, white-label settings and core defaults.
     */
    public function updateFooter(Request $request)
    {
        $request->validate([
            'description' => ['nullable', 'string', 'max:400'],
            'email' => ['nullable', 'string', 'max:160'],
            'support_email' => ['nullable', 'string', 'max:160'],
            'website' => ['nullable', 'string', 'max:160'],
            'url' => ['nullable', 'string', 'max:500'],
            'copyright' => ['nullable', 'string', 'max:200'],
            'show_domains' => ['nullable', 'boolean'],
            'show_hosting' => ['nullable', 'boolean'],
            'show_support' => ['nullable', 'boolean'],
            'show_github' => ['nullable', 'boolean'],
            'show_payments' => ['nullable', 'boolean'],
            'payments' => ['nullable', 'array'],
            'payments.*' => ['string', 'max:40'],
        ]);

        Settings::saveFooter([
            'description' => (string) $request->input('description', ''),
            'email' => (string) $request->input('email', ''),
            'support_email' => (string) $request->input('support_email', ''),
            'website' => (string) $request->input('website', ''),
            'url' => (string) $request->input('url', ''),
            'copyright' => (string) $request->input('copyright', ''),
            'show_domains' => $request->boolean('show_domains'),
            'show_hosting' => $request->boolean('show_hosting'),
            'show_support' => $request->boolean('show_support'),
            'show_github' => $request->boolean('show_github'),
            'show_payments' => $request->boolean('show_payments'),
            // An unticked group posts no key; treat that as an explicit empty
            // selection (the footer then shows no badges while the toggle is on).
            'payments' => $request->input('payments', []),
        ]);

        return back()->with('success', 'Footer settings saved.');
    }

    /**
     * PNLCS white-label fields (the former Appearance → White-label tab).
     */
    public function updateWhitelabel(Request $request)
    {
        $request->validate([
            'company_name' => ['nullable', 'string', 'max:100'],
            'company_url' => ['nullable', 'url', 'max:255'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'copyright' => ['nullable', 'string', 'max:200'],
            'remove_branding' => ['nullable', 'boolean'],
        ]);

        Setting::set('whitelabel_company_name', (string) $request->input('company_name', ''), 'whitelabel');
        Setting::set('whitelabel_company_url', (string) $request->input('company_url', ''), 'whitelabel');
        Setting::set('whitelabel_support_email', (string) $request->input('support_email', ''), 'whitelabel');
        Setting::set('whitelabel_copyright', (string) $request->input('copyright', ''), 'whitelabel');
        Setting::set('whitelabel_remove_branding', $request->boolean('remove_branding') ? '1' : '0', 'whitelabel');

        ThemeService::clearCache();

        return back()->with('success', 'White-label settings saved.');
    }

    /**
     * The site logo and favicon (the former Appearance → Themes cards).
     * Mirrors SettingController::uploadLogo()/uploadFavicon()/removeLogo()/
     * removeFavicon() in core: same validation, same public/branding folder,
     * same Setting keys.
     */
    public function updateAssets(Request $request)
    {
        $request->validate([
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico', 'max:512'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_favicon' => ['nullable', 'boolean'],
        ]);

        $directory = public_path('branding');

        if ($request->boolean('remove_logo')) {
            $this->deleteCoreFile((string) Setting::get('custom_logo_path', ''));
            Setting::set('custom_logo_path', '', 'appearance');
        }
        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            try {
                $extension = Media::prepareUpload($file);
            } catch (\RuntimeException $exception) {
                throw ValidationException::withMessages(['logo' => $exception->getMessage()]);
            }
            File::ensureDirectoryExists($directory, 0755, true);
            $filename = 'logo_'.time().'.'.$extension;
            $file->move($directory, $filename);
            Setting::set('custom_logo_path', '/branding/'.$filename, 'appearance');
        }

        if ($request->boolean('remove_favicon')) {
            $this->deleteCoreFile((string) Setting::get('custom_favicon_path', ''));
            Setting::set('custom_favicon_path', '', 'appearance');
        }
        if ($request->hasFile('favicon')) {
            File::ensureDirectoryExists($directory, 0755, true);
            $file = $request->file('favicon');
            $info = @getimagesize($file->getPathname());
            $isPng = is_array($info) && (int) ($info[2] ?? 0) === IMAGETYPE_PNG;
            if ($isPng) {
                try {
                    $extension = Media::prepareUpload($file);
                } catch (\RuntimeException $exception) {
                    throw ValidationException::withMessages(['favicon' => $exception->getMessage()]);
                }
                $filename = 'favicon_'.time().'.'.$extension;
                $file->move($directory, $filename);
            } else {
                $filename = 'favicon_'.time().'.'.$file->guessExtension();
                $file->move($directory, $filename);
            }
            Setting::set('custom_favicon_path', '/branding/'.$filename, 'appearance');
        }

        ThemeService::clearCache();

        return back()->with('success', 'Site logo and favicon saved.');
    }

    private function store(UploadedFile $file, string $old): string
    {
        try {
            $extension = Media::prepareUpload($file);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['logo' => $exception->getMessage()]);
        }
        $directory = public_path(Branding::UPLOAD_DIR);
        File::ensureDirectoryExists($directory, 0755, true);

        $name = 'brand-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4)).'.'.$extension;
        $file->move($directory, $name);
        $this->deleteUpload($old);

        return Branding::UPLOAD_DIR.'/'.$name;
    }

    private function deleteUpload(string $path): void
    {
        if ($path === '' || preg_match('#^https?://#i', $path) === 1) {
            return;
        }
        $path = Branding::safeStoredPath($path);
        if ($path === '' || Media::isReferenced($path, false)) {
            return;
        }
        $full = public_path($path);
        if (is_file($full)) {
            @unlink($full);
        }
    }

    /**
     * Delete a core /branding/... file. The stored path is always one this
     * addon or core wrote under public/branding; a path that escapes the
     * folder is refused rather than unlinked.
     */
    private function deleteCoreFile(string $path): void
    {
        $path = trim($path);
        if ($path === '' || ! str_starts_with($path, '/branding/')) {
            return;
        }
        $name = basename($path);
        $full = public_path('branding/'.$name);
        $realDir = realpath(public_path('branding'));
        $realFile = realpath($full);
        if ($realDir !== false && $realFile !== false && str_starts_with($realFile, $realDir.DIRECTORY_SEPARATOR) && is_file($realFile)) {
            @unlink($realFile);
        }
    }
}
