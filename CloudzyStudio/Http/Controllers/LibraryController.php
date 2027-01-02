<?php

namespace Modules\Addons\CloudzyStudio\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Addons\CloudzyStudio\Support\Draft;
use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\Pages;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Takeover;

/**
 * The Library: saved styles (apply / duplicate / export / import), the full
 * config export and import, and the reset switch. Replaces the 1.0 Looks
 * and Tools screens.
 */
class LibraryController
{
    private const STAGED_IMPORT_TTL = 1200;

    private const MAX_STAGED_IMPORTS = 3;

    public function index()
    {
        $page = Settings::page();
        $publishedSections = [];
        foreach (($page['sections'] ?? []) as $index => $section) {
            $publishedSections[] = ['id' => $section['id'], 'label' => 'Published section '.($index + 1)];
        }

        return view('cloudzy-studio::admin.library', [
            'styles' => Settings::styles(),
            'pages' => Settings::pageLibrary(),
            'sections' => Settings::sectionLibrary(),
            'seoPages' => Pages::all(),
            'seoOverrides' => Settings::seoAll(),
            'publishedSections' => $publishedSections,
            'publishedPageActive' => Page::isActive($page),
            'diagnostics' => Settings::diagnostics(),
            'exportPreview' => json_encode(Settings::exportAll(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'themeActive' => Takeover::active(),
        ]);
    }

    public function saveSeo(Request $request)
    {
        $data = $request->validate([
            'page_key' => ['required', 'string', 'max:80'],
            'title' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:300'],
            'image' => ['nullable', 'string', 'max:500'],
        ]);

        if (! Settings::saveSeo($data['page_key'], [
            'title' => $data['title'] ?? '',
            'description' => $data['description'] ?? '',
            'image' => $data['image'] ?? '',
        ])) {
            return back()->with('error', 'That page SEO target is not available.');
        }

        return back()->with('success', 'Page SEO settings saved.');
    }

    public function save(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        Settings::saveStyleToLibrary($data['name']);

        return back()->with('success', 'Style "'.$data['name'].'" saved to the library.');
    }

    public function apply(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string']]);
        if (! Settings::applyStyleFromLibrary($data['name'])) {
            return back()->with('error', 'That style no longer exists.');
        }

        return redirect()->route('cloudzy.admin.overview')->with('success', 'Style "'.$data['name'].'" applied.');
    }

    /** Load a saved page into a session-bound, unpublished Website draft. */
    public function applyPage(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $document = Settings::pageFromLibrary($data['name']);
        if ($document === null) {
            return back()->with('error', 'That saved page no longer exists.');
        }

        $token = Draft::put($document);

        return redirect()->route('cloudzy.admin.website', ['draft' => $token])
            ->with('success', 'Saved page loaded as an unpublished draft. Save the homepage to publish it.');
    }

    public function savePage(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:60'],
            'source' => ['required', 'in:published'],
            'confirm_replace' => ['sometimes', 'accepted'],
        ]);
        $document = Settings::page();
        if (! Page::isActive($document)) {
            return back()->with('error', 'The published homepage is using the PNLCS core fallback; it cannot be saved as a Cloudzy page.');
        }
        if (array_key_exists($data['name'], Settings::pageLibrary()) && ! $request->boolean('confirm_replace')) {
            return back()->with('libraryCollision', ['kind' => 'page', 'name' => $data['name'], 'source' => $data['source']]);
        }
        try {
            Settings::savePageToLibrary($data['name'], $document);
        } catch (\Throwable) {
            return back()->with('error', 'The saved page could not be stored.');
        }

        return back()->with('success', 'Page "'.$data['name'].'" saved to the Library.');
    }

    public function saveSection(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:60'],
            'source' => ['required', 'in:published'],
            'section_id' => ['required', 'string', 'max:80'],
            'confirm_replace' => ['sometimes', 'accepted'],
        ]);
        $document = Settings::page();
        $section = null;
        foreach (($document['sections'] ?? []) as $candidate) {
            if (is_array($candidate) && ($candidate['id'] ?? null) === $data['section_id']) {
                $section = $candidate;
                break;
            }
        }
        if ($section === null) {
            return back()->with('error', 'That section is not available in the selected page state.');
        }
        if (array_key_exists($data['name'], Settings::sectionLibrary()) && ! $request->boolean('confirm_replace')) {
            return back()->with('libraryCollision', [
                'kind' => 'section', 'name' => $data['name'], 'source' => $data['source'], 'section_id' => $data['section_id'],
            ]);
        }
        try {
            Settings::saveSectionToLibrary($data['name'], $section);
        } catch (\Throwable) {
            return back()->with('error', 'The saved section could not be stored.');
        }

        return back()->with('success', 'Section "'.$data['name'].'" saved to the Library.');
    }

    public function loadSection(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $section = Settings::sectionFromLibrary($data['name']);
        if ($section === null) {
            return back()->with('error', 'That saved section no longer exists.');
        }

        $page = Settings::page();
        if (! Page::isActive($page)) {
            $page = Page::seedFromHomepage();
        }
        if (count($page['sections'] ?? []) >= 40) {
            return back()->with('error', 'The homepage already has the maximum of 40 sections. Remove a section before loading another.');
        }

        $section['id'] = 'lib-'.bin2hex(random_bytes(6));
        foreach (($section['columns'] ?? []) as &$column) {
            foreach (($column['widgets'] ?? []) as &$widget) {
                $widget['id'] = 'lib-w-'.bin2hex(random_bytes(6));
            }
            unset($widget);
        }
        unset($column);
        $page['sections'][] = $section;
        $token = Draft::put(Page::sanitize($page));

        return redirect()->route('cloudzy.admin.website', ['draft' => $token])
            ->with('success', 'Saved section added to an unpublished homepage draft. Save the homepage to publish it.');
    }

    public function deletePage(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        Settings::deletePageFromLibrary($data['name']);

        return back()->with('success', 'Saved page deleted.');
    }

    public function deleteSection(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        Settings::deleteSectionFromLibrary($data['name']);

        return back()->with('success', 'Saved section deleted.');
    }

    public function exportPage(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $document = Settings::pageFromLibrary($data['name']);
        if ($document === null) {
            return back()->with('error', 'That saved page no longer exists.');
        }
        $payload = [
            'schema' => 1, 'addon' => Settings::ADDON, 'kind' => 'cloudzy-page',
            'name' => $data['name'], 'exported_at' => date('c'), 'page' => Page::sanitize($document),
        ];

        return $this->downloadJson($payload, self::downloadFilename('cloudzy-page-', $data['name']));
    }

    public function exportSection(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $section = Settings::sectionFromLibrary($data['name']);
        if ($section === null) {
            return back()->with('error', 'That saved section no longer exists.');
        }
        $payload = [
            'schema' => 1, 'addon' => Settings::ADDON, 'kind' => 'cloudzy-section',
            'name' => $data['name'], 'exported_at' => date('c'), 'section' => $section,
        ];

        return $this->downloadJson($payload, self::downloadFilename('cloudzy-section-', $data['name']));
    }

    public function importPage(Request $request)
    {
        $payload = $this->decodeImport($request);
        if ($payload === null || ! Settings::isValidPageExport($payload)) {
            return back()->with('error', 'That file is not a valid versioned Cloudzy page export or exceeds the import limit.');
        }

        return $this->storeAssetImport($payload, 'page', false);
    }

    public function importSection(Request $request)
    {
        $payload = $this->decodeImport($request);
        if ($payload === null || ! Settings::isValidSectionExport($payload)) {
            return back()->with('error', 'That file is not a valid versioned Cloudzy section export or exceeds the import limit.');
        }

        return $this->storeAssetImport($payload, 'section', false);
    }

    public function confirmAssetImport(Request $request, string $kind)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:24', 'regex:/^[a-f0-9]{24}$/'],
            'confirm_replace' => ['required', 'accepted'],
        ]);
        $payload = $this->takeStagedImport($kind, $data['token']);
        if ($payload === null) {
            return back()->with('error', 'That import confirmation has expired or is no longer valid.');
        }
        if ($kind === 'page' && Settings::isValidPageExport($payload)) {
            return $this->storeAssetImport($payload, 'page', true);
        }
        if ($kind === 'section' && Settings::isValidSectionExport($payload)) {
            return $this->storeAssetImport($payload, 'section', true);
        }
        if ($kind === 'full' && Settings::isValidFullExport($payload)) {
            try {
                if (! Settings::importAll($payload)) {
                    return back()->with('error', 'That file is not a valid full Cloudzy Studio configuration export.');
                }
            } catch (\DomainException $exception) {
                return back()->with('error', $exception->getMessage());
            } catch (\Throwable) {
                return back()->with('error', 'The configuration import could not be saved; no settings were changed.');
            }

            return redirect()->route('cloudzy.admin.library')->with('success', 'Configuration imported.');
        }

        return back()->with('error', 'That import confirmation is no longer valid.');
    }

    private function storeAssetImport(array $payload, string $kind, bool $confirmed)
    {
        $name = trim($payload['name']);
        $library = $kind === 'page' ? Settings::pageLibrary() : Settings::sectionLibrary();
        if (array_key_exists($name, $library) && ! $confirmed) {
            $token = $this->stageImport($kind, $payload);
            if ($token === null) {
                return back()->with('error', 'The imported item could not be staged for confirmation.');
            }

            return response()->view('cloudzy-studio::admin.library-import-confirm', [
                'kind' => $kind,
                'name' => $name,
                'token' => $token,
            ]);
        }
        try {
            if ($kind === 'page') {
                Settings::savePageToLibrary($name, $payload['page']);
            } else {
                Settings::saveSectionToLibrary($name, $payload['section']);
            }
        } catch (\Throwable) {
            return back()->with('error', 'The imported item could not be saved.');
        }

        return redirect()->route('cloudzy.admin.library')->with('success', ucfirst($kind).' "'.$name.'" imported.');
    }

    /**
     * Park a validated payload on disk for the confirm form. The session only
     * carries token metadata: full exports can be up to 8 MiB, far too large
     * for a session row.
     */
    private function stageImport(string $kind, array $payload): ?string
    {
        $pending = $this->pruneStagedImports($this->stagedImports());
        $this->pruneStagedImportDirectory();
        $token = bin2hex(random_bytes(12));
        if (! $this->writeStagedImport($token, $payload)) {
            session(['cloudzy_studio.library_imports' => $pending]);

            return null;
        }
        $pending[$token] = ['kind' => $kind, 'at' => microtime(true)];
        if (count($pending) > self::MAX_STAGED_IMPORTS) {
            // Newest first; fractional timestamps keep rapid same-second
            // stages ordered so the oldest confirmation is evicted.
            uasort($pending, static fn (array $a, array $b): int => ((float) ($b['at'] ?? 0)) <=> ((float) ($a['at'] ?? 0)));
            foreach (array_keys(array_slice($pending, self::MAX_STAGED_IMPORTS, null, true)) as $dropped) {
                $this->deleteStagedImport((string) $dropped);
            }
            $pending = array_slice($pending, 0, self::MAX_STAGED_IMPORTS, true);
        }
        session(['cloudzy_studio.library_imports' => $pending]);

        return $token;
    }

    /**
     * Read and validate a staged import before consuming it, so a wrong-kind
     * request cannot invalidate another pending confirmation.
     */
    private function takeStagedImport(string $kind, string $token): ?array
    {
        if (! preg_match('/^[a-f0-9]{24}$/', $token)) {
            return null;
        }
        $pending = $this->stagedImports();
        $entry = $pending[$token] ?? null;
        if (! is_array($entry) || ($entry['kind'] ?? null) !== $kind) {
            return null;
        }
        $expired = (float) ($entry['at'] ?? 0) < time() - self::STAGED_IMPORT_TTL;
        $payload = $expired ? null : $this->readStagedImport($token);
        if ($payload === null) {
            unset($pending[$token]);
            session(['cloudzy_studio.library_imports' => $pending]);
            $this->deleteStagedImport($token);

            return null;
        }
        unset($pending[$token]);
        session(['cloudzy_studio.library_imports' => $pending]);
        $this->deleteStagedImport($token);

        return $payload;
    }

    /** @return array<string, mixed> */
    private function stagedImports(): array
    {
        $pending = session('cloudzy_studio.library_imports', []);

        return is_array($pending) ? $pending : [];
    }

    /**
     * @param  array<string, mixed>  $pending
     * @return array<string, mixed>
     */
    private function pruneStagedImports(array $pending): array
    {
        $cutoff = time() - self::STAGED_IMPORT_TTL;
        foreach ($pending as $token => $entry) {
            if (! is_array($entry) || (float) ($entry['at'] ?? 0) < $cutoff) {
                unset($pending[$token]);
                $this->deleteStagedImport((string) $token);
            }
        }

        return $pending;
    }

    private function pruneStagedImportDirectory(): void
    {
        $directory = storage_path('app/cloudzy-studio/imports');
        if (! is_dir($directory)) {
            return;
        }
        $cutoff = time() - self::STAGED_IMPORT_TTL;
        foreach (glob($directory.DIRECTORY_SEPARATOR.'*.json') ?: [] as $file) {
            if (is_file($file) && @filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }

    private function stagedImportPath(string $token): ?string
    {
        if (! preg_match('/^[a-f0-9]{24}$/', $token)) {
            return null;
        }

        return storage_path('app/cloudzy-studio/imports/'.$token.'.json');
    }

    private function writeStagedImport(string $token, array $payload): bool
    {
        $path = $this->stagedImportPath($token);
        if ($path === null) {
            return false;
        }
        $directory = dirname($path);
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            return false;
        }
        try {
            $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR, Settings::MAX_IMPORT_DEPTH);
        } catch (\JsonException) {
            return false;
        }
        if (strlen($json) > Settings::MAX_IMPORT_BYTES) {
            return false;
        }
        $written = @file_put_contents($path, $json, LOCK_EX);
        if ($written !== strlen($json)) {
            @unlink($path);

            return false;
        }
        @chmod($path, 0600);

        return true;
    }

    private function readStagedImport(string $token): ?array
    {
        $path = $this->stagedImportPath($token);
        if ($path === null || ! is_file($path)) {
            return null;
        }
        $size = @filesize($path);
        if (! is_int($size) || $size > Settings::MAX_IMPORT_BYTES) {
            return null;
        }
        $json = @file_get_contents($path);
        if (! is_string($json) || strlen($json) > Settings::MAX_IMPORT_BYTES) {
            return null;
        }
        try {
            $decoded = json_decode($json, true, Settings::MAX_IMPORT_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    private function deleteStagedImport(string $token): void
    {
        $path = $this->stagedImportPath($token);
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Build a safe download filename from a saved style/page/section name.
     * The name is short free text, so keep only a conservative filename
     * alphabet: quotes, semicolons, path separators and CR/LF never reach
     * the Content-Disposition header.
     */
    public static function downloadFilename(string $prefix, string $name): string
    {
        $slug = str_replace(' ', '-', strtolower($name));
        $slug = preg_replace('/[^a-z0-9._-]/', '-', $slug) ?? '';
        $slug = trim($slug, '.-');
        if ($slug === '') {
            $slug = 'export';
        }

        return $prefix.$slug.'.json';
    }

    private function downloadJson(array $payload, string $filename)
    {
        $filename = preg_replace('/[^a-zA-Z0-9._-]/', '-', basename($filename)) ?: 'cloudzy-export.json';

        return response()->json($payload, 200, ['Content-Disposition' => 'attachment; filename='.$filename]);
    }

    public function delete(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string']]);
        Settings::deleteStyleFromLibrary($data['name']);

        return back()->with('success', 'Style deleted.');
    }

    public function exportStyle(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string']]);
        $payload = Settings::exportStyle($data['name']);
        if ($payload === null) {
            return back()->with('error', 'That style no longer exists.');
        }

        return $this->downloadJson($payload, self::downloadFilename('cloudzy-style-', $data['name']));
    }

    public function importStyle(Request $request)
    {
        $payload = $this->decodeImport($request);
        if ($payload === null) {
            return back()->with('error', 'The JSON is unreadable or exceeds the 8 MiB import limit.');
        }
        try {
            if (! Settings::importStyle((string) ($payload['name'] ?? ''), $payload)) {
                return back()->with('error', 'That file is not a valid Cloudzy style export or exceeds its 1 MiB limit.');
            }
        } catch (\Throwable) {
            return back()->with('error', 'The style import could not be saved; no settings were changed.');
        }

        return back()->with('success', 'Style imported into the library.');
    }

    public function exportAll()
    {
        $payload = Settings::exportAll();

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename=cloudzy-studio-export-'.date('Y-m-d').'.json',
        ]);
    }

    public function importAll(Request $request)
    {
        $payload = $this->decodeImport($request);
        if ($payload === null) {
            return back()->with('error', 'The JSON is unreadable or exceeds the 8 MiB import limit.');
        }
        if (! Settings::isValidFullExport($payload)) {
            return back()->with('error', 'That file is not a valid full Cloudzy Studio configuration export.');
        }
        if ($this->fullImportHasCollisions($payload)) {
            $token = $this->stageImport('full', $payload);
            if ($token === null) {
                return back()->with('error', 'The configuration import could not be staged for confirmation.');
            }

            return response()->view('cloudzy-studio::admin.library-import-confirm', [
                'kind' => 'full',
                'name' => 'full configuration',
                'token' => $token,
            ]);
        }
        try {
            if (! Settings::importAll($payload)) {
                return back()->with('error', 'That file is not a valid full Cloudzy Studio configuration export.');
            }
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (\Throwable) {
            return back()->with('error', 'The configuration import could not be saved; no settings were changed.');
        }

        return back()->with('success', 'Configuration imported.');
    }

    private function fullImportHasCollisions(array $payload): bool
    {
        $pageNames = array_intersect(array_keys(Settings::pageLibrary()), array_keys($payload['page_library'] ?? []));
        $sectionNames = array_intersect(array_keys(Settings::sectionLibrary()), array_keys($payload['section_library'] ?? []));

        return $pageNames !== [] || $sectionNames !== []
            || (isset($payload['page']) && Page::isActive(Settings::page()));
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['confirm' => ['required', 'string', 'in:RESET']]);
        Settings::resetAll();

        return redirect()->route('cloudzy.admin.overview')->with('success', 'All Cloudzy Studio settings were reset.');
    }

    /**
     * Accept an uploaded file or a pasted JSON string.
     */
    private function decodeImport(Request $request): ?array
    {
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            if ($file->getSize() > Settings::MAX_IMPORT_BYTES) {
                return null;
            }
            $content = $file->getContent();
        } else {
            $content = (string) $request->input('json', '');
        }
        return $this->decodeJsonString($content);
    }

    private function decodeJsonString(string $content): ?array
    {
        if (strlen($content) > Settings::MAX_IMPORT_BYTES || trim($content) === '') {
            return null;
        }
        $decoded = json_decode($content, true, Settings::MAX_IMPORT_DEPTH);

        return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : null;
    }
}
