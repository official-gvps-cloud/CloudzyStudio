@extends('cloudzy-studio::admin.layout')

@section('studio')
<input type="hidden" id="cza-tokens-url" value="{{ route('cloudzy.admin.style.tokens') }}">
<input type="hidden" id="cza-preview-tokens-url" value="{{ route('cloudzy.admin.style.preview-tokens') }}">
<form method="POST" action="{{ route('cloudzy.admin.style.save') }}" id="cza-style-form">
    @csrf
    {{-- Scheme tabs drive both the variables panel and the preview. --}}
    {{-- Layout toolbar: one compact strip. Labels sit inline before their
         controls and every control shares a 36px baseline; the fields are
         grouped (shell, display, page) so flex-wrap moves whole groups and
         never strands a label from its control. Side/Sidebar mode only
         affect the sidebar shell, so they are disabled live while Topbar is
         selected, with a shared hidden hint wired via aria-describedby. --}}
    <span id="cz-sidebar-only-hint" class="cza-visually-hidden">Only applies to the Sidebar layout</span>
    <div class="cza-toolbar">
        <div class="cza-toolbar__group" role="group" aria-label="Navigation and layout">
            <div class="cza-toolbar__field">
                <label class="cza-toolbar__label" for="cz-layout-navigation">Navigation</label>
                <select name="layout[navigation]" id="cz-layout-navigation">
                    <option value="sidebar" @selected($layout['navigation'] === 'sidebar')>Sidebar</option>
                    <option value="topbar" @selected($layout['navigation'] === 'topbar')>Topbar</option>
                </select>
            </div>
            <div class="cza-toolbar__field" data-cz-sidebar-only>
                <label class="cza-toolbar__label" for="cz-layout-side">Side</label>
                <select name="layout[side]" id="cz-layout-side" aria-describedby="cz-sidebar-only-hint">
                    <option value="left" @selected($layout['side'] === 'left')>Left</option>
                    <option value="right" @selected($layout['side'] === 'right')>Right</option>
                </select>
            </div>
            <div class="cza-toolbar__field" data-cz-sidebar-only>
                <label class="cza-toolbar__label" for="cz-layout-mode">Mode</label>
                <select name="layout[mode]" id="cz-layout-mode" aria-label="Sidebar mode" aria-describedby="cz-sidebar-only-hint">
                    <option value="full" @selected(($layout['mode'] ?? 'full') === 'full')>Full sidebar</option>
                    <option value="rail" @selected(($layout['mode'] ?? '') === 'rail')>Collapsible rail</option>
                    <option value="collapsed" @selected(($layout['mode'] ?? '') === 'collapsed')>Collapsed by default</option>
                    <option value="dual" @selected(($layout['mode'] ?? '') === 'dual')>Dual (rail + menu)</option>
                </select>
            </div>
        </div>
        <div class="cza-toolbar__group" role="group" aria-label="Display density">
            <div class="cza-toolbar__field">
                <label class="cza-toolbar__label" for="cz-layout-density">Density</label>
                <select name="layout[density]" id="cz-layout-density">
                    <option value="comfortable" @selected($layout['density'] === 'comfortable')>Comfortable</option>
                    <option value="compact" @selected($layout['density'] === 'compact')>Compact</option>
                </select>
            </div>
            <div class="cza-toolbar__field cza-toolbar__field--check">
                <label class="cza-check"><input type="hidden" name="layout[condensed]" value="0"><input type="checkbox" name="layout[condensed]" value="1" @checked($layout['condensed'])> Condensed</label>
            </div>
        </div>
        <div class="cza-toolbar__group" role="group" aria-label="Page footer and width">
            <div class="cza-toolbar__field">
                <label class="cza-toolbar__label" for="cz-layout-footer">Footer</label>
                <select name="layout[footer]" id="cz-layout-footer">
                    <option value="standard" @selected($layout['footer'] === 'standard')>Standard</option>
                    <option value="minimal" @selected($layout['footer'] === 'minimal')>Minimal</option>
                </select>
            </div>
            <div class="cza-toolbar__field cza-toolbar__field--check">
                <label class="cza-check"><input type="hidden" name="layout[boxed]" value="0"><input type="checkbox" name="layout[boxed]" value="1" @checked($layout['boxed'])> Boxed</label>
            </div>
        </div>
        <span class="cza-toolbar__spacer"></span>
        <div class="cza-toolbar__actions">
            <div class="cza-seg" data-cz-scheme-toggle role="group" aria-label="Color scheme">
                <button type="button" data-scheme="light" class="is-active" aria-pressed="true">Light</button>
                <button type="button" data-scheme="dark" aria-pressed="false">Dark</button>
            </div>
            <button type="submit" class="cza-btn">Save style</button>
            <button type="submit" class="cza-btn cza-btn--ghost" form="cza-reset-form">Reset</button>
        </div>
    </div>

    <div class="cza-grid cza-grid--style">
        <div>
            <div class="cza-card">
                <div class="cza-card__head">
                    <div>
                        <h2 class="cza-card__title">Quick</h2>
                        <p class="cza-card__hint">Pick a starting style and your brand colours. Everything else is derived.</p>
                    </div>
                </div>
                <div class="cza-card__body">
                    <div class="cza-field">
                        <label>Style preset</label>
                        <div class="cza-presets" data-cz-presets>
                            @foreach($presets as $key => $preset)
                            <label class="cza-preset">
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
                        <span class="cza-hint">Choosing a preset refills the brand inputs below; your own edits stay until you save.</span>
                    </div>

                    <div class="cza-grid cza-grid--2">
                        @foreach(['primary' => 'Primary brand', 'secondary' => 'Secondary brand', 'accent' => 'Accent', 'neutral' => 'Neutral base'] as $key => $label)
                        <div class="cza-field">
                            <label for="cz-input-{{ $key }}">{{ $label }}</label>
                            <div class="cza-color-row">
                                <input type="color" value="{{ $style['inputs'][$key] }}" data-cz-color-for="inputs[{{ $key }}]" aria-label="{{ $label }} colour">
                                <input type="text" id="cz-input-{{ $key }}" name="inputs[{{ $key }}]" value="{{ $style['inputs'][$key] }}" data-cz-quick-input>
                            </div>
                        </div>
                        @endforeach
                    </div>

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

                    <div class="cza-grid cza-grid--2">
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
                        <div class="cza-field">
                            <label for="cz-input-radius">Border radius (base, px)</label>
                            <input type="number" name="inputs[radius_base]" id="cz-input-radius" min="0" max="16" value="{{ $style['inputs']['radius_base'] }}" data-cz-quick-input>
                            <span class="cza-hint">The xs–lg scale derives from this value.</span>
                        </div>
                    </div>

                    <div class="cza-field">
                        <label for="cz-input-blur">Shadow softness (blur, px)</label>
                        <input type="range" name="inputs[shadow_blur]" id="cz-input-blur" min="8" max="48" value="{{ $style['inputs']['shadow_blur'] }}" data-cz-quick-input>
                    </div>
                    <div class="cza-field">
                        <label for="cz-input-strength">Shadow strength (%)</label>
                        <input type="range" name="inputs[shadow_strength]" id="cz-input-strength" min="2" max="20" value="{{ $style['inputs']['shadow_strength'] }}" data-cz-quick-input>
                    </div>
                    <div class="cza-field">
                        <label for="cz-input-offset">Shadow offset (px)</label>
                        <input type="range" name="inputs[shadow_offset]" id="cz-input-offset" min="1" max="6" value="{{ $style['inputs']['shadow_offset'] }}" data-cz-quick-input>
                    </div>
                </div>
            </div>

            <div class="cza-card" style="margin-top:16px;">
                <div class="cza-card__head">
                    <div>
                        <h2 class="cza-card__title">Variables</h2>
                        <p class="cza-card__hint">Generated values update as the Quick inputs change. Anything you override is marked and saved as an exception.</p>
                    </div>
                </div>
                <div class="cza-card__body cza-card--flush" style="padding-top:12px;">
                    <div class="cza-seg" style="margin:0 12px 10px;" data-cz-scheme-toggle role="group" aria-label="Scheme for the variable editor">
                        <button type="button" data-scheme="light" class="is-active">Light variables</button>
                        <button type="button" data-scheme="dark">Dark variables</button>
                    </div>
                    <div class="cza-vars">
                        @foreach(['light', 'dark'] as $scheme)
                        <div data-cz-vars-scheme="{{ $scheme }}" @if($scheme !== 'light') hidden @endif>
                            @foreach($groups as $group => $keys)
                            <details @if($loop->first) open @endif>
                                <summary>{{ $group }}</summary>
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
            <div class="cza-card" style="margin-top:16px;">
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

        <div>
            <div class="cza-preview" data-cz-preview data-device="desktop">
                <div class="cza-preview__bar">
                    <div class="cza-preview__pages" data-cz-preview-pages data-base-url="{{ route('cloudzy.admin.style.preview', ['page' => 'dashboard']) }}">
                        @foreach(['dashboard' => 'Dashboard', 'services' => 'Services', 'invoice' => 'Invoice', 'store' => 'Store', 'login' => 'Sign-in'] as $page => $label)
                        <button type="button" data-page="{{ $page }}" @if($loop->first) class="is-active" @endif>{{ $label }}</button>
                        @endforeach
                    </div>
                    <span class="cza-preview__url" data-cz-preview-url>{{ route('cloudzy.admin.style.preview', ['page' => 'dashboard']) }}</span>
                    <div class="cza-seg" data-cz-device-toggle role="group" aria-label="Preview device">
                        <button type="button" data-device="desktop" class="is-active" aria-pressed="true">Desktop</button>
                        <button type="button" data-device="mobile" aria-pressed="false">Mobile</button>
                    </div>
                </div>
                <div class="cza-preview__frame">
                    <iframe
                        src="{{ route('cloudzy.admin.style.preview', ['page' => 'dashboard']) }}"
                        title="Style preview"
                        loading="lazy"
                        referrerpolicy="same-origin"
                        data-cz-preview-frame
                        height="620"
                    ></iframe>
                </div>
            </div>
            <p class="cza-note" style="margin-top:10px;">
                @if($themeActive ?? true)
                The preview renders the theme's own classes with your saved style; edits apply live, then Save persists them for the whole client area.
                @else
                Activate the Cloudzy theme to preview here — the builder still saves, but the live panel needs the theme.
                @endif
            </p>
        </div>
    </div>
</form>

<form method="POST" action="{{ route('cloudzy.admin.style.reset') }}" id="cza-reset-form" data-cz-confirm="Reset the style to the shipped Clearwater look? Overrides, layout, and background style return to defaults.">
    @csrf
</form>

<form method="POST" action="{{ route('cloudzy.admin.style.darkmode') }}" id="cza-darkmode-form">
    @csrf
</form>
@endsection

@push('scripts')
    <script src="{{ route('cloudzy.asset', ['asset' => 'builder.js']) }}?v={{ \Modules\Addons\CloudzyStudio\CloudzyStudioModule::VERSION }}" defer></script>
@endpush
