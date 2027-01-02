{{-- Cloudzy Studio page preview: the posted (unsaved) payload rendered in the
     exact chrome the public page uses. legal.layout is PNLCS core; with the
     Cloudzy theme active its sections.styles include loads website.css, so
     the freeform widgets paint with the active tokens, same as the real
     page. Admin-only (route group), POST-only, and no-store: a draft never
     becomes a shareable, cacheable URL. --}}
@php
    $czEdit = false;
    $czDocument = is_array($czPayload['document'] ?? null) ? $czPayload['document'] : ['schema' => 1, 'sections' => []];
    // page.document's widgets read the welcome view vars; the controller
    // passes the same catalogue the homepage preview does, so a hosting-plans
    // widget paints real plans here exactly like on the published page.
    $products = $czProducts ?? collect();
    $domainPricing = $czDomainPricing ?? collect();
    $apps = $czApps ?? [];
    $currency = $czCurrency ?? null;
@endphp
@extends('legal.layout')

@section('legal-title', $czTitle)
@section('legal-description', $czDescription)

@section('legal-content')
    {{-- The core legal layout exposes no style stack; the banner rules live
         in this plain style block instead. --}}
    <style>
        .czsp-preview-banner {
            border: 1px dashed var(--legal-accent);
            background: var(--legal-hover);
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 13.5px;
            color: var(--legal-ink);
            margin-bottom: 22px;
        }
        .czsp-preview-banner a { color: var(--legal-link); }
    </style>
    <div class="legal-crumb">
        <span>Cloudzy Studio preview</span>
        &rsaquo; {{ $entry['label'] }}
    </div>
    <div class="czsp-preview-banner">
        Preview of unsaved edits — use “Save page” in the editor to publish. <a href="{{ url($entry['path']) }}" target="_blank" rel="noopener">Open the live page</a>
    </div>
    @if(empty($czDocument['sections']))
        <div class="legal-note">
            <p style="margin:0">This page has no sections yet. Add content in the editor, or leave the override empty to keep the shipped PNLCS page.</p>
        </div>
    @else
        <div class="czsp-preview-page">
            @include('page.document', ['czPage' => $czDocument, 'czEdit' => false])
        </div>
    @endif
@endsection
