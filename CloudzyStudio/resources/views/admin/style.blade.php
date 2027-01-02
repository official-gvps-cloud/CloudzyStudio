@extends('cloudzy-studio::admin.layout')

@section('studio')<input type="hidden" id="cza-tokens-url" value="{{ route('cloudzy.admin.style.tokens') }}">
<input type="hidden" id="cza-preview-tokens-url" value="{{ route('cloudzy.admin.style.preview-tokens') }}">
<form method="POST" action="{{ route('cloudzy.admin.style.save') }}" id="cza-style-form">
    @csrf
    {{-- The Style screen is three panes: the sectioned accordion (left),
         the variable editor below it, and the live preview (right) whose
         toolbar carries Save/Reset and the config import/export. One
         native POST form wraps the fields, so everything still saves
         without JavaScript; the preview actions use form= attributes to
         reach their forms. --}}
    {{-- Shared hidden hints wired through aria-describedby: Side/Sidebar
         mode only affect the sidebar shell (main and guest), so they are
         disabled live while Topbar is selected. --}}
    <span id="cz-sidebar-only-hint" class="cza-visually-hidden">Only applies to the Sidebar layout</span>
    <span id="cz-guest-sidebar-only-hint" class="cza-visually-hidden">Only applies to a Sidebar layout for logged-out visitors</span>
    <div class="cza-style">
        <div class="cza-grid cza-grid--style">
            <div class="cza-style__panel">
                <div class="cza-acc">
                    {{-- Quick: the preset dropdown. Choosing a preset refills
                         the brand inputs below through builder.js; the real
                         radio inputs stay in the markup so the form still
                         POSTs natively without JavaScript. --}}
                    <details class="cza-acc__section" open>
                        <summary class="cza-acc__summary">Quick</summary>
                        <div class="cza-acc__body">
                            @php $activePreset = $presets[$style['preset']] ?? null; @endphp
                            <div class="cza-field">
                                <label>Style preset</label>
                                <details class="cza-picker" data-cz-picker="preset">
                                    <summary class="cza-picker__toggle" data-cz-picker-toggle aria-haspopup="true" aria-expanded="false">
                                        <span class="cza-picker__value" data-cz-picker-value>{{ $activePreset['name'] ?? $style['preset'] }}</span>
                                        <span class="cza-picker__swatches" data-cz-picker-swatches aria-hidden="true">
                                            @if(is_array($activePreset))
                                            @foreach(['primary', 'secondary', 'accent'] as $swatchKey)
                                            <span class="cza-preset__chip" style="background: {{ $activePreset['inputs'][$swatchKey] ?? 'transparent' }}"></span>
                                            @endforeach
                                            @endif
                                        </span>
                                        <span class="cza-picker__caret" aria-hidden="true"></span>
                                    </summary>
                                    <div class="cza-picker__list" data-cz-picker-list>
                                        @foreach($presets as $key => $preset)
                                        <label class="cza-picker__option{{ $style['preset'] === $key ? ' is-selected' : '' }}">
                                            <input type="radio" name="preset" value="{{ $key }}" data-cz-preset data-preset-inputs="{{ json_encode($preset['inputs']) }}" @checked($style['preset'] === $key)>
                                            <span class="cza-preset__name">{{ $preset['name'] }}</span>
                                            <span class="cza-preset__chips" aria-hidden="true">
                                                <span class="cza-preset__chip" style="background: {{ $preset['inputs']['primary'] }}"></span>
                                                <span class="cza-preset__chip" style="background: {{ $preset['inputs']['secondary'] }}"></span>
                                                <span class="cza-preset__chip" style="background: {{ $preset['inputs']['accent'] }}"></span>
                                            </span>
                                        </label>
                                        @endforeach
                                    </div>
                                </details>
                                <span class="cza-hint">A preset refills the brand colours and everything derived from them; your own edits stay until you save.</span>
                            </div>
                        </div>
                    </details>

                    {{-- Brand colours: the four inputs with their server-derived
                         tint/shade scales (display-only, no POST keys). --}}
                    <details class="cza-acc__section" open>
                        <summary class="cza-acc__summary">Brand colours</summary>
                        <div class="cza-acc__body">
                            <div class="cza-grid cza-grid--2">
                                @foreach(['primary' => 'Primary brand', 'secondary' => 'Secondary brand', 'accent' => 'Accent', 'neutral' => 'Neutral base'] as $key => $label)
                                <div class="cza-field">
                                    <label for="cz-input-{{ $key }}">{{ $label }}</label>
                                    <div class="cza-color-row">
                                        <input type="color" value="{{ $style['inputs'][$key] }}" data-cz-color-for="inputs[{{ $key }}]" aria-label="{{ $label }} colour">
                                        <input type="text" id="cz-input-{{ $key }}" name="inputs[{{ $key }}]" value="{{ $style['inputs'][$key] }}" data-cz-quick-input>
                                    </div>
                                    @php $scale = \Modules\Addons\CloudzyStudio\Support\Style::derivedScale($style['inputs'][$key]); @endphp
                                    <div class="cza-scale" role="img" aria-label="{{ $label }} tint and shade scale">
                                        @foreach($scale as $step)
                                        <span class="cza-scale__step" title="{{ $step['label'] }}">
                                            <b style="background: {{ $step['hex'] }}"></b>
                                            <i>{{ $step['label'] }}</i>
                                        </span>
                                        @endforeach
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                    </details>

                    <details class="cza-acc__section">
                        <summary class="cza-acc__summary">Fonts</summary>
                        <div class="cza-acc__body">
                            <div class="cza-grid cza-grid--2">
                                <div class="cza-field">
                                    <label for="cz-input-font-body">Body font</label>
                                    <select name="inputs[font_body]" id="cz-input-font-body" data-cz-quick-input>
                                        @foreach($fonts as $font)
                                        <option value="{{ $font }}" @selected($style['inputs']['font_body'] === $font)>{{ $font }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="cza-field">
                                    <label for="cz-input-font-heading">Heading font</label>
                                    <select name="inputs[font_heading]" id="cz-input-font-heading" data-cz-quick-input>
                                        <option value="same as body" @selected($style['inputs']['font_heading'] === 'same as body')>same as body</option>
                                        @foreach($fonts as $font)
                                        <option value="{{ $font }}" @selected($style['inputs']['font_heading'] === $font)>{{ $font }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    </details>

                    {{-- Shape: the radius base with its derived scale preview,
                         and the shadow generator. The shadow sliders feed the
                         token engine exactly like the other inputs. --}}
                    <details class="cza-acc__section" open>
                        <summary class="cza-acc__summary">Shape</summary>
                        <div class="cza-acc__body">
                            <div class="cza-field">
                                <label for="cz-input-radius">Border radius (base, px)</label>
                                <input type="number" name="inputs[radius_base]" id="cz-input-radius" min="0" max="16" value="{{ $style['inputs']['radius_base'] }}" data-cz-quick-input>
                                @php
                                    $radiusBase = (int) $style['inputs']['radius_base'];
                                    $radiusSteps = [
                                        ['label' => 'sm '.max(2, (int) round($radiusBase * 0.5)).'px', 'value' => max(2, (int) round($radiusBase * 0.5))],
                                        ['label' => 'md '.$radiusBase.'px', 'value' => $radiusBase],
                                        ['label' => 'lg '.max(4, (int) round($radiusBase * 1.75)).'px', 'value' => max(4, (int) round($radiusBase * 1.75))],
                                    ];
                                @endphp
                                <div class="cza-radius-scale" role="img" aria-label="Radius scale preview">
                                    @foreach($radiusSteps as $step)
                                    <span class="cza-radius-scale__chip" style="--cza-radius-preview: {{ $step['value'] }}px">
                                        <b></b>
                                        <i>{{ $step['label'] }}</i>
                                    </span>
                                    @endforeach
                                </div>
                            </div>

                            <div class="cza-shadow-row">
                                <label class="cza-shadow-row__label" for="cz-input-blur">Blur</label>
                                <input type="range" name="inputs[shadow_blur]" id="cz-input-blur" min="8" max="48" value="{{ $style['inputs']['shadow_blur'] }}" data-cz-quick-input data-cz-shadow-unit="px">
                                <output for="cz-input-blur" data-cz-shadow-output>{{ $style['inputs']['shadow_blur'] }}px</output>
                            </div>
                            <div class="cza-shadow-row">
                                <label class="cza-shadow-row__label" for="cz-input-strength">Strength</label>
                                <input type="range" name="inputs[shadow_strength]" id="cz-input-strength" min="2" max="20" value="{{ $style['inputs']['shadow_strength'] }}" data-cz-quick-input data-cz-shadow-unit="%">
                                <output for="cz-input-strength" data-cz-shadow-output>{{ $style['inputs']['shadow_strength'] }}%</output>
                            </div>
                            <div class="cza-shadow-row">
                                <label class="cza-shadow-row__label" for="cz-input-offset">Offset</label>
                                <input type="range" name="inputs[shadow_offset]" id="cz-input-offset" min="1" max="6" value="{{ $style['inputs']['shadow_offset'] }}" data-cz-quick-input data-cz-shadow-unit="px">
                                <output for="cz-input-offset" data-cz-shadow-output>{{ $style['inputs']['shadow_offset'] }}px</output>
                            </div>
                            <div class="cza-field">
                                <label for="cz-input-shadow-hue">Shadow colour</label>
                                <div class="cza-color-row">
                                    <input type="color" value="{{ $style['inputs']['shadow_hue'] !== '' ? $style['inputs']['shadow_hue'] : '#64748B' }}" data-cz-color-for="inputs[shadow_hue]" aria-label="Shadow colour">
                                    <input type="text" id="cz-input-shadow-hue" name="inputs[shadow_hue]" value="{{ $style['inputs']['shadow_hue'] }}" placeholder="Auto (from neutral base)" data-cz-quick-input>
                                </div>
                                <span class="cza-hint">Empty keeps the derived hue: darkened neutral in light mode, black in dark mode.</span>
                            </div>
                        </div>
                    </details>

                    {{-- Layout: the fields that used to live in the sticky
                         toolbar, plus the guest overrides. Same POST names,
                         same sidebar-only disabling, same hint wiring. --}}
                    <details class="cza-acc__section" open>
                        <summary class="cza-acc__summary">Layout</summary>
                        <div class="cza-acc__body">
                            <div class="cza-grid cza-grid--2">
                                <div class="cza-field">
                                    <label for="cz-layout-navigation">Navigation</label>
                                    <select name="layout[navigation]" id="cz-layout-navigation">
                                        <option value="sidebar" @selected($layout['navigation'] === 'sidebar')>Sidebar</option>
                                        <option value="topbar" @selected($layout['navigation'] === 'topbar')>Topbar</option>
                                    </select>
                                </div>
                                <div class="cza-field" data-cz-sidebar-only>
                                    <label for="cz-layout-side">Side</label>
                                    <select name="layout[side]" id="cz-layout-side" aria-describedby="cz-sidebar-only-hint">
                                        <option value="left" @selected($layout['side'] === 'left')>Left</option>
                                        <option value="right" @selected($layout['side'] === 'right')>Right</option>
                                    </select>
                                </div>
                                <div class="cza-field" data-cz-sidebar-only>
                                    <label for="cz-layout-mode">Mode</label>
                                    <select name="layout[mode]" id="cz-layout-mode" aria-label="Sidebar mode" aria-describedby="cz-sidebar-only-hint">
                                        <option value="full" @selected(($layout['mode'] ?? 'full') === 'full')>Full sidebar</option>
                                        <option value="rail" @selected(($layout['mode'] ?? '') === 'rail')>Collapsible rail</option>
                                        <option value="collapsed" @selected(($layout['mode'] ?? '') === 'collapsed')>Collapsed by default</option>
                                        <option value="dual" @selected(($layout['mode'] ?? '') === 'dual')>Dual (rail + menu)</option>
                                    </select>
                                </div>
                                <div class="cza-field">
                                    <label for="cz-layout-density">Density</label>
                                    <select name="layout[density]" id="cz-layout-density">
                                        <option value="comfortable" @selected($layout['density'] === 'comfortable')>Comfortable</option>
                                        <option value="compact" @selected($layout['density'] === 'compact')>Compact</option>
                                    </select>
                                </div>
                                <div class="cza-field">
                                    <label for="cz-layout-footer">Footer</label>
                                    <select name="layout[footer]" id="cz-layout-footer">
                                        <option value="standard" @selected($layout['footer'] === 'standard')>Standard</option>
                                        <option value="minimal" @selected($layout['footer'] === 'minimal')>Minimal</option>
                                    </select>
                                </div>
                                <div class="cza-field">
                                    <label class="cza-check"><input type="hidden" name="layout[condensed]" value="0"><input type="checkbox" name="layout[condensed]" value="1" @checked($layout['condensed'])> Condensed</label>
                                </div>
                                <div class="cza-field">
                                    <label class="cza-check"><input type="hidden" name="layout[boxed]" value="0"><input type="checkbox" name="layout[boxed]" value="1" @checked($layout['boxed'])> Boxed</label>
                                </div>
                            </div>
                            <div class="cza-subsection">
                                <span class="cza-label">Logged-out visitors</span>
                                <p class="cza-subsection__hint">Overrides for guests; "Same as signed-in clients" inherits the main layout.</p>
                                <div class="cza-grid cza-grid--2">
                                    <div class="cza-field">
                                        <label for="cz-layout-guest-navigation">Navigation</label>
                                        <select name="layout[guest_navigation]" id="cz-layout-guest-navigation">
                                            <option value="" @selected(!($layout['guest_navigation'] ?? null))>Same as signed-in clients</option>
                                            <option value="sidebar" @selected(($layout['guest_navigation'] ?? null) === 'sidebar')>Sidebar</option>
                                            <option value="topbar" @selected(($layout['guest_navigation'] ?? null) === 'topbar')>Topbar</option>
                                        </select>
                                    </div>
                                    <div class="cza-field" data-cz-guest-sidebar-only>
                                        <label for="cz-layout-guest-mode">Sidebar mode</label>
                                        <select name="layout[guest_mode]" id="cz-layout-guest-mode" aria-label="Guest sidebar mode" aria-describedby="cz-guest-sidebar-only-hint">
                                            <option value="" @selected(!($layout['guest_mode'] ?? null))>Same as signed-in clients</option>
                                            <option value="full" @selected(($layout['guest_mode'] ?? null) === 'full')>Full sidebar</option>
                                            <option value="rail" @selected(($layout['guest_mode'] ?? null) === 'rail')>Collapsible rail</option>
                                            <option value="collapsed" @selected(($layout['guest_mode'] ?? null) === 'collapsed')>Collapsed by default</option>
                                            <option value="dual" @selected(($layout['guest_mode'] ?? null) === 'dual')>Dual (rail + menu)</option>
                                        </select>
                                    </div>
                                    <div class="cza-field">
                                        <label for="cz-layout-guest-footer">Footer</label>
                                        <select name="layout[guest_footer]" id="cz-layout-guest-footer">
                                            <option value="" @selected(!($layout['guest_footer'] ?? null))>Same as signed-in clients</option>
                                            <option value="standard" @selected(($layout['guest_footer'] ?? null) === 'standard')>Standard</option>
                                            <option value="minimal" @selected(($layout['guest_footer'] ?? null) === 'minimal')>Minimal</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </details>

                    <details class="cza-acc__section">
                        <summary class="cza-acc__summary">Background</summary>
                        <div class="cza-acc__body">
                            <div class="cza-field">
                                <label for="cz-decoration">Background style</label>
                                <select name="decoration" id="cz-decoration" aria-describedby="cz-decoration-hint">
                                    @php $selectedDecoration = $decoration === 'swirl' ? 'contour' : $decoration; @endphp
                                    @foreach($decorationChoices as $choice)
                                    <option value="{{ $choice }}" @selected($selectedDecoration === $choice)>{{ $decorationLabels[$choice] }}</option>
                                    @endforeach
                                </select>
                                <span class="cza-hint" id="cz-decoration-hint">Default keeps the legacy look: aurora on sign-in pages and no theme-wide pattern in the client area. Section backgrounds stay independent.</span>
                            </div>
                        </div>
                    </details>
                </div>

                <div class="cza-card cza-vars-card">
                    <div class="cza-card__head">
                        <div>
                            <h2 class="cza-card__title">Variables</h2>
                            <p class="cza-card__hint">Generated values update as the inputs change. Anything you override is marked and saved as an exception.</p>
                        </div>
                    </div>
                    {{-- The scheme tabs, the group chips and the row filter
                         share one bar pinned under the shell header. The tabs
                         drive both these rows and the preview scheme —
                         builder.js keeps them in sync — and the filter plus
                         chip narrow the rows of the active scheme only. --}}
                    <div class="cza-card__body cza-card--flush">
                        <div class="cza-vars__bar">
                            <div class="cza-seg" data-cz-scheme-toggle role="group" aria-label="Scheme for the variable editor">
                                <button type="button" data-scheme="light" class="is-active" aria-pressed="true">Light</button>
                                <button type="button" data-scheme="dark" aria-pressed="false">Dark</button>
                            </div>
                            <label class="cza-visually-hidden" for="cz-var-search">Filter variables by name or value</label>
                            <input type="search" id="cz-var-search" class="cza-vars__search" data-cz-var-search placeholder="Filter variables…" autocomplete="off" spellcheck="false" aria-describedby="cz-var-count">
                            <span class="cza-vars__count" id="cz-var-count" data-cz-var-count role="status" aria-live="polite"></span>
                        </div>
                        <div class="cza-vars__groups" data-cz-var-groups role="group" aria-label="Filter by token group">
                            <button type="button" data-cz-var-chip="" class="is-active" aria-pressed="true">All <small>{{ count($labels) }}</small></button>
                            @foreach($groups as $group => $keys)
                            <button type="button" data-cz-var-chip="{{ $group }}" aria-pressed="false">{{ $group }} <small>{{ count($keys) }}</small></button>
                            @endforeach
                        </div>
                        <p class="cza-vars__empty" data-cz-var-empty hidden>No variables match the filter.</p>
                        <div class="cza-vars">
                            @foreach(['light', 'dark'] as $scheme)
                            <div data-cz-vars-scheme="{{ $scheme }}" @if($scheme !== 'light') hidden @endif>
                                @foreach($groups as $group => $keys)
                                <details data-cz-var-group="{{ $group }}" @if($loop->first) open @endif>
                                    <summary>{{ $group }}<small class="cza-vars__group-count">{{ count($keys) }}</small></summary>
                                    @foreach($keys as $token)
                                    @php
                                        $value = $style['tokens'][$scheme][$token] ?? '';
                                        $genValue = $generated[$scheme][$token] ?? '';
                                        $isModified = trim($value) !== trim($genValue);
                                        $isColor = in_array($token, $colorKeys, true);
                                        $hex = \Modules\Addons\CloudzyStudio\Support\Palette::normalize($value);
                                    @endphp
                                    <div class="cza-var {{ $isModified ? 'is-modified' : '' }}" data-cz-var data-token="{{ $token }}" data-scheme="{{ $scheme }}" data-generated="{{ $genValue }}">
                                        <span class="cza-var__label">{{ $labels[$token] ?? $token }}<small>{{ $token }}</small></span>
                                        @if($isColor && $hex !== null)
                                        <input type="color" value="{{ $hex }}" data-cz-color-for="overrides[{{ $scheme }}][{{ $token }}]" aria-label="{{ $labels[$token] }} colour picker">
                                        @endif
                                        <input type="text" name="overrides[{{ $scheme }}][{{ $token }}]" value="{{ $value }}" data-cz-token-input>
                                        <button type="button" class="cza-var__reset" data-cz-var-reset title="Reset to generated value" aria-label="Reset {{ $labels[$token] ?? $token }}">↺</button>
                                    </div>
                                    @endforeach
                                </details>
                                @endforeach
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="cza-card">
                    <div class="cza-card__head">
                        <div>
                            <h2 class="cza-card__title">Dark mode</h2>
                            <p class="cza-card__hint">The client area's light/dark toggle. Its two colour sets are the Light and Dark variables above.</p>
                        </div>
                    </div>
                    <div class="cza-card__body">
                        {{-- Form-associated fields: the form itself lives outside
                             #cza-style-form (forms cannot nest). --}}
                        <label class="cza-check">
                            <input type="hidden" name="dark_mode_enabled" value="0" form="cza-darkmode-form">
                            <input type="checkbox" name="dark_mode_enabled" value="1" form="cza-darkmode-form" @checked($darkModeEnabled ?? false)>
                            Show the dark-mode toggle in the client area
                        </label>
                        <div style="margin-top:12px;">
                            <button type="submit" class="cza-btn cza-btn--ghost cza-btn--sm" form="cza-darkmode-form">Save dark mode</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="cza-style__stage">
                <div class="cza-preview" data-cz-preview data-device="desktop">
                    <div class="cza-preview__bar">
                        <div class="cza-preview__pages" data-cz-preview-pages data-base-url="{{ route('cloudzy.admin.style.preview', ['page' => 'dashboard']) }}">
                            @foreach(['dashboard' => 'Dashboard', 'services' => 'Services', 'invoice' => 'Invoice', 'store' => 'Store', 'storefront' => 'Guest storefront', 'login' => 'Sign-in'] as $page => $label)
                            <button type="button" data-page="{{ $page }}" @if($loop->first) class="is-active" @endif>{{ $label }}</button>
                            @endforeach
                        </div>
                        <span class="cza-preview__url" data-cz-preview-url>{{ route('cloudzy.admin.style.preview', ['page' => 'dashboard']) }}</span>
                        <div class="cza-seg" data-cz-device-toggle role="group" aria-label="Preview device">
                            <button type="button" data-device="desktop" class="is-active" aria-pressed="true">Desktop</button>
                            <button type="button" data-device="mobile" aria-pressed="false">Mobile</button>
                        </div>
                        <div class="cza-preview__actions">
                            <span class="cza-pill cza-pill--warn" data-cz-dirty-pill hidden>Unsaved changes</span>
                            <details class="cza-menu">
                                <summary class="cza-btn cza-btn--ghost" aria-haspopup="true">Config</summary>
                                <div class="cza-menu__body cza-menu__body--config">
                                    <a class="cza-menu__link" href="{{ route('cloudzy.admin.style.export') }}">Export style config (.json)</a>
                                    <span class="cza-menu__hint">Import a config exported from this screen:</span>
                                    {{-- Form-associated: the file input and its submit
                                         belong to #cza-import-form, a sibling of the
                                         main form (forms cannot nest). A submit
                                         INPUT rather than a button, so the menu
                                         body's `all: unset` item styling (aimed
                                         at plain buttons) leaves the .cza-btn
                                         look alone. --}}
                                    <input type="file" name="import_file" accept=".json,application/json" form="cza-import-form" required aria-label="Style configuration file">
                                    <input type="submit" class="cza-btn cza-btn--sm" form="cza-import-form" value="Import config">
                                </div>
                            </details>
                            <button type="submit" class="cza-btn" form="cza-style-form">Save style</button>
                            <button type="submit" class="cza-btn cza-btn--ghost" form="cza-reset-form">Reset</button>
                        </div>
                    </div>
                    <div class="cza-preview__frame">
                        {{-- height="420" is only the no-CSS fallback floor; the
                             stylesheet owns the real sizing (the CSS min-height
                             must beat this attribute, which it does via
                             height: 100%). --}}
                        <iframe
                            src="{{ route('cloudzy.admin.style.preview', ['page' => 'dashboard']) }}"
                            title="Style preview"
                            loading="lazy"
                            referrerpolicy="same-origin"
                            data-cz-preview-frame
                            height="420"
                        ></iframe>
                    </div>
                </div>
                <p class="cza-note" style="margin-top:10px;">
                    @if($themeActive ?? true)
                    The preview renders the theme's own classes with your saved style; edits apply live, then Save persists them for the whole client area. The Guest storefront page previews the logged-out layout through the full shell, and Sign-in previews the logged-out auth screen.
                    @else
                    Activate the Cloudzy theme to preview here — the builder still saves, but the live panel needs the theme.
                    @endif
                </p>
            </div>
        </div>
    </div>
</form>

<form method="POST" action="{{ route('cloudzy.admin.style.reset') }}" id="cza-reset-form" data-cz-confirm="Reset the style to the shipped Clearwater look? Overrides, layout, and background style return to defaults.">
    @csrf
</form>

<form method="POST" action="{{ route('cloudzy.admin.style.darkmode') }}" id="cza-darkmode-form">
    @csrf
</form>

<form method="POST" action="{{ route('cloudzy.admin.style.import') }}" id="cza-import-form" enctype="multipart/form-data">
    @csrf
</form>
@endsection

@push('scripts')
    <script src="{{ route('cloudzy.asset', ['asset' => 'builder.js']) }}?v={{ \Modules\Addons\CloudzyStudio\CloudzyStudioModule::ASSET_VERSION }}" defer></script>
@endpush
