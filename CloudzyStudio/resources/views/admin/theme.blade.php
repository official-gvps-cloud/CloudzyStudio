@extends('cloudzy-studio::admin.layout')

@section('studio')
@php
    $activeTab = 'theme';
@endphp

<div class="cza-card">
    <div class="cza-card__head">
        <div>
            <h2 class="cza-card__title">Installed themes</h2>
            <p class="cza-card__hint">Only full administrators can upload or delete themes. Activating a theme other than Cloudzy returns Setup → Appearance to PNLCS.</p>
        </div>
        <span class="cza-pill cza-pill--ok">{{ count($themes) }} installed</span>
    </div>
    <div class="cza-card__body">
        @if(empty($themes))
            <p class="cza-note">No themes found under themes/.</p>
        @else
        <div class="cza-theme-grid">
            @foreach($themes as $slug => $theme)
            <div class="cza-theme-card {{ $theme->isActive ? 'is-active' : '' }}">
                <div class="cza-theme-card__shot">
                    @if($theme->screenshot !== '')
                        <img src="{{ $theme->screenshot }}" alt="{{ $theme->name }}">
                    @else
                        <span class="cza-note">no preview</span>
                    @endif
                </div>
                <div class="cza-theme-card__body">
                    <div class="cza-theme-card__title">
                        {{ $theme->name }}
                        @if($theme->isActive)
                            <span class="cza-pill cza-pill--ok">Active</span>
                        @elseif($theme->isBuiltin)
                            <span class="cza-pill">Built-in</span>
                        @endif
                    </div>
                    <div class="cza-note">v{{ $theme->version }} · {{ $theme->author }}</div>
                    @if($theme->description !== '')
                    <p class="cza-theme-card__desc">{{ $theme->description }}</p>
                    @endif
                    <div class="cza-theme-card__actions">
                        @if(! $theme->isActive)
                        <form method="POST" action="{{ route('cloudzy.admin.theme.activate') }}">
                            @csrf
                            <input type="hidden" name="slug" value="{{ $slug }}">
                            <button type="submit" class="cza-btn cza-btn--sm">Activate</button>
                        </form>
                        @endif
                        <a href="{{ route('cloudzy.admin.theme.download', ['slug' => $slug]) }}" class="cza-btn cza-btn--ghost cza-btn--sm">Download</a>
                        @if($fullAdmin && ! $theme->isActive && ! $theme->isBuiltin)
                        <form method="POST" action="{{ route('cloudzy.admin.theme.delete') }}">
                            @csrf
                            <input type="hidden" name="slug" value="{{ $slug }}">
                            <label><input type="checkbox" name="confirm_delete" value="1" required> Permanently delete {{ $theme->name }}</label>
                            <button type="submit" class="cza-btn cza-btn--danger cza-btn--sm">Delete</button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </div>
</div>

@if($fullAdmin)
<div class="cza-card" style="margin-top:16px; max-width:640px;">
    <div class="cza-card__head">
        <div>
            <h2 class="cza-card__title">Upload a theme</h2>
            <p class="cza-card__hint">A ZIP containing a theme.json. Requires a full administrator account, as in PNLCS.</p>
        </div>
    </div>
    <div class="cza-card__body">
        <form method="POST" action="{{ route('cloudzy.admin.theme.install') }}" enctype="multipart/form-data">
            @csrf
            <div class="cza-field">
                <label for="cz-theme-zip">Theme ZIP</label>
                <input type="file" name="theme_zip" id="cz-theme-zip" accept=".zip">
                <span class="cza-hint">Up to 20 MB.</span>
            </div>
            <div style="margin-top:12px;">
                <button type="submit" class="cza-btn">Upload &amp; install</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
