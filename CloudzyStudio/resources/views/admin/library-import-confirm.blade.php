@extends('cloudzy-studio::admin.layout')

@section('studio')
@php
    $activeTab = 'library';
    $action = match ($kind) {
        'page' => route('cloudzy.admin.library.pages.import.confirm'),
        'section' => route('cloudzy.admin.library.sections.import.confirm'),
        default => route('cloudzy.admin.library.import.confirm'),
    };
@endphp
<div class="cza-card" style="max-width:720px;margin:0 auto;">
    <div class="cza-card__head">
        <div>
            <h2 class="cza-card__title">Confirm replacement</h2>
            <p class="cza-card__hint">The imported {{ $kind === 'full' ? 'configuration' : $kind.' “'.$name.'”' }} conflicts with existing saved data. Confirming replaces matching data; no changes have been made yet.</p>
        </div>
    </div>
    <div class="cza-card__body">
        <form method="POST" action="{{ $action }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <label class="cza-row" style="align-items:center;margin-bottom:14px;">
                <input type="checkbox" name="confirm_replace" value="1" required>
                <span>I understand this import will replace existing data.</span>
            </label>
            <div class="cza-row">
                <button type="submit" class="cza-btn cza-btn--danger">Confirm import</button>
                <a href="{{ route('cloudzy.admin.library') }}" class="cza-btn cza-btn--ghost">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
