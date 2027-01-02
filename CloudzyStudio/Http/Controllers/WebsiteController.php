<?php

namespace Modules\Addons\CloudzyStudio\Http\Controllers;

use App\Models\Currency;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Modules\Addons\CloudzyStudio\Support\Branding;
use Modules\Addons\CloudzyStudio\Support\BuilderLibrary;
use Modules\Addons\CloudzyStudio\Support\Catalog;
use Modules\Addons\CloudzyStudio\Support\Draft;
use Modules\Addons\CloudzyStudio\Support\Media;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\PageTemplates;
use Modules\Addons\CloudzyStudio\Support\SectionPresets;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Takeover;
use Modules\Addons\CloudzyStudio\Support\Widgets;

/**
 * The Website tab: freeform homepage builder (sections → columns → widgets).
 * The document lives in addon_settings; when it is empty the theme falls
 * back to PNLCS's own HomepageSection loop.
 */
class WebsiteController
{
    public function index(Request $request)
    {
        $publishedPage = Settings::page();
        $page = $publishedPage;
        $loadedLibraryDraft = false;
        $draftToken = $request->query('draft');
        if (is_string($draftToken)) {
            $draftPage = Draft::get($draftToken);
            if ($draftPage !== null) {
                $page = $draftPage;
                $loadedLibraryDraft = true;
            }
        }

        $seeded = false;
        $repairedPlaceholders = false;
        if (! $loadedLibraryDraft && ! Page::isActive($page)) {
            $page = Page::seedFromHomepage();
            $seeded = Page::isActive($page);
        } elseif (! $loadedLibraryDraft && Page::isActive($page)) {
            $repairedPage = Page::repairImportedPlaceholders($page);
            $repairedPlaceholders = $repairedPage !== $page;
            $page = $repairedPage;
        }

        $sectionPresets = SectionPresets::all();
        foreach ($sectionPresets as $key => $preset) {
            $sectionPresets[$key]['preview'] = BuilderLibrary::previewSection($preset['section']);
        }
        foreach (BuilderLibrary::presets() as $key => $preset) {
            $sectionPresets[$key] = $preset + ['preview' => BuilderLibrary::previewSection($preset['section'])];
        }
        $pageTemplates = PageTemplates::all();
        foreach ($pageTemplates as $key => $template) {
            $pageTemplates[$key]['preview'] = BuilderLibrary::previewDocument($template['document']);
        }
        foreach (BuilderLibrary::templates() as $key => $template) {
            $pageTemplates[$key] = $template + ['preview' => BuilderLibrary::previewDocument($template['document'])];
        }

        return view('cloudzy-studio::admin.website', [
            'page' => $page,
            'publishedPage' => $publishedPage,
            'loadedLibraryDraft' => $loadedLibraryDraft,
            'draftToken' => $loadedLibraryDraft ? $draftToken : null,
            'seeded' => $seeded,
            'repairedPlaceholders' => $repairedPlaceholders,
            'widgets' => Page::widgets(),
            'layouts' => Page::LAYOUTS,
            'paddings' => Page::PADDING,
            'sectionPresets' => $sectionPresets,
            'sectionPresetGroups' => BuilderLibrary::grouped($sectionPresets, 'Classic sections'),
            'pageTemplates' => $pageTemplates,
            'pageTemplateGroups' => BuilderLibrary::grouped($pageTemplates, 'Classic templates'),
            'widgetRegistry' => Widgets::forBuilder(),
            'themeActive' => Takeover::active(),
        ]);
    }

    /**
     * Persist the whole page document in one POST.
     */
    public function save(Request $request)
    {
        $data = $request->validate([
            'document' => ['required', 'array'],
            'document.sections' => ['nullable', 'array', 'max:'.Page::MAX_SECTIONS],
        ], [
            'document.sections.max' => 'A homepage can contain at most '.Page::MAX_SECTIONS.' sections. Remove or combine sections before saving; your draft was not changed.',
        ]);

        $rawDocument = is_array($data['document'] ?? null) ? $data['document'] : [];
        $documentError = Page::editorValidationError($rawDocument);
        if ($documentError !== null) {
            return $this->editorErrorResponse($request, $documentError);
        }
        $document = Page::sanitize($rawDocument);
        try {
            Settings::savePage($document);
        } catch (\LengthException $exception) {
            // Parity with SitePageController::save: an oversized homepage
            // document is an actionable validation failure, not a 500.
            $message = $exception->getMessage() !== ''
                ? 'The homepage is too large to store: '.$exception->getMessage()
                : 'The homepage is too large to store. Remove sections and try again.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'document' => $document,
                'message' => 'Homepage saved.',
            ]);
        }

        return back()->with('success', 'Homepage saved.');
    }

    /**
     * Drop the freeform page so the theme uses PNLCS sections again.
     */
    public function reset(Request $request)
    {
        Settings::resetPage();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'document' => Page::empty(),
                'message' => 'Homepage reset to PNLCS sections.',
            ]);
        }

        return back()->with('success', 'Homepage reset to PNLCS sections.');
    }

    /**
     * Seed a draft from the current PNLCS homepage without saving it.
     */
    public function seed(Request $request)
    {
        $document = Page::seedFromHomepage();

        return response()->json([
            'success' => true,
            'document' => $document,
        ]);
    }

    /**
     * Store the builder's working document and return a preview token.
     * The canvas iframe loads preview/{token} to render exactly what the
     * document looks like right now, before Save publishes it.
     */
    public function draft(Request $request)
    {
        $data = $request->validate([
            'document' => ['required', 'array'],
            'document.sections' => ['nullable', 'array', 'max:'.Page::MAX_SECTIONS],
            'token' => ['nullable', 'string', 'size:24'],
        ], [
            'document.sections.max' => 'A homepage can contain at most '.Page::MAX_SECTIONS.' sections. Remove or combine sections before saving; your draft was not changed.',
        ]);

        $document = is_array($data['document'] ?? null) ? $data['document'] : [];
        $documentError = Page::editorValidationError($document);
        if ($documentError !== null) {
            return response()->json(['success' => false, 'message' => $documentError], 422);
        }

        $token = Draft::save(
            is_string($data['token'] ?? null) ? $data['token'] : null,
            $document
        );

        return response()->json([
            'success' => true,
            'token' => $token,
            'url' => route('cloudzy.admin.website.preview', ['token' => $token]),
        ]);
    }

    /**
     * Render the theme's real page document in edit mode for the canvas.
     * Only the admin who created the draft can read it (session-bound).
     */
    public function preview(Request $request, string $token)
    {
        if (! Takeover::active()) {
            abort(404);
        }
        $document = Draft::get($token);
        if ($document === null) {
            abort(404, 'This draft has expired.');
        }

        $products = collect();
        $domainPricing = collect();
        $apps = [];
        try {
            $products = Product::with('pricing', 'group', 'translations', 'terms')
                ->where('hidden', false)
                ->where('retired', false)
                ->orderBy('sort_order')
                ->get();
        } catch (\Throwable) {
        }
        $needsDockerApps = false;
        $needsDomainPricing = false;
        foreach (($document['sections'] ?? []) as $section) {
            foreach (($section['columns'] ?? []) as $column) {
                foreach (($column['widgets'] ?? []) as $widget) {
                    $needsDockerApps = $needsDockerApps || ($widget['type'] ?? '') === 'docker-apps';
                    $needsDomainPricing = $needsDomainPricing || ($widget['type'] ?? '') === 'domain-search';
                }
            }
        }
        if ($needsDockerApps) {
            $apps = Catalog::dockerApps();
        }
        if ($needsDomainPricing) {
            $domainPricing = Catalog::domainPricing();
        }
        $currency = null;
        try {
            $currency = Currency::getDefault();
        } catch (\Throwable) {
        }

        return response()->view('cloudzy-preview.website', [
            'czPage' => $document,
            'czEdit' => ! $request->boolean('readonly'),
            'czProducts' => $products,
            'czDomainPricing' => $domainPricing,
            'czApps' => $apps,
            'czCurrency' => $currency,
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Upload a bounded raster image for an image widget.
     */
    public function upload(Request $request)
    {
        $request->validate([
            'image' => ['bail', 'required', 'file', 'max:2048', 'image', 'mimes:png,jpg,jpeg,webp',
                'dimensions:max_width=4096,max_height=4096'],
        ]);

        $file = $request->file('image');
        try {
            $extension = Media::prepareUpload($file);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['image' => $exception->getMessage()]);
        }
        $directory = public_path(Branding::UPLOAD_DIR);
        File::ensureDirectoryExists($directory, 0755, true);

        $name = 'page-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4)).'.'.$extension;
        $file->move($directory, $name);
        $path = Branding::UPLOAD_DIR.'/'.$name;

        return response()->json([
            'success' => true,
            'src' => $path,
            'url' => Branding::assetUrl($path),
        ]);
    }

    /**
     * The media library: images already stored in the upload folder.
     */
    public function media()
    {
        return response()->json([
            'success' => true,
            'items' => Media::all(),
        ]);
    }

    public function deleteMedia(Request $request, string $name)
    {
        $data = $request->validate(['confirmed' => ['required', 'accepted']]);
        if (basename($name) !== $name || preg_match('/^[A-Za-z0-9_-][A-Za-z0-9._-]{0,119}$/', $name) !== 1) {
            abort(404);
        }

        $item = null;
        foreach (Media::all() as $candidate) {
            if ($candidate['name'] === $name) {
                $item = $candidate;
                break;
            }
        }
        if ($item === null) {
            abort(404);
        }
        if (Media::isReferenced($item['src'])) {
            return response()->json([
                'success' => false,
                'message' => 'This image is used by Studio content, branding or a draft in your session. Remove those references first. Other sessions and external references cannot be checked.',
            ], 409);
        }

        $directory = realpath(public_path(Branding::UPLOAD_DIR));
        $file = realpath(public_path($item['src']));
        if ($directory === false || $file === false
            || ! str_starts_with($file, $directory.DIRECTORY_SEPARATOR)
            || ! is_file($file)) {
            abort(404);
        }
        if (! @unlink($file)) {
            return response()->json(['success' => false, 'message' => 'The image could not be deleted.'], 500);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Saved-page snapshots for the History popover.
     */
    public function revisions()
    {
        return response()->json([
            'success' => true,
            'items' => array_map(static fn (array $row): array => [
                'id' => $row['id'],
                'at' => $row['at'],
                'label' => $row['label'],
            ], Settings::pageRevisions()),
        ]);
    }

    /**
     * Create a session-bound draft for a read-only revision preview.
     */
    public function previewRevision(string $id)
    {
        if (! Takeover::active()) {
            return response()->json(['success' => false, 'message' => 'Activate the Cloudzy theme to preview revisions.'], 409);
        }

        $row = Settings::pageRevision($id);
        if ($row === null) {
            return response()->json(['success' => false, 'message' => 'That revision no longer exists.'], 404);
        }

        $token = Draft::put($row['document']);

        return response()->json([
            'success' => true,
            'url' => route('cloudzy.admin.website.preview', ['token' => $token, 'readonly' => 1]),
        ]);
    }

    /**
     * Restore one saved snapshot as the current page.
     */
    public function restoreRevision(Request $request, string $id)
    {
        $row = Settings::pageRevision($id);
        if ($row === null) {
            return response()->json(['success' => false, 'message' => 'That revision no longer exists.'], 404);
        }
        $previousDocument = Settings::page();
        Settings::replacePage($row['document'], 'Saved before restore');

        return response()->json([
            'success' => true,
            'document' => Settings::page(),
            'previousDocument' => $previousDocument,
            'message' => 'Revision restored.',
        ]);
    }

    public function deleteRevision(string $id)
    {
        Settings::deletePageRevision($id);

        return response()->json(['success' => true, 'items' => Settings::pageRevisions()]);
    }

    private function editorErrorResponse(Request $request, string $message)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        return back()->with('error', $message);
    }
}
