@extends('admin.layouts.app')

@section('title', 'Cloudzy Studio')

@php
    // Cache-busting version for the asset route (max-age=3600 answers).
    $assetVersion = \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION;
    $version = \Modules\Addons\CloudzyStudio\CloudzyStudioModule::VERSION;
    $activeTab ??= 'style';
    $studioTabs = [
        'style' => ['cloudzy.admin.overview', 'Style'],
        'website' => ['cloudzy.admin.website', 'Website'],
        'pages' => ['cloudzy.admin.pages', 'Pages'],
    ];
    if (auth('admin')->user()?->hasPermission('manage_email_templates')) {
        $studioTabs['emails'] = ['cloudzy.admin.emails', 'Email templates'];
    }
    $studioTabs += [
        'brand' => ['cloudzy.admin.brand', 'Brand'],
        'theme' => ['cloudzy.admin.theme', 'Theme'],
        'library' => ['cloudzy.admin.library', 'Library'],
    ];
@endphp

@section('content')
{{-- The core admin layout has no styles stack: the link prints here, in
     the body, exactly as the 1.0 layout did. The ?v= busts browser caches
     after a deploy — the asset route answers with max-age=3600. --}}
<link rel="stylesheet" href="{{ route('cloudzy.asset', ['asset' => 'admin.css']) }}?v={{ $assetVersion }}">
<div class="cza">
    {{-- One compact sticky bar: brand mark, screen name · version inline,
         segmented tab nav, theme pill right-aligned. Narrow containers move
         the tabs onto their own scrollable row (admin.css). --}}
    <div class="cza-header">
        <div class="cza-brand">
            <span class="cza-brand__mark" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7 16a4.5 4.5 0 0 1-.5-9A6 6 0 0 1 18 8a4 4 0 0 1 0 8z"/>
                    <path d="M6 19.5h12M10 12l2-2 2 2"/>
                </svg>
            </span>
            <h1 class="cza-brand__title">Cloudzy Studio <span class="cza-brand__sub">{{ $studioTabs[$activeTab][1] ?? 'Cloudzy' }}</span> <span class="cza-version" title="Cloudzy Studio version">v{{ $version }}</span></h1>
        </div>
        <div class="cza-header__status">
            @if(!($themeActive ?? \Modules\Addons\CloudzyStudio\Support\Takeover::active()))
                <span class="cza-pill cza-pill--warn">Cloudzy theme not active</span>
            @else
                <span class="cza-pill cza-pill--ok">Cloudzy theme active</span>
            @endif
        </div>
        <nav class="cza-tabs" aria-label="Cloudzy Studio">
            @foreach($studioTabs as $key => [$target, $label])
                <a href="{{ route($target) }}" @if($activeTab === $key) class="is-active" aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    @if(isset($errors) && $errors->any())
        <div class="cza-flash cza-flash--error">
            <strong>Could not save.</strong>
            <ul style="margin:6px 0 0;padding-left:18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- A link to the old Appearance URL keeps its #colors / #builder / #themes
         hash through the server redirect (fragments are never sent to the
         server). Map that hash onto the Studio screen the tab now lives on. --}}
    <script>
    (function () {
        var map = {
            colors: '{{ route('cloudzy.admin.overview') }}',
            darkmode: '{{ route('cloudzy.admin.overview') }}',
            builder: '{{ route('cloudzy.admin.website') }}',
            themes: '{{ route('cloudzy.admin.theme') }}',
            whitelabel: '{{ route('cloudzy.admin.brand') }}'
        };
        var hash = (window.location.hash || '').replace(/^#/, '');
        if (!Object.prototype.hasOwnProperty.call(map, hash)) return;
        var target = new URL(map[hash], window.location.href);
        if (target.pathname.replace(/\/+$/, '') !== window.location.pathname.replace(/\/+$/, '')) {
            window.location.replace(target.href);
        }
    })();
    </script>

    @yield('studio')
</div>
@endsection
