@extends('cloudzy-studio::admin.layout')

@section('studio')
@php $activeTab = 'pages'; @endphp
<link rel="stylesheet" href="{{ route('cloudzy.asset', ['asset' => 'site-pages.css']) }}?v={{ \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION }}">

<div class="cza-card">
    <div class="cza-card__head">
        <div>
            <h2 class="cza-card__title">Pages</h2>
            <p class="cza-card__hint">
                Individual public pages a visitor reaches without an account. Each one renders your content only
                after you save an override; until then the shipped PNLCS page stays live. Every save keeps the
                outgoing content in the page's History, and Reset puts the PNLCS page back — also reversible.
            </p>
        </div>
    </div>
    <div class="cza-card__body">
        @if(($themeActive ?? true) === false)
            <div class="cza-flash cza-flash--error" role="alert">
                The Cloudzy theme is not active. You can still edit and save page overrides here, but the public
                pages keep their PNLCS rendering until Cloudzy is the active theme again.
            </div>
        @endif
        <div class="czsp-list">
            @foreach($pages as $page)
                <div class="czsp-item" data-page-key="{{ $page['key'] }}">
                    <div class="czsp-item__main">
                        <div class="czsp-item__title-row">
                            <strong>{{ $page['label'] }}</strong>
                            @if($page['active'])
                                <span class="cza-pill cza-pill--ok">Studio content live</span>
                            @else
                                <span class="cza-pill">PNLCS default</span>
                            @endif
                        </div>
                        <div class="czsp-item__meta">
                            <a href="{{ url($page['path']) }}" target="_blank" rel="noopener">{{ $page['path'] }}</a>
                            @if($page['active'])
                                @if($page['updated_at'] !== '')
                                    · saved {{ \Illuminate\Support\Str::limit($page['updated_at'], 24) }}
                                @endif
                                @if($page['title'] !== '')
                                    · title "{{ $page['title'] }}"
                                @endif
                            @endif
                            @if($page['revisions'] > 0)
                                · {{ $page['revisions'] }} history snapshot{{ $page['revisions'] === 1 ? '' : 's' }}
                            @endif
                        </div>
                        <p class="czsp-item__summary">{{ $page['summary'] }}</p>
                    </div>
                    <div class="czsp-item__actions">
                        @if(! $page['active'])
                            <a class="cza-btn cza-btn--ghost cza-btn--sm"
                               href="{{ route('cloudzy.admin.pages.edit', ['key' => $page['key']]) }}?import=1"
                               title="Open the editor with the shipped PNLCS content as an unsaved draft">Import PNLCS default</a>
                        @endif
                        <a class="cza-btn cza-btn--sm" href="{{ route('cloudzy.admin.pages.edit', ['key' => $page['key']]) }}">Edit</a>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="cza-note">
            The shipped page text stays in the repository — it must stay reviewable as versioned content. An
            override here replaces it per page; Import PNLCS default seeds the editor with the shipped text so
            you can start from it. Legal overrides replace one document for every language at once.
        </p>
    </div>
</div>
@endsection
