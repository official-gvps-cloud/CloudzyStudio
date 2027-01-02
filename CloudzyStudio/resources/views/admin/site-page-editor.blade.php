@extends('cloudzy-studio::admin.layout')

@section('studio')
@php $activeTab = 'pages'; @endphp

@php
    // The editor state travels to site-pages.js as JSON; the script renders
    // every field from the widget registry, so a loaded page and a freshly
    // added widget go through exactly the same code path. HEX_TAG escapes
    // keep a "</script>" inside stored text from ending this block early.
    // Printed RAW below: script elements are raw text, the browser does not
    // decode &quot; entities inside them, so {{ }} would make JSON.parse fail.
    $spState = [
        'title' => (string) ($payload['title'] ?? ''),
        'description' => (string) ($payload['description'] ?? ''),
        'document' => is_array($payload['document'] ?? null) ? $payload['document'] : ['schema' => 1, 'sections' => []],
    ];
    $spStateJson = json_encode($spState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    $spVersion = \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION;
@endphp

<link rel="stylesheet" href="{{ route('cloudzy.asset', ['asset' => 'site-pages.css']) }}?v={{ $spVersion }}">

<div class="czsp-editor"
     data-sp-editor
     data-sp-key="{{ $entry['key'] }}"
     data-sp-save-url="{{ route('cloudzy.admin.pages.save', ['key' => $entry['key']]) }}"
     data-sp-reset-url="{{ route('cloudzy.admin.pages.reset', ['key' => $entry['key']]) }}"
     data-sp-preview-url="{{ route('cloudzy.admin.pages.preview', ['key' => $entry['key']]) }}"
     data-sp-import-url="{{ route('cloudzy.admin.pages.import', ['key' => $entry['key']]) }}"
     data-sp-revisions-url="{{ route('cloudzy.admin.pages.revisions', ['key' => $entry['key']]) }}"
     data-sp-restore-url="{{ route('cloudzy.admin.pages.revisions.restore', ['key' => $entry['key'], 'id' => 'ID']) }}"
     data-sp-delete-url="{{ route('cloudzy.admin.pages.revisions.delete', ['key' => $entry['key'], 'id' => 'ID']) }}"
     data-sp-public-url="{{ url($entry['path']) }}">

    <div class="czsp-toolbar">
        <div class="czsp-toolbar__main">
            <a class="cza-btn cza-btn--ghost cza-btn--sm" href="{{ route('cloudzy.admin.pages') }}">← All pages</a>
            <strong>{{ $entry['label'] }}</strong>
            @if($active)
                <span class="cza-pill cza-pill--ok" data-sp-pill data-sp-pill-active="Studio content live" data-sp-pill-inactive="PNLCS default is live">{{ 'Studio content live' }}</span>
            @else
                <span class="cza-pill" data-sp-pill data-sp-pill-active="Studio content live" data-sp-pill-inactive="PNLCS default is live">{{ 'PNLCS default is live' }}</span>
            @endif
            <a href="{{ url($entry['path']) }}" target="_blank" rel="noopener" class="czsp-toolbar__link">{{ $entry['path'] }}</a>
        </div>
        <div class="czsp-toolbar__actions">
            <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-sp-import
                    title="Fill the editor with the shipped PNLCS content as an unsaved draft">Import PNLCS default</button>
            <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-sp-open-history>History</button>
            <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-sp-preview @if(! $themeActive) disabled title="Activate the Cloudzy theme to preview — its page partial only exists while the theme is active" @endif>Preview</button>
            @if($active)
                <button type="button" class="cza-btn cza-btn--danger cza-btn--sm" data-sp-reset>Restore PNLCS default</button>
            @endif
            <button type="button" class="cza-btn" data-sp-save>Save page</button>
        </div>
    </div>

    @if(($themeActive ?? true) === false)
        <div class="cza-flash cza-flash--error" role="alert">
            The Cloudzy theme is not active — you can edit and save, but the public page keeps its PNLCS
            rendering until Cloudzy is the active theme again.
        </div>
    @endif

    <div class="czsp-status" data-sp-status hidden></div>

    <div class="cza-card">
        <div class="cza-card__head">
            <div>
                <h2 class="cza-card__title">Search snippet</h2>
                <p class="cza-card__hint">
                    Optional. Leave both fields empty to keep the shipped page title and meta description; the
                    browser title falls back to the PNLCS translation for this page.
                </p>
            </div>
        </div>
        <div class="cza-card__body">
            <label class="czsp-field">
                <span>Page title override</span>
                <input type="text" data-sp-general="title" maxlength="160" value="{{ $spState['title'] }}" placeholder="Shipped title is used when empty">
            </label>
            <label class="czsp-field">
                <span>Meta description override</span>
                <textarea data-sp-general="description" maxlength="300" rows="2" placeholder="Shipped description is used when empty">{{ $spState['description'] }}</textarea>
            </label>
        </div>
    </div>

    <div class="cza-card" style="margin-top:16px;">
        <div class="cza-card__head">
            <div>
                <h2 class="cza-card__title">Content</h2>
                <p class="cza-card__hint">
                    Sections in order, each with one or more columns of widgets. The rendered page reuses the
                    same widgets as the homepage builder; layout, padding and background are per section.
                </p>
            </div>
            <div class="czsp-add">
                <select data-sp-add-widget-type aria-label="Widget to add"></select>
                <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-sp-add-widget>+ Add widget</button>
                <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-sp-add-section>+ Add section</button>
            </div>
        </div>
        <div class="cza-card__body czsp-sections" data-sp-sections></div>
    </div>

    {{-- History popover: rows come from the revisions endpoint on open, so a
         restore followed by re-opening never shows a stale list. --}}
    <div class="czsp-history" data-sp-history hidden>
        <div class="czsp-history__panel" role="dialog" aria-label="Page history">
            <div class="czsp-history__head">
                <strong>History</strong>
                <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-sp-close-history>Close</button>
            </div>
            <p class="cza-note">Snapshots of this page taken before each save, reset and restore. Restoring one replaces the live page; the replaced state is itself snapshotted, so the action stays reversible.</p>
            <div class="czsp-history__list" data-sp-history-list></div>
        </div>
    </div>
</div>

<script type="application/json" data-sp-state>{!! $spStateJson !!}</script>

@push('scripts')
    <script src="{{ route('cloudzy.asset', ['asset' => 'site-pages.js']) }}?v={{ $spVersion }}" defer></script>
    <script type="application/json" data-sp-registry>{!! json_encode($widgetRegistry, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <script type="application/json" data-sp-defaults>{!! json_encode($widgetDefaults, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
@endsection
