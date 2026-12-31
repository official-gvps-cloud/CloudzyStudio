<?php

namespace Modules\Addons\CloudzyStudio\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\SitePageSeeds;
use Modules\Addons\CloudzyStudio\Support\SitePages;
use Modules\Addons\CloudzyStudio\Support\Takeover;
use Modules\Addons\CloudzyStudio\Support\Widgets;

/**
 * The Pages screen: individual public pages (`/about`, `/ssl`,
 * `/guides/mail-setup` and every `legal/<slug>` document) that an admin can
 * replace with a Cloudzy page document while every other visitor keeps the
 * shipped PNLCS page. "Import PNLCS default" turns the shipped content into
 * an unsaved draft; saving, resetting and restoring all snapshot the
 * outgoing state into the page's History first, so each action is
 * reversible.
 *
 * Same guards as the other Studio screens, applied by the routes file:
 * `web + admin.auth + admin.2fa + admin.permission:manage_settings`.
 */
class SitePageController
{
    /**
     * The list: every managed page with its publish state and History size.
     */
    public function index()
    {
        $published = SitePages::publishedAll();
        $pages = [];
        foreach (SitePages::all() as $entry) {
            $payload = $published[$entry['key']] ?? null;
            $pages[] = $entry + [
                'active' => $payload !== null && SitePages::isActive($payload),
                'updated_at' => is_array($payload) ? (string) ($payload['updated_at'] ?? '') : '',
                'title' => is_array($payload) ? (string) ($payload['title'] ?? '') : '',
                'revisions' => count(SitePages::revisions($entry['key'])),
            ];
        }

        return view('cloudzy-studio::admin.pages', [
            'pages' => $pages,
            'themeActive' => Takeover::active(),
        ]);
    }

    /**
     * The editor for one page. A page without a saved override starts from
     * an empty document; the list screen explains that the shipped page
     * keeps rendering until the first save.
     */
    public function edit(string $key)
    {
        $entry = SitePages::find($key);
        if ($entry === null) {
            abort(404);
        }
        $payload = SitePages::storedPayload($key);

        return view('cloudzy-studio::admin.site-page-editor', [
            'entry' => $entry,
            'payload' => $payload ?? ['title' => '', 'description' => '', 'document' => Page::empty()],
            'active' => $payload !== null && SitePages::isActive($payload),
            'revisions' => SitePages::revisions($key),
            'widgetRegistry' => Widgets::forBuilder(),
            'widgetDefaults' => array_map(static fn (string $type): array => Widgets::defaults($type), Widgets::types()),
            'layouts' => Page::LAYOUTS,
            'paddings' => Page::PADDING,
            'themeActive' => Takeover::active(),
        ]);
    }

    /**
     * Publish the posted payload. Validation errors come back structured so
     * the editor can print them; storage errors keep the page unchanged.
     */
    public function save(Request $request, string $key)
    {
        if (! SitePages::isValidKey($key)) {
            abort(404);
        }
        $data = $this->validatePayload($request);
        try {
            $payload = SitePages::save($key, [
                'title' => $data['title'] ?? '',
                'description' => $data['description'] ?? '',
                'document' => is_array($data['document'] ?? null) ? $data['document'] : [],
            ]);
        } catch (\LengthException $exception) {
            return $this->errorResponse($request, 'The page is too large to store. Shorten the content and try again.');
        } catch (\InvalidArgumentException $exception) {
            return $this->errorResponse($request, 'The page could not be stored: '.$exception->getMessage());
        } catch (\Throwable) {
            return $this->errorResponse($request, 'The page could not be stored; nothing was changed.');
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Page saved. The public page shows your content now.',
                'payload' => $payload,
                'updated_at' => date('c'),
            ]);
        }

        return back()->with('success', 'Page saved.');
    }

    /**
     * Drop the override so the shipped PNLCS page renders again. Reversible
     * through History, which keeps the dropped document.
     */
    public function reset(Request $request, string $key)
    {
        if (! SitePages::isValidKey($key)) {
            abort(404);
        }
        $data = $request->validate(['confirm' => ['required', 'accepted']]);
        try {
            SitePages::reset($key);
        } catch (\Throwable) {
            return $this->errorResponse($request, 'The page could not be reset; nothing was changed.');
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'The shipped PNLCS page is live again. Your content stays in History.',
            ]);
        }

        return back()->with('success', 'Page reset to the PNLCS default.');
    }

    /**
     * Render the posted (unsaved) payload inside the real public page
     * chrome — the core legal layout the shipped pages use — so Preview
     * shows exactly what publishing would look like. Admin-only by the
     * route group and post-only, so a draft never becomes a shareable URL.
     */
    public function preview(Request $request, string $key)
    {
        $entry = SitePages::find($key);
        if ($entry === null) {
            abort(404);
        }
        $data = $this->validatePayload($request);
        $payload = SitePages::sanitize([
            'title' => $data['title'] ?? '',
            'description' => $data['description'] ?? '',
            'document' => is_array($data['document'] ?? null) ? $data['document'] : [],
        ]);
        // Legal entries carry no translation keys (their own metadata is the
        // fallback), so translate only when a key exists.
        $defaultTitle = ($entry['title_key'] ?? '') !== '' ? __($entry['title_key']) : '';
        $defaultDescription = ($entry['description_key'] ?? '') !== '' ? __($entry['description_key']) : '';
        if (! is_string($defaultTitle)) {
            $defaultTitle = '';
        }
        if (! is_string($defaultDescription)) {
            $defaultDescription = '';
        }

        return response()
            ->view('cloudzy-studio::admin.site-page-preview', [
                'entry' => $entry,
                'czPayload' => $payload,
                // A legal entry has no translation key: its own label is the
                // natural title fallback instead of an empty page title.
                'czTitle' => $payload['title'] !== '' ? $payload['title'] : ($defaultTitle !== '' ? $defaultTitle : (string) $entry['label']),
                'czDescription' => $payload['description'] !== '' ? $payload['description'] : ($defaultDescription !== '' ? $defaultDescription : (string) ($entry['seed_description'] ?? '')),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Convert the shipped PNLCS content of this page into a page document
     * and return it as the editor's new UNSAVED draft. Importing never
     * writes storage or history: the admin reviews the seeded content and
     * saves it through the normal path, which snapshots the outgoing state.
     */
    public function import(string $key)
    {
        if (! SitePages::isValidKey($key)) {
            abort(404);
        }
        try {
            $seed = SitePageSeeds::import($key);
        } catch (\Throwable) {
            $seed = null;
        }
        if ($seed === null) {
            return response()->json([
                'success' => false,
                'message' => 'The shipped PNLCS content could not be imported on this page. Nothing was saved.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Shipped content imported as an unsaved draft. Review it, then use Save page.',
            'payload' => $seed,
        ]);
    }

    /**
     * History list for the editor popover.
     */
    public function revisions(string $key)
    {
        if (! SitePages::isValidKey($key)) {
            abort(404);
        }

        return response()->json([
            'success' => true,
            'items' => SitePages::revisions($key),
        ]);
    }

    /**
     * Bring one snapshot back as the live override.
     */
    public function restoreRevision(Request $request, string $key, string $id)
    {
        if (! SitePages::isValidKey($key)) {
            abort(404);
        }
        $request->validate(['confirm' => ['required', 'accepted']]);
        if (! preg_match('/^[a-f0-9]{12}$/', $id)) {
            abort(404);
        }
        try {
            $restored = SitePages::restoreRevision($key, $id);
        } catch (\InvalidArgumentException) {
            return response()->json(['success' => false, 'message' => 'That revision no longer exists.'], 404);
        } catch (\LengthException) {
            return response()->json(['success' => false, 'message' => 'That revision is too large to store.'], 422);
        } catch (\Throwable) {
            return response()->json(['success' => false, 'message' => 'The revision could not be restored; nothing was changed.'], 500);
        }

        return response()->json([
            'success' => true,
            'message' => $restored === null
                ? 'Restored. The shipped PNLCS page is live again.'
                : 'Revision restored. The public page shows it now.',
            'payload' => $restored,
            'items' => SitePages::revisions($key),
        ]);
    }

    public function deleteRevision(Request $request, string $key, string $id)
    {
        if (! SitePages::isValidKey($key)) {
            abort(404);
        }
        if (! preg_match('/^[a-f0-9]{12}$/', $id)) {
            abort(404);
        }
        if (! SitePages::deleteRevision($key, $id)) {
            return response()->json(['success' => false, 'message' => 'That revision no longer exists.'], 404);
        }

        return response()->json(['success' => true, 'items' => SitePages::revisions($key)]);
    }

    /**
     * The posted document must be an array of sections; every field-level
     * whitelisting happens in Page::sanitize, so unknown widget types and
     * props are dropped here rather than rejected.
     *
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        // The editor's save action posts JSON (document is an object), while
        // the Preview form posts the same payload as a hidden JSON field
        // (document is a string). Normalise the string form before the array
        // validation so both paths enter the same sanitiser.
        $rawDocument = $request->input('document');
        if (is_string($rawDocument)) {
            $decoded = json_decode($rawDocument, true, SitePages::MAX_IMPORT_DEPTH);
            if (is_array($decoded)) {
                $request->merge(['document' => $decoded]);
            }
        }

        return $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:300'],
            'document' => ['required', 'array'],
            'document.sections' => ['nullable', 'array', 'max:40'],
        ]);
    }

    private function errorResponse(Request $request, string $message)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        return back()->with('error', $message);
    }
}
