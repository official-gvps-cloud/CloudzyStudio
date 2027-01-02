@extends('cloudzy-studio::admin.layout')

@section('studio')
@php
    $activeTab = 'emails';
    $v = \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION;
    $types = \Modules\Addons\CloudzyStudio\Support\EmailTemplates::TYPES;
    // The stored type is shown as-is even when the catalogue does not know
    // it (the select gains a "kept as saved" option) — a save that does not
    // intend to change it must never silently rewrite it.
    $selectedType = $selected
        ? (trim((string) $selected->type) !== '' ? trim((string) $selected->type) : 'general')
        : 'general';
    $czMailConfig = [
        'csrf' => csrf_token(),
        'previewDraftUrl' => $selected ? route('cloudzy.admin.emails.preview-draft', $selected) : '',
        'historyUrl' => $selected ? route('cloudzy.admin.emails.history', $selected) : '',
        'restoreUrl' => $selected ? route('cloudzy.admin.emails.history.restore', ['template' => $selected, 'id' => 'ID']) : '',
        'fields' => $fields,
    ];
@endphp

{{-- Screen-specific skin. The asset route answers stateless and public;
     the screen itself is behind the admin guards. --}}
<link rel="stylesheet" href="{{ route('cloudzy.asset', ['asset' => 'emails.css']) }}?v={{ $v }}">

<div class="cza-mail">

    {{-- ── Page header: title, one-line description, language, classic link ── --}}
    <div class="cza-mail__header">
        <div class="cza-mail__header-main">
            <h2 class="cza-mail__title">Email templates</h2>
            <p class="cza-mail__subtitle">
                The same templates PNLCS sends its order, invoice, service and support mail with.
                Editing here writes the rows the core mail pipeline reads — nothing is sent from this screen.
            </p>
        </div>
        <div class="cza-mail__header-tools">
            <form method="GET" action="{{ url()->current() }}" class="cza-mail__lang">
                <label class="cza-label" for="cz-mail-lang">Language</label>
                <select name="lang" id="cz-mail-lang" data-cz-mail-autosubmit>
                    @foreach($languages as $lang)
                        <option value="{{ $lang->code }}" @selected($lang->code === $selectedLang)>{{ $lang->native_name ?? $lang->name }} ({{ $lang->code }})</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="cza-btn cza-btn--ghost cza-btn--sm">Show</button></noscript>
            </form>
            <a class="cza-btn cza-btn--ghost cza-btn--sm"
               href="{{ url('admin/config/email-templates') }}?lang={{ $selectedLang }}"
               title="The classic PNLCS email templates screen">Classic screen</a>
        </div>
    </div>

    @if(session('success'))
        <div class="cza-flash cza-flash--ok">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="cza-flash cza-flash--error">{{ session('error') }}</div>
    @endif

    @if($templates->isEmpty())
        <div class="cza-card"><div class="cza-card__body cza-mail__empty">No email templates for this language yet.</div></div>
    @else
    <div class="cza-mail__grid">

        {{-- ── Template list ─────────────────────────────────────────── --}}
        <aside class="cza-card cza-mail__list" aria-label="Templates">
            <div class="cza-mail__list-head">
                <input type="search" data-cz-mail-search placeholder="Filter templates…" aria-label="Filter templates">
                <span class="cza-mail__count" data-cz-mail-count>{{ $templates->count() }} {{ $templates->count() === 1 ? 'template' : 'templates' }}</span>
            </div>
            <nav class="cza-mail__groups">
                @foreach($types as $type)
                    @if(! empty($groups[$type]))
                    <div class="cza-mail__group">
                        <h3 class="cza-mail__group-title">
                            <span>{{ \Modules\Addons\CloudzyStudio\Support\EmailTemplates::typeLabel($type) }}</span>
                            <span class="cza-mail__group-count">{{ count($groups[$type]) }}</span>
                        </h3>
                        @foreach($groups[$type] as $tpl)
                        <a class="cza-mail__row {{ ($selected->id ?? null) === $tpl->id ? 'is-active' : '' }}"
                           href="?lang={{ $selectedLang }}&edit={{ $tpl->id }}"
                           data-name="{{ mb_strtolower($tpl->name.' '.$tpl->subject) }}">
                            <span class="cza-mail__row-name">{{ $tpl->name }}</span>
                            <span class="cza-mail__badges">
                                @if($tpl->custom)<span class="cza-pill cza-pill--ok">custom</span>@endif
                                @if($tpl->disabled)<span class="cza-pill cza-pill--warn">off</span>@endif
                                @if($tpl->plaintext)<span class="cza-pill">plain</span>@endif
                            </span>
                        </a>
                        @endforeach
                    </div>
                    @endif
                @endforeach
            </nav>
        </aside>

        {{-- ── Editor + preview ──────────────────────────────────────── --}}
        @if($selected)
        <section class="cza-mail__main">
            <div class="cza-card cza-mail__editor">
                <div class="cza-mail__editor-head">
                    <div class="cza-mail__editor-title">
                        <h2 class="cza-card__title">{{ $selected->name }}</h2>
                        <div class="cza-mail__badges">
                            <span class="cza-pill">{{ \Modules\Addons\CloudzyStudio\Support\EmailTemplates::typeLabel($selectedType) }}</span>
                            @if($selected->custom)<span class="cza-pill cza-pill--ok">custom</span>@endif
                            @if($selected->disabled)<span class="cza-pill cza-pill--warn">off</span>@endif
                            @if($selected->plaintext)<span class="cza-pill">plain</span>@endif
                        </div>
                    </div>
                    <p class="cza-card__hint">
                        @if($selected->custom)
                            <strong>Your wording replaces the built-in design.</strong>
                        @else
                            The built-in design is sent; this wording applies once you change the body and save.
                        @endif
                    </p>
                </div>
                <div class="cza-mail__editor-body">
                    <form method="POST" action="{{ route('cloudzy.admin.emails.save', $selected) }}" data-cz-mail-form>
                        @csrf

                        <div class="cza-mail__section">
                            <div class="cza-grid cza-grid--2">
                                <div class="cza-field">
                                    <label for="cz-mail-type">Type</label>
                                    <select name="type" id="cz-mail-type">
                                        @foreach($types as $type)
                                            <option value="{{ $type }}" @selected($type === $selectedType)>{{ \Modules\Addons\CloudzyStudio\Support\EmailTemplates::typeLabel($type) }} ({{ $type }})</option>
                                        @endforeach
                                        {{-- A stored type the catalogue does not know keeps its value: the
                                             option posts it back untouched, so a save that did not intend to
                                             change the type never silently rewrites it (resolveType keeps it). --}}
                                        @if(! in_array($selectedType, $types))
                                            <option value="{{ $selectedType }}" selected>Unknown (kept as saved) ({{ $selectedType }})</option>
                                        @endif
                                    </select>
                                    <span class="cza-hint">Client contacts choose which kinds they receive, by this type.</span>
                                </div>
                                <div class="cza-field">
                                    <label for="cz-mail-subject">Subject</label>
                                    <input type="text" name="subject" id="cz-mail-subject" value="{{ old('subject', $selected->subject) }}" maxlength="{{ \Modules\Addons\CloudzyStudio\Support\EmailTemplates::MAX_SUBJECT }}" data-cz-mail-subject>
                                    <span class="cza-hint">Merge fields in braces — the chips under the body insert them into the focused field.</span>
                                </div>
                            </div>
                        </div>

                        <div class="cza-mail__section cza-mail__body-section">
                            <div class="cza-mail__section-head">
                                <div class="cza-mail__body-title">
                                    <span class="cza-label">Body</span>
                                    <div class="cza-seg cza-mail__mode" role="group" aria-label="Body editing mode">
                                        <button type="button" class="is-active" data-cz-mail-mode="blocks" aria-pressed="true">Blocks</button>
                                        <button type="button" data-cz-mail-mode="source" aria-pressed="false">Source</button>
                                    </div>
                                </div>
                                <p class="cza-hint cza-mail__markdown-hint">
                                    <code>## Heading</code> · blank line = new paragraph · <code>[Label](https://url)</code> = button · <code>---</code> = divider. A line starting with a space stays plain text.
                                </p>
                            </div>

                            <div class="cza-mail__blocks" data-cz-mail-blocks hidden></div>

                            <div class="cza-mail__block-add" data-cz-mail-block-controls hidden>
                                <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-cz-mail-add="heading">+ Heading</button>
                                <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-cz-mail-add="paragraph">+ Paragraph</button>
                                <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-cz-mail-add="button">+ Button</button>
                                <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-cz-mail-add="divider">+ Divider</button>
                            </div>

                            <div class="cza-mail__source" data-cz-mail-source>
                                <label class="cza-visually-hidden" for="cz-mail-message">Body source (Markdown)</label>
                                <textarea name="message" id="cz-mail-message" rows="14" data-cz-mail-message maxlength="{{ \Modules\Addons\CloudzyStudio\Support\EmailTemplates::MAX_MESSAGE }}">{{ old('message', $selected->message) }}</textarea>
                            </div>

                            <div class="cza-mail__chips-row">
                                <span class="cza-label">Merge fields</span>
                                <div class="cza-mail__chips" data-cz-mail-chips aria-label="Merge fields — click to insert">
                                    {{-- An unknown stored type shows the common set: the JS re-renders these
                                         chips from config.fields when the type select changes. --}}
                                    @foreach($fields[$selectedType] ?? \Modules\Addons\CloudzyStudio\Support\EmailTemplates::COMMON_FIELDS as $field => $label)
                                        <button type="button" class="cza-mail__chip" data-insert="{{ '{'.$field.'}' }}" title="{{ $label }}">{{ '{'.$field.'}' }}</button>
                                    @endforeach
                                </div>
                            </div>
                            <span class="cza-hint cza-mail__unresolved" data-cz-mail-unresolved hidden></span>
                        </div>

                        <div class="cza-mail__section">
                            <div class="cza-grid cza-grid--2">
                                <div class="cza-field">
                                    <label for="cz-mail-from-name">From name <span class="cza-hint">(empty = site default: {{ $fromName }})</span></label>
                                    <input type="text" name="from_name" id="cz-mail-from-name" value="{{ old('from_name', $selected->from_name) }}" maxlength="{{ \Modules\Addons\CloudzyStudio\Support\EmailTemplates::MAX_FROM_NAME }}">
                                </div>
                                <div class="cza-field">
                                    <label for="cz-mail-from-email">From address <span class="cza-hint">(empty = site default: {{ $fromEmail }})</span></label>
                                    <input type="email" name="from_email" id="cz-mail-from-email" value="{{ old('from_email', $selected->from_email) }}" maxlength="{{ \Modules\Addons\CloudzyStudio\Support\EmailTemplates::MAX_FROM_EMAIL }}">
                                </div>
                            </div>

                            <div class="cza-field">
                                <label for="cz-mail-copy-to">Send a copy to</label>
                                <input type="text" name="copy_to" id="cz-mail-copy-to" value="{{ old('copy_to', $selected->copy_to) }}" maxlength="{{ \Modules\Addons\CloudzyStudio\Support\EmailTemplates::MAX_COPY_TO }}" placeholder="billing@example.com; archive@example.com">
                                <span class="cza-hint">Blind copies, comma or semicolon separated. This template adds its own copies on top of Setup → General → Mail.</span>
                            </div>

                            <div class="cza-mail__toggles">
                                <label class="cza-check">
                                    <input type="hidden" name="disabled" value="0">
                                    <input type="checkbox" name="disabled" value="1" @checked(old('disabled', $selected->disabled ? '1' : '0') === '1')>
                                    Switch this template off (its mail is not sent — except the few PNLCS must never suppress, like password resets)
                                </label>
                                <label class="cza-check">
                                    <input type="hidden" name="plaintext" value="0">
                                    <input type="checkbox" name="plaintext" value="1" @checked(old('plaintext', $selected->plaintext ? '1' : '0') === '1')>
                                    Send the custom body as plain text only
                                </label>
                            </div>
                        </div>

                        <div class="cza-mail__actions">
                            <button type="button" class="cza-btn cza-btn--ghost" data-cz-mail-history>
                                History
                                <span class="cza-mail__count" data-cz-mail-history-count @if($historyCount === 0) hidden @endif>{{ $historyCount }}</span>
                            </button>
                            <span class="cza-mail__actions-gap"></span>
                            <button type="button" class="cza-btn cza-btn--ghost" data-cz-mail-preview>Update preview</button>
                            <button type="submit" class="cza-btn cza-btn--primary">Save template</button>
                        </div>
                    </form>

                    @if($selected->custom)
                    <form method="POST" action="{{ route('cloudzy.admin.emails.reset', $selected) }}" data-cz-mail-reset class="cza-mail__reset">
                        @csrf
                        <button type="submit" class="cza-btn cza-btn--danger cza-btn--sm">Use the built-in design again</button>
                        <span class="cza-hint">Your wording stays stored, but PNLCS sends its designed email instead.</span>
                    </form>
                    @endif
                </div>
            </div>

            <div class="cza-card cza-mail__preview">
                <div class="cza-card__head">
                    <div>
                        <h2 class="cza-card__title">Preview</h2>
                        <p class="cza-card__hint">Sample data in the site's branding. <strong>Nothing is sent</strong> — the preview runs the same rendering and merge rules as the real pipeline.</p>
                    </div>
                </div>
                <div class="cza-card__body">
                    <iframe class="cza-mail__frame" data-cz-mail-frame
                            src="{{ route('cloudzy.admin.emails.preview', $selected) }}"
                            sandbox="" referrerpolicy="no-referrer" loading="lazy"
                            title="Email preview (sample data)"></iframe>
                </div>
            </div>

            {{-- History popover: rows come from the history endpoint on open, so a
                 restore followed by re-opening never shows a stale list. --}}
            <div class="cza-mail__history" data-cz-mail-history-panel hidden>
                <div class="cza-mail__history-panel" role="dialog" aria-modal="true" aria-label="Template history">
                    <div class="cza-mail__history-head">
                        <strong>History</strong>
                        <button type="button" class="cza-btn cza-btn--ghost cza-btn--sm" data-cz-mail-close-history>Close</button>
                    </div>
                    <p class="cza-note">Snapshots of this template before each save that changed the subject or body, and before each restore. Restoring one saves the current wording to History first, so it stays reversible.</p>
                    <p class="cza-hint cza-mail__history-status" data-cz-mail-history-status hidden></p>
                    <div class="cza-mail__history-list" data-cz-mail-history-list></div>
                </div>
            </div>
        </section>
        @endif
    </div>
    @endif
</div>

{{-- Editor behaviour: the block builder <-> markdown sync, chips insert into
     the focused field, the filter narrows the list, the preview posts the
     draft and History lists/restores snapshots. Config travels as JSON so
     the script stays free of Blade. --}}
<script type="application/json" id="cz-mail-config">{!! json_encode($czMailConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ route('cloudzy.asset', ['asset' => 'email-templates.js']) }}?v={{ $v }}" defer></script>
@endsection
