@extends('cloudzy-studio::admin.layout')

@section('studio')
@php($activeTab = 'library')

<div class="cza-grid cza-grid--2" style="align-items:start;">
    <div>
        <div class="cza-card">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Saved styles</h2>
                    <p class="cza-card__hint">A saved style is the brand inputs plus your variable exceptions — applying it re-derives everything from the engine.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <form method="POST" action="{{ route('cloudzy.admin.library.styles.save') }}" class="cza-row">
                    @csrf
                    <input type="text" name="name" placeholder="Name the current style…" maxlength="60" required style="flex:1 1 auto;">
                    <button type="submit" class="cza-btn">Save current</button>
                </form>
            </div>
            @if(count($styles) > 0)
            <table class="cza-table">
                <thead>
                <tr>
                    <th>Style</th>
                    <th>Saved</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
                </thead>
                <tbody>
                @foreach($styles as $name => $saved)
                <tr>
                    <td><strong>{{ $name }}</strong></td>
                    <td class="cza-note">{{ \Illuminate\Support\Str::limit($saved['saved_at'] ?? '', 24) }}</td>
                    <td>
                        <div class="cza-row" style="justify-content:flex-end; flex-wrap:wrap;">
                            <form method="POST" action="{{ route('cloudzy.admin.library.styles.apply') }}">
                                @csrf
                                <input type="hidden" name="name" value="{{ $name }}">
                                <button type="submit" class="cza-btn cza-btn--sm">Apply</button>
                            </form>
                            <a class="cza-btn cza-btn--ghost cza-btn--sm" href="{{ route('cloudzy.admin.library.styles.export', ['name' => $name]) }}">Export</a>
                            <form method="POST" action="{{ route('cloudzy.admin.library.styles.delete') }}" data-cz-confirm="Delete the saved style “{{ $name }}”?">
                                @csrf
                                <input type="hidden" name="name" value="{{ $name }}">
                                <button type="submit" class="cza-btn cza-btn--danger cza-btn--sm">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
                </tbody>
            </table>
            @else
            <div class="cza-card__body"><p class="cza-note">Nothing saved yet. Configure a style on the Style tab and save it here.</p></div>
            @endif
        </div>

        <div class="cza-card" style="margin-top:16px;">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Saved pages and sections</h2>
                    <p class="cza-card__hint">The published homepage and session-bound editor drafts are separate. Saving here never publishes; this page only saves the published page because the editor draft cannot be safely selected here. Core PNLCS fallback sections are not saved pages.</p>
                </div>
            </div>
            <div class="cza-card__body">
                @if(session('libraryCollision'))
                    @php($collision = session('libraryCollision'))
                    <div class="cza-flash cza-flash--error" role="alert">
                        “{{ $collision['name'] }}” already exists. Confirm to replace it.
                        <form method="POST" action="{{ $collision['kind'] === 'page' ? route('cloudzy.admin.library.pages.save') : route('cloudzy.admin.library.sections.save') }}" class="cza-row" style="margin-top:10px;">
                            @csrf
                            <input type="hidden" name="name" value="{{ $collision['name'] }}">
                            <input type="hidden" name="source" value="{{ $collision['source'] }}">
                            @if($collision['kind'] === 'section')<input type="hidden" name="section_id" value="{{ $collision['section_id'] }}">@endif
                            <input type="hidden" name="confirm_replace" value="1">
                            <button type="submit" class="cza-btn cza-btn--danger cza-btn--sm">Replace existing {{ $collision['kind'] }}</button>
                        </form>
                    </div>
                @endif
                @if($publishedPageActive)
                    <form method="POST" action="{{ route('cloudzy.admin.library.pages.save') }}" class="cza-row" style="margin-bottom:12px;">
                        @csrf
                        <input type="hidden" name="source" value="published">
                        <input type="text" name="name" maxlength="60" placeholder="Name the published homepage…" required style="flex:1 1 auto;">
                        <button type="submit" class="cza-btn">Save published page</button>
                    </form>
                @else
                    <p class="cza-note">Published homepage: PNLCS core fallback (no freeform page to save).</p>
                @endif
                <p class="cza-note">No draft-save action is shown because this request cannot identify the active editor draft token safely.</p>

                @if(count($pages) > 0)
                    <h3 class="cza-card__title" style="margin-top:16px;">Saved pages</h3>
                    <table class="cza-table"><thead><tr><th>Page</th><th>Saved</th><th style="text-align:right;">Actions</th></tr></thead><tbody>
                    @foreach($pages as $name => $saved)
                        <tr><td><strong>{{ $saved['label'] }}</strong></td><td class="cza-note">{{ \Illuminate\Support\Str::limit($saved['saved_at'], 24) }}</td><td><div class="cza-row" style="justify-content:flex-end;flex-wrap:wrap;">
                            <form method="POST" action="{{ route('cloudzy.admin.library.pages.apply') }}">@csrf<input type="hidden" name="name" value="{{ $name }}"><button type="submit" class="cza-btn cza-btn--sm">Open as draft</button></form>
                            <a class="cza-btn cza-btn--ghost cza-btn--sm" href="{{ route('cloudzy.admin.library.pages.export', ['name' => $name]) }}">Export</a>
                            <form method="POST" action="{{ route('cloudzy.admin.library.pages.delete') }}" data-cz-confirm="Delete saved page “{{ $name }}”?">@csrf<input type="hidden" name="name" value="{{ $name }}"><button type="submit" class="cza-btn cza-btn--danger cza-btn--sm">Delete</button></form>
                        </div></td></tr>
                    @endforeach
                    </tbody></table>
                @else
                    <p class="cza-note">No saved pages yet.</p>
                @endif

                <h3 class="cza-card__title" style="margin-top:18px;">Save a section</h3>
                @if(count($publishedSections) > 0)
                    <form method="POST" action="{{ route('cloudzy.admin.library.sections.save') }}" class="cza-row" style="margin:8px 0;">
                        @csrf
                        <input type="hidden" name="source" value="published">
                        <select name="section_id" required style="flex:1 1 auto;"><option value="">Choose a section from the published page</option>@foreach($publishedSections as $item)<option value="{{ $item['id'] }}">{{ $item['label'] }}</option>@endforeach</select>
                        <input type="text" name="name" maxlength="60" placeholder="Section name…" required style="flex:1 1 auto;">
                        <button type="submit" class="cza-btn cza-btn--ghost">Save section</button>
                    </form>
                @else
                    <p class="cza-note">No published freeform sections are available to save.</p>
                @endif
                @if(count($sections) > 0)
                    <h3 class="cza-card__title" style="margin-top:16px;">Saved sections</h3>
                    <table class="cza-table"><thead><tr><th>Section</th><th>Saved</th><th style="text-align:right;">Actions</th></tr></thead><tbody>
                    @foreach($sections as $name => $saved)
                        <tr><td><strong>{{ $saved['label'] }}</strong></td><td class="cza-note">{{ \Illuminate\Support\Str::limit($saved['saved_at'], 24) }}</td><td><div class="cza-row" style="justify-content:flex-end;flex-wrap:wrap;">
                            <form method="POST" action="{{ route('cloudzy.admin.library.sections.load') }}">@csrf<input type="hidden" name="name" value="{{ $name }}"><button type="submit" class="cza-btn cza-btn--sm">Append as draft</button></form>
                            <a class="cza-btn cza-btn--ghost cza-btn--sm" href="{{ route('cloudzy.admin.library.sections.export', ['name' => $name]) }}">Export</a>
                            <form method="POST" action="{{ route('cloudzy.admin.library.sections.delete') }}" data-cz-confirm="Delete saved section “{{ $name }}”?">@csrf<input type="hidden" name="name" value="{{ $name }}"><button type="submit" class="cza-btn cza-btn--danger cza-btn--sm">Delete</button></form>
                        </div></td></tr>
                    @endforeach
                    </tbody></table>
                    <p class="cza-note">This adds the saved section to an unpublished Website draft; the public homepage changes only when you save it in the editor.</p>
                @else
                    <p class="cza-note">No saved sections yet.</p>
                @endif
            </div>
        </div>

        <div class="cza-card" style="margin-top:16px;">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Import a page</h2>
                    <p class="cza-card__hint">Versioned single-page JSON export.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <form method="POST" action="{{ route('cloudzy.admin.library.pages.import') }}" enctype="multipart/form-data" class="cza-row">@csrf<input type="file" name="file" accept=".json,application/json" required style="flex:1 1 auto;"><button type="submit" class="cza-btn cza-btn--ghost">Import page</button></form>
            </div>
        </div>
        <div class="cza-card" style="margin-top:16px;">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Import a section</h2>
                    <p class="cza-card__hint">Versioned single-section JSON export.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <form method="POST" action="{{ route('cloudzy.admin.library.sections.import') }}" enctype="multipart/form-data" class="cza-row">@csrf<input type="file" name="file" accept=".json,application/json" required style="flex:1 1 auto;"><button type="submit" class="cza-btn cza-btn--ghost">Import section</button></form>
            </div>
        </div>

        <div class="cza-card" style="margin-top:16px;">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Import a style</h2>
                    <p class="cza-card__hint">A single-style export from any Cloudzy install.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <form method="POST" action="{{ route('cloudzy.admin.library.styles.import') }}" enctype="multipart/form-data" class="cza-row">
                    @csrf
                    <input type="file" name="file" accept=".json,application/json" style="flex:1 1 auto;">
                    <button type="submit" class="cza-btn cza-btn--ghost">Import style</button>
                </form>
            </div>
        </div>
    </div>

    <div>
        <div class="cza-card">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Page SEO</h2>
                    <p class="cza-card__hint">Optional title, description and social image overrides for known PNLCS page families. Save all fields blank to clear an override.</p>
                </div>
            </div>
            <div class="cza-card__body cza-seo-list">
                @foreach(($seoPages ?? []) as $seoPage)
                    <details class="cza-seo-item">
                        <summary><span>{{ $seoPage['label'] }}</span><span class="cza-note">{{ ucfirst($seoPage['area']) }}</span></summary>
                        <form method="POST" action="{{ route('cloudzy.admin.library.seo.save') }}" class="cza-seo-form">
                            @csrf
                            <input type="hidden" name="page_key" value="{{ $seoPage['key'] }}">
                            <label class="cza-seo-field"><span>Title</span><input type="text" name="title" maxlength="160" value="{{ $seoOverrides[$seoPage['key']]['title'] ?? '' }}"></label>
                            <label class="cza-seo-field"><span>Description</span><textarea name="description" maxlength="300" rows="3">{{ $seoOverrides[$seoPage['key']]['description'] ?? '' }}</textarea></label>
                            <label class="cza-seo-field"><span>Social image URL or path</span><input type="text" name="image" maxlength="500" value="{{ $seoOverrides[$seoPage['key']]['image'] ?? '' }}"></label>
                            <button type="submit" class="cza-btn cza-btn--ghost cza-btn--sm">Save SEO</button>
                        </form>
                    </details>
                @endforeach
            </div>
        </div>

        <div class="cza-card" style="margin-top:16px;">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Full configuration</h2>
                    <p class="cza-card__hint">Style, saved styles, layout, brand, page SEO, homepage and saved page/section libraries in one backward-compatible document.</p>
                </div>
                <a href="{{ route('cloudzy.admin.library.export') }}" class="cza-btn cza-btn--ghost cza-btn--sm">Download export</a>
            </div>
            <div class="cza-card__body">
                <form method="POST" action="{{ route('cloudzy.admin.library.import') }}" enctype="multipart/form-data" class="cza-row">
                    @csrf
                    <input type="file" name="file" accept=".json,application/json" style="flex:1 1 auto;">
                    <button type="submit" class="cza-btn cza-btn--ghost">Import configuration</button>
                </form>
                <details>
                    <summary class="cza-note" style="cursor:pointer;">Preview the current export</summary>
                    <pre style="max-height:280px;overflow:auto;font-size:11px;border:1px solid var(--cza-line);border-radius:6px;padding:10px;background:var(--cza-surface);">{{ $exportPreview }}</pre>
                </details>
            </div>
        </div>

        <div class="cza-card" style="margin-top:16px;">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Installation checks</h2>
                </div>
            </div>
            @foreach($diagnostics as $check)
            <div class="cza-diag">
                <span>{{ $check['label'] }}</span>
                <span class="cza-pill {{ $check['ok'] ? 'cza-pill--ok' : 'cza-pill--warn' }}">{{ $check['ok'] ? 'OK' : 'Check' }}</span>
            </div>
            @endforeach
        </div>

        <div class="cza-card" style="margin-top:16px;">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Reset</h2>
                    <p class="cza-card__hint">Deletes every Cloudzy Studio setting: style, saved styles, layout, branding, per-page SEO, the homepage document and its History revisions, saved pages and sections, published site pages (about, SSL, the mail guide and legal overrides) with their per-page History, and email template History. Everything above is recoverable from a full export (Library → Download export) taken before the reset; uploaded images in public/branding/cloudzy are not deleted but are not part of the export either.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <form method="POST" action="{{ route('cloudzy.admin.library.reset') }}" data-cz-confirm="Type RESET into the field to confirm. This deletes ALL Cloudzy Studio settings — styles, layout, branding, SEO, homepage, saved libraries, published site pages and all History. Restore from an export afterwards if needed.">
                    @csrf
                    <div class="cza-row">
                        <input type="text" name="confirm" placeholder="Type RESET" required style="width:160px;">
                        <button type="submit" class="cza-btn cza-btn--danger">Reset everything</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ route('cloudzy.asset', ['asset' => 'builder.js']) }}?v={{ \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION }}" defer></script>
@endpush
