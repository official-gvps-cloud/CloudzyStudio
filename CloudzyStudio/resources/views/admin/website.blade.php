@extends('cloudzy-studio::admin.layout')

@section('studio')
@php
    $activeTab = 'website';
    $pageJson = json_encode($page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);
    $publishedPageJson = json_encode($publishedPage ?? $page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);
    $presetsJson = json_encode($sectionPresets ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);
    $templatesJson = json_encode($pageTemplates ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);
    $registryJson = json_encode($widgetRegistry ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);
    $widgetLabels = [];
    $widgetIcons = [];
    $widgetGroups = [];
    foreach (($widgetRegistry ?? []) as $type => $definition) {
        $widgetLabels[$type] = $definition['label'];
        $widgetIcons[$type] = $definition['icon'];
        $widgetGroups[$definition['category']][] = $type;
    }
    foreach (['Content', 'Marketing', 'Commerce'] as $category) {
        $widgetGroups[$category] = $widgetGroups[$category] ?? [];
    }
    $sectionGroups = $sectionPresetGroups ?? ['' => $sectionPresets ?? []];
    $templateGroups = $pageTemplateGroups ?? ['' => $pageTemplates ?? []];
@endphp
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/remixicon@4.1.0/fonts/remixicon.css" integrity="sha384-3IfPN7bUY9t2yZyfTCGYPxkgBPMK8qRk4VZqiW2ViOlKVGxkPJf22+zllRYbDrVj" crossorigin="anonymous">

<div class="cza-page-builder"
     id="cza-page-builder"
     data-save-url="{{ route('cloudzy.admin.website.save') }}"
     data-reset-url="{{ route('cloudzy.admin.website.reset') }}"
     data-seed-url="{{ route('cloudzy.admin.website.seed') }}"
     data-draft-url="{{ route('cloudzy.admin.website.draft') }}"
     data-draft-token="{{ $draftToken ?? '' }}"
     data-upload-url="{{ route('cloudzy.admin.website.upload') }}"
     data-media-url="{{ route('cloudzy.admin.website.media') }}"
     data-media-delete-url="{{ route('cloudzy.admin.website.media.delete', ['name' => '__NAME__']) }}"
     data-revisions-url="{{ route('cloudzy.admin.website.revisions') }}"
     data-preview-revision-url="{{ route('cloudzy.admin.website.revisions.preview', ['id' => '__ID__']) }}"
     data-restore-url="{{ route('cloudzy.admin.website.revisions.restore', ['id' => '__ID__']) }}"
     data-delete-revision-url="{{ route('cloudzy.admin.website.revisions.delete', ['id' => '__ID__']) }}"
     data-seeded="{{ $seeded ? '1' : '0' }}"
     data-loaded-library-draft="{{ !empty($loadedLibraryDraft) ? '1' : '0' }}"
     data-theme-active="{{ ($themeActive ?? true) ? '1' : '0' }}">
    <script type="application/json" id="cza-page-document">{!! $pageJson !!}</script>
    <script type="application/json" id="cza-published-page-document">{!! $publishedPageJson !!}</script>
    <script type="application/json" id="cza-section-presets">{!! $presetsJson !!}</script>
    <script type="application/json" id="cza-page-templates">{!! $templatesJson !!}</script>
    <script type="application/json" id="cza-widget-registry">{!! $registryJson !!}</script>

    <div class="cza-builder-bar">
        <div class="cza-builder-bar__title">
            <strong>Homepage</strong>
            <span class="cza-status" data-cz-status-pill data-cz-page-status>All changes saved</span>
        </div>
        <div class="cza-seg" data-cz-device-toggle role="group" aria-label="Canvas width">
            <button type="button" data-cz-device="desktop" class="is-active" aria-pressed="true">Desktop</button>
            <button type="button" data-cz-device="tablet" aria-pressed="false">Tablet</button>
            <button type="button" data-cz-device="mobile" aria-pressed="false">Mobile</button>
        </div>
        <div class="cza-seg cza-builder-bar__scheme" data-cz-scheme-toggle role="group" aria-label="Preview color scheme">
            <button type="button" data-scheme="light" class="is-active" aria-pressed="true" title="Preview in light color scheme"><i class="ri-sun-line" aria-hidden="true"></i> Light</button>
            <button type="button" data-scheme="dark" aria-pressed="false" title="Preview in dark color scheme"><i class="ri-moon-line" aria-hidden="true"></i> Dark</button>
        </div>
        <div class="cza-seg" data-cz-preview-toggle role="group" aria-label="Builder view">
            <button type="button" data-cz-view="edit" class="is-active" aria-pressed="true">Edit</button>
            <button type="button" data-cz-view="preview" aria-pressed="false">Preview</button>
        </div>
        <span class="cza-toolbar__spacer"></span>
        <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-cz-undo title="Undo (Ctrl+Z)">↶</button>
        <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-cz-redo title="Redo (Ctrl+Shift+Z)">↷</button>
        <details class="cza-menu">
            <summary class="cza-btn cza-btn--ghost cza-btn--sm">More</summary>
            <div class="cza-menu__body">
                <button type="button" data-cz-seed>Re-seed from PNLCS</button>
                <button type="button" data-cz-reset data-cz-confirm="Clear the freeform page and return to PNLCS homepage sections?">Reset page</button>
            </div>
        </details>
        <details class="cza-menu" data-cz-history>
            <summary class="cza-btn cza-btn--ghost cza-btn--sm">History</summary>
            <div class="cza-menu__body cza-menu__body--wide">
                <div class="cza-history" data-cz-history-list><p class="cza-hint">Loading…</p></div>
            </div>
        </details>
        <button type="button" class="cza-btn cza-btn--sm" data-cz-save>Save homepage</button>
    </div>

    @if($loadedLibraryDraft ?? false)
        <div class="cza-flash" data-cz-library-draft-banner>Draft resumed. Save homepage to publish changes; Undo returns to the previously published page.</div>
    @elseif($seeded)
        <div class="cza-flash" data-cz-seed-banner>This is a draft taken from your enabled homepage sections. Save to switch the public homepage onto it; Reset discards the draft.</div>
    @elseif($repairedPlaceholders ?? false)
        <div class="cza-flash" data-cz-repair-banner>Untouched Docker Apps and Infrastructure import placeholders have been repaired in this editor draft. Other sections and customizations are unchanged; the published page is unchanged until you save.</div>
    @endif
    <div class="cza-flash cza-flash--error" data-cz-page-error hidden></div>
    <div class="cza-toast" data-cz-toast role="status" aria-live="polite"></div>
    <div class="cza-tour" data-cz-tour hidden tabindex="-1" role="dialog" aria-modal="false" aria-labelledby="cza-tour-title" aria-describedby="cza-tour-description">
        <div class="cza-tour__spotlight" data-cz-tour-spotlight aria-hidden="true" hidden></div>
        <svg class="cza-tour__connector" data-cz-tour-connector aria-hidden="true" hidden>
            <defs><marker id="cza-tour-arrowhead" markerWidth="8" markerHeight="8" refX="7" refY="3" orient="auto" markerUnits="strokeWidth"><path d="M0,0 L0,6 L8,3 z"></path></marker></defs>
            <path data-cz-tour-connector-path marker-end="url(#cza-tour-arrowhead)"></path>
        </svg>
        <div class="cza-tour__card" data-cz-tour-card>
            <p class="cza-tour__step" data-cz-tour-step></p>
            <h2 id="cza-tour-title" data-cz-tour-title></h2>
            <p id="cza-tour-description" data-cz-tour-description></p>
            <div class="cza-tour__actions">
                <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-cz-tour-skip>Skip tour</button>
                <span class="cza-tour__spacer"></span>
                <button type="button" class="cza-btn cza-btn--sm" data-cz-tour-next>Next</button>
            </div>
        </div>
    </div>

    <div class="cza-modal cza-revision-preview" data-cz-revision-preview data-preview-scheme="light" hidden>
        <div class="cza-modal__dialog cza-revision-preview__dialog" role="dialog" aria-modal="true" aria-labelledby="cza-revision-preview-title">
            <div class="cza-modal__head">
                <strong id="cza-revision-preview-title">Revision preview</strong>
                <button type="button" class="cza-inspector-close" data-cz-revision-preview-close aria-label="Close revision preview">Close</button>
            </div>
            <div class="cza-modal__body cza-revision-preview__body">
                <iframe title="Saved revision preview" data-cz-revision-preview-frame src="about:blank" loading="lazy"></iframe>
            </div>
        </div>
    </div>

    <div class="cza-builder">
        {{-- Left: widget palette / section presets / layers --}}
        <aside class="cza-builder__side">
            <div class="cza-builder-tabs" role="tablist">
                <button type="button" class="cza-builder-tab is-active" data-cz-panel="widgets">Widgets</button>
                <button type="button" class="cza-builder-tab" data-cz-panel="sections">Sections</button>
                <button type="button" class="cza-builder-tab" data-cz-panel="templates">Templates</button>
                <button type="button" class="cza-builder-tab" data-cz-panel="layers">Layers</button>
            </div>

            <div class="cza-builder-panel is-active" data-cz-panel-view="widgets">
                @foreach($widgetGroups as $groupLabel => $types)
                    <div class="cza-palette-group">
                        <h3 class="cza-palette-group__title">{{ $groupLabel }}</h3>
                        <div class="cza-widget-palette">
                            @foreach($types as $type)
                                @if(isset($widgetLabels[$type]))
                                    {{-- A div, not a button: Chromium never starts a native HTML5 drag from a
                                         button, even with draggable="true", so palette-to-canvas dragging
                                         silently did nothing. Role and keyboard handling keep it operable. --}}
                                    <div class="cza-palette__item" role="button" tabindex="0" draggable="true" data-cz-palette="{{ $type }}" data-cz-add-widget="{{ $type }}">
                                        <i class="{{ $widgetIcons[$type] ?? 'ri-add-line' }}" aria-hidden="true"></i>
                                        <span>{{ $widgetLabels[$type] }}</span>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="cza-builder-panel" data-cz-panel-view="sections">
                <p class="cza-hint">Insert a ready-made section after the selected one. Hosting and agency sections use the illustrated widgets; every preview shows the layout you are about to add.</p>
                @foreach($sectionGroups as $groupLabel => $groupPresets)
                    <div class="cza-preset-group">
                        @if($groupLabel !== '')
                            <h3 class="cza-palette-group__title">{{ $groupLabel }}</h3>
                        @endif
                        <div class="cza-section-presets">
                            @foreach($groupPresets as $key => $preset)
                                <button type="button" class="cza-section-preset" data-cz-section-preset="{{ $key }}" title="{{ ($preset['label'] ?? $key) }} — {{ $preset['description'] ?? '' }}">
                                    @if(!empty($preset['preview']))
                                        <span class="cza-section-preset__preview" aria-hidden="true">{!! $preset['preview'] !!}</span>
                                    @endif
                                    <span class="cza-section-preset__meta">
                                        <i class="{{ $preset['icon'] ?? 'ri-add-line' }}" aria-hidden="true"></i>
                                        <span class="cza-section-preset__text">
                                            <span class="cza-section-preset__name">{{ $preset['label'] ?? $key }}</span>
                                            <span class="cza-section-preset__desc">{{ $preset['description'] ?? '' }}</span>
                                        </span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="cza-builder-panel" data-cz-panel-view="templates">
                <p class="cza-hint">Replace the current homepage or append a starter template's sections. Both actions are undoable; the illustrated templates are fully editable on the canvas.</p>
                @foreach($templateGroups as $groupLabel => $groupTemplates)
                    <div class="cza-preset-group">
                        @if($groupLabel !== '')
                            <h3 class="cza-palette-group__title">{{ $groupLabel }}</h3>
                        @endif
                        <div class="cza-section-presets">
                            @foreach($groupTemplates as $key => $template)
                                <div class="cza-template-item">
                                    <button type="button" class="cza-section-preset cza-section-preset--template" data-cz-page-template="{{ $key }}" title="{{ ($template['label'] ?? $key) }} — {{ $template['description'] ?? '' }}">
                                        @if(!empty($template['preview']))
                                            <span class="cza-section-preset__preview" aria-hidden="true">{!! $template['preview'] !!}</span>
                                        @endif
                                        <span class="cza-section-preset__meta">
                                            <i class="{{ $template['icon'] ?? 'ri-layout-masonry-line' }}" aria-hidden="true"></i>
                                            <span class="cza-section-preset__text">
                                                <span class="cza-section-preset__name">{{ $template['label'] ?? $key }}</span>
                                                <span class="cza-section-preset__desc">{{ $template['description'] ?? '' }}</span>
                                            </span>
                                        </span>
                                    </button>
                                    <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm cza-template-append" data-cz-page-template-append="{{ $key }}">Append sections</button>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="cza-builder-panel" data-cz-panel-view="layers">
                <div data-cz-outline class="cza-outline"></div>
            </div>
        </aside>

        {{-- Center: live canvas (iframe of the real page document, edit mode) --}}
        <div class="cza-builder__canvas">
            @if($themeActive ?? true)
                <div class="cza-canvas-frame" data-cz-canvas-wrap data-device="desktop">
                    <iframe src="about:blank" title="Website canvas" data-cz-canvas-frame
                            referrerpolicy="same-origin"></iframe>
                </div>
                <p class="cza-note" style="margin-top:8px;">
                    Drag widgets or sections on the canvas, edit text in place, then Save to publish.
                </p>
            @else
                <div class="cza-card cza-preview-unavailable" role="status">
                    <h2 class="cza-card__title">Live canvas preview unavailable</h2>
                    <p class="cza-card__hint">Activate the Cloudzy theme to use the visual canvas. The Website editor can still open and save drafts, but the live preview needs the theme's page renderer.</p>
                </div>
            @endif
        </div>

        {{-- Right: inspector for the selection --}}
        <aside class="cza-builder__inspector">
            <div class="cza-card" data-cz-inspector>
                <div class="cza-card__head">
                    <div style="min-width:0;">
                        <div class="cza-breadcrumb" data-cz-inspector-breadcrumb hidden></div>
                        <h2 class="cza-card__title" data-cz-inspector-title>Select something</h2>
                        <p class="cza-card__hint" data-cz-inspector-hint>Click a section, column or widget on the canvas, or pick one in Layers.</p>
                    </div>
                    <button type="button" class="cza-inspector-close" data-cz-inspector-close title="Clear selection">✕</button>
                </div>
                <div class="cza-inspector-tabs">
                    <button type="button" class="cza-inspector-tab is-active" data-cz-inspector-tab="content">Content</button>
                    <button type="button" class="cza-inspector-tab" data-cz-inspector-tab="style">Style</button>
                </div>
                <div class="cza-card__body" data-cz-inspector-fields></div>
            </div>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ route('cloudzy.asset', ['asset' => 'page-template-operations.js']) }}?v={{ \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION }}" defer></script>
    <script src="{{ route('cloudzy.asset', ['asset' => 'page-builder-state.js']) }}?v={{ \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION }}" defer></script>
    <script src="{{ route('cloudzy.asset', ['asset' => 'page-builder-tour.js']) }}?v={{ \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION }}" defer></script>
    <script src="{{ route('cloudzy.asset', ['asset' => 'page-builder.js']) }}?v={{ \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION }}" defer></script>
@endpush
