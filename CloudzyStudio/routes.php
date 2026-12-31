<?php

use Illuminate\Support\Facades\Route;
use Modules\Addons\CloudzyStudio\Http\Controllers\AssetController;
use Modules\Addons\CloudzyStudio\Http\Controllers\BrandingController;
use Modules\Addons\CloudzyStudio\Http\Controllers\EmailTemplatesController;
use Modules\Addons\CloudzyStudio\Http\Controllers\LibraryController;
use Modules\Addons\CloudzyStudio\Http\Controllers\SitePageController;
use Modules\Addons\CloudzyStudio\Http\Controllers\StyleController;
use Modules\Addons\CloudzyStudio\Http\Controllers\ThemeController;
use Modules\Addons\CloudzyStudio\Http\Controllers\WebsiteController;

/*
 * Public assets: ordinary CSS/JS for the Studio screens. They carry no
 * data, so they do not need a signed-in admin to be fetched. Deliberately
 * outside the "web" group: a stateless route answers no session or XSRF
 * cookie, so the controller's public Cache-Control cannot be stored by a
 * shared cache together with a visitor's session cookie.
 */
Route::get('cloudzy-studio/assets/{asset}', AssetController::class)
    ->where('asset', AssetController::ROUTE_PATTERN)
    ->name('cloudzy.asset');

/*
 * Admin screens. The same guards the admin area uses: an authenticated staff
 * account, a completed 2FA challenge and the settings permission.
 *
 * The overview route keeps its 1.0 name (cloudzy.admin.overview) because
 * the addon menu entries point at it; it now shows the Style Builder.
 */
Route::middleware(['web', 'admin.auth', 'admin.2fa', 'admin.permission:manage_settings'])
    ->prefix('admin/cloudzy')
    ->name('cloudzy.admin.')
    ->group(function () {
        Route::get('/', [StyleController::class, 'index'])->name('overview');

        // Style Builder
        Route::post('style', [StyleController::class, 'save'])->name('style.save');
        Route::post('style/reset', [StyleController::class, 'reset'])->name('style.reset');
        Route::post('style/tokens', [StyleController::class, 'tokens'])->name('style.tokens');
        Route::post('style/preview-tokens', [StyleController::class, 'previewTokens'])->name('style.preview-tokens');
        Route::post('style/darkmode', [StyleController::class, 'darkMode'])->name('style.darkmode');
        // Config import/export: the Style screen's own configuration file,
        // guarded by the same group middleware as the save route above.
        Route::get('style/export', [StyleController::class, 'export'])->name('style.export');
        Route::post('style/import', [StyleController::class, 'import'])->name('style.import');
        Route::get('preview/{page}', [StyleController::class, 'preview'])->name('style.preview')->where('page', '[a-z]+');

        // Website (freeform homepage builder)
        Route::get('website', [WebsiteController::class, 'index'])->name('website');
        Route::post('website', [WebsiteController::class, 'save'])->name('website.save');
        Route::post('website/reset', [WebsiteController::class, 'reset'])->name('website.reset');
        Route::post('website/seed', [WebsiteController::class, 'seed'])->name('website.seed');
        Route::post('website/draft', [WebsiteController::class, 'draft'])->name('website.draft');
        Route::get('website/preview/{token}', [WebsiteController::class, 'preview'])->name('website.preview')->where('token', '[a-f0-9]{24}');
        Route::post('website/upload', [WebsiteController::class, 'upload'])->name('website.upload');
        Route::get('website/media', [WebsiteController::class, 'media'])->name('website.media');
        Route::post('website/media/{name}/delete', [WebsiteController::class, 'deleteMedia'])
            ->where('name', '[A-Za-z0-9_-][A-Za-z0-9._-]{0,119}')
            ->name('website.media.delete');
        Route::get('website/revisions', [WebsiteController::class, 'revisions'])->name('website.revisions');
        Route::post('website/revisions/{id}/preview', [WebsiteController::class, 'previewRevision'])->name('website.revisions.preview')->where('id', '[a-f0-9]{12}');
        Route::post('website/revisions/{id}/restore', [WebsiteController::class, 'restoreRevision'])->name('website.revisions.restore')->where('id', '[a-f0-9]{12}');
        Route::post('website/revisions/{id}/delete', [WebsiteController::class, 'deleteRevision'])->name('website.revisions.delete')->where('id', '[a-f0-9]{12}');

        Route::get('pages', [SitePageController::class, 'index'])->name('pages');
        // The key is a managed page: `about`, `ssl`, `mail-setup` or a
        // `legal/<slug>` document (SitePages::isValidKey 404s unknown ones),
        // so the pattern allows exactly one optional legal segment. Digits
        // are allowed because SitePages::legalEntries() accepts slugs matching
        // /^[a-z0-9-]{1,40}$/.
        Route::prefix('pages/{key}')->name('pages.')->where(['key' => '(?:legal/)?[a-z0-9-]+', 'id' => '[a-f0-9]{12}'])->group(function () {
            Route::get('/', [SitePageController::class, 'edit'])->name('edit');
            Route::post('/', [SitePageController::class, 'save'])->name('save');
            Route::post('reset', [SitePageController::class, 'reset'])->name('reset');
            Route::post('preview', [SitePageController::class, 'preview'])->name('preview');
            Route::post('import', [SitePageController::class, 'import'])->name('import');
            Route::get('revisions', [SitePageController::class, 'revisions'])->name('revisions');
            Route::post('revisions/{id}/restore', [SitePageController::class, 'restoreRevision'])->name('revisions.restore');
            Route::post('revisions/{id}/delete', [SitePageController::class, 'deleteRevision'])->name('revisions.delete');
        });

        Route::middleware('admin.permission:manage_email_templates')->where(['template' => '[0-9]+'])->group(function () {
            Route::get('emails', [EmailTemplatesController::class, 'index'])->name('emails');
            Route::post('emails/{template}', [EmailTemplatesController::class, 'save'])->name('emails.save');
            Route::post('emails/{template}/reset', [EmailTemplatesController::class, 'reset'])->name('emails.reset');
            Route::get('emails/{template}/preview', [EmailTemplatesController::class, 'preview'])->name('emails.preview');
            Route::post('emails/{template}/preview', [EmailTemplatesController::class, 'previewDraft'])->name('emails.preview-draft');
            // Per-template History: list snapshots, restore one through the
            // normal save semantics (same guards as every other email route).
            Route::get('emails/{template}/history', [EmailTemplatesController::class, 'history'])->name('emails.history');
            Route::post('emails/{template}/history/{id}/restore', [EmailTemplatesController::class, 'restoreHistory'])
                ->where('id', '[a-f0-9]{12}')
                ->name('emails.history.restore');
        });

        // Brand — Studio identity plus the PNLCS white-label, logo and favicon
        // that used to live on Setup → Appearance.
        Route::get('brand', [BrandingController::class, 'index'])->name('brand');
        Route::post('brand', [BrandingController::class, 'update'])->name('brand.update');
        Route::post('brand/nav-promo', [BrandingController::class, 'updateNavPromo'])->name('brand.nav-promo');
        Route::post('brand/footer', [BrandingController::class, 'updateFooter'])->name('brand.footer');
        Route::post('brand/whitelabel', [BrandingController::class, 'updateWhitelabel'])->name('brand.whitelabel');
        Route::post('brand/assets', [BrandingController::class, 'updateAssets'])->name('brand.assets');

        // Theme — replaces Setup → Appearance → Themes while Cloudzy is active.
        Route::get('theme', [ThemeController::class, 'index'])->name('theme');
        Route::post('theme/activate', [ThemeController::class, 'activate'])->name('theme.activate');
        Route::post('theme/install', [ThemeController::class, 'install'])->name('theme.install');
        Route::post('theme/delete', [ThemeController::class, 'delete'])->name('theme.delete');
        Route::get('theme/{slug}/download', [ThemeController::class, 'download'])->name('theme.download')->where('slug', '[a-z0-9_-]+');

        // Library
        Route::get('library', [LibraryController::class, 'index'])->name('library');
        Route::post('library/styles', [LibraryController::class, 'save'])->name('library.styles.save');
        Route::post('library/styles/apply', [LibraryController::class, 'apply'])->name('library.styles.apply');
        Route::post('library/seo', [LibraryController::class, 'saveSeo'])->name('library.seo.save');
        Route::post('library/pages/apply', [LibraryController::class, 'applyPage'])->name('library.pages.apply');
        Route::post('library/pages/save', [LibraryController::class, 'savePage'])->name('library.pages.save');
        Route::post('library/pages/delete', [LibraryController::class, 'deletePage'])->name('library.pages.delete');
        Route::get('library/pages/export', [LibraryController::class, 'exportPage'])->name('library.pages.export');
        Route::post('library/pages/import', [LibraryController::class, 'importPage'])->name('library.pages.import');
        Route::post('library/pages/import/confirm', [LibraryController::class, 'confirmAssetImport'])->defaults('kind', 'page')->name('library.pages.import.confirm');
        Route::post('library/sections/save', [LibraryController::class, 'saveSection'])->name('library.sections.save');
        Route::post('library/sections/load', [LibraryController::class, 'loadSection'])->name('library.sections.load');
        Route::post('library/sections/delete', [LibraryController::class, 'deleteSection'])->name('library.sections.delete');
        Route::get('library/sections/export', [LibraryController::class, 'exportSection'])->name('library.sections.export');
        Route::post('library/sections/import', [LibraryController::class, 'importSection'])->name('library.sections.import');
        Route::post('library/sections/import/confirm', [LibraryController::class, 'confirmAssetImport'])->defaults('kind', 'section')->name('library.sections.import.confirm');
        Route::post('library/import/confirm', [LibraryController::class, 'confirmAssetImport'])->defaults('kind', 'full')->name('library.import.confirm');
        Route::post('library/styles/delete', [LibraryController::class, 'delete'])->name('library.styles.delete');
        Route::post('library/styles/import', [LibraryController::class, 'importStyle'])->name('library.styles.import');
        Route::get('library/styles/export', [LibraryController::class, 'exportStyle'])->name('library.styles.export');
        Route::get('library/export', [LibraryController::class, 'exportAll'])->name('library.export');
        Route::post('library/import', [LibraryController::class, 'importAll'])->name('library.import');
        Route::post('library/reset', [LibraryController::class, 'reset'])->name('library.reset');
    });
