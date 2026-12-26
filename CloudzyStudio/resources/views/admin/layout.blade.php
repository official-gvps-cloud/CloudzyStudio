@extends('admin.layouts.app')

@section('title', 'Cloudzy Studio')

@php
    // Cache-busting version for the asset route (max-age=3600 answers).
    $assetVersion = \Modules\Addons\CloudzyStudio\CloudzyStudioModule::VERSION;
    $version = $assetVersion;
@endphp

@section('content')
{{-- The core admin layout has no styles stack: the link prints here, in
     the body, exactly as the 1.0 layout did. The ?v= busts browser caches
     after a deploy — the asset route answers with max-age=3600. --}}
<link rel="stylesheet" href="{{ route('cloudzy.asset', ['asset' => 'admin.css']) }}?v={{ $assetVersion }}">
<div class="cza">
    <div class="cza-header">
        <div class="cza-brand">
            <span class="cza-brand__mark">C</span>
            <div>
                <h1 class="cza-brand__title">Cloudzy Studio</h1>
                <div class="cza-brand__sub">Style, homepage and brand for the Cloudzy theme · v{{ $version }}</div>
            </div>
        </div>
        <div>
            @if(($themeActive ?? true) === false)
                <span class="cza-pill cza-pill--warn">Cloudzy theme not active</span>
            @else
                <span class="cza-pill cza-pill--ok">Cloudzy theme active</span>
            @endif
        </div>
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

    <nav class="cza-tabs" aria-label="Cloudzy Studio">
        <a href="{{ route('cloudzy.admin.overview') }}" @if(($activeTab ?? '') === 'style') class="is-active" @endif>Style</a>
        <a href="{{ route('cloudzy.admin.website') }}" @if(($activeTab ?? '') === 'website') class="is-active" @endif>Website</a>
        <a href="{{ route('cloudzy.admin.brand') }}" @if(($activeTab ?? '') === 'brand') class="is-active" @endif>Brand</a>
        <a href="{{ route('cloudzy.admin.theme') }}" @if(($activeTab ?? '') === 'theme') class="is-active" @endif>Theme</a>
        <a href="{{ route('cloudzy.admin.library') }}" @if(($activeTab ?? '') === 'library') class="is-active" @endif>Library</a>
    </nav>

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
