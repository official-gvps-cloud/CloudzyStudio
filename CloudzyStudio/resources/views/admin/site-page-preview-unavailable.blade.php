@extends('cloudzy-studio::admin.layout')

@section('studio')
@php $activeTab = 'pages'; @endphp

<div class="cza-card" style="max-width:720px;margin:0 auto;">
    <div class="cza-card__head">
        <div>
            <h2 class="cza-card__title">Preview unavailable</h2>
            <p class="cza-card__hint">
                The preview renders the page through the Cloudzy theme, and the Cloudzy theme is not the
                active theme right now. Nothing was saved or published.
            </p>
        </div>
    </div>
    <div class="cza-card__body">
        <p class="cza-note" style="margin-bottom:14px;">
            Activate the Cloudzy theme (Studio → Theme), then run Preview again from the
            {{ $entry['label'] ?? 'page' }} editor.
        </p>
        <div class="cza-row">
            <a href="{{ route('cloudzy.admin.pages.edit', ['key' => $entry['key'] ?? 'about']) }}" class="cza-btn cza-btn--ghost">Back to the editor</a>
            <a href="{{ route('cloudzy.admin.theme') }}" class="cza-btn">Theme settings</a>
        </div>
    </div>
</div>
@endsection
