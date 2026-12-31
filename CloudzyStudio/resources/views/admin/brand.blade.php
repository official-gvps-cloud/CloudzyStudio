@extends('cloudzy-studio::admin.layout')

@section('studio')
@php
    $activeTab = 'brand';
@endphp

<div style="display:flex; flex-direction:column; gap:16px; max-width:720px;">

    {{-- Studio identity: shown by the Cloudzy client area. --}}
    <form method="POST" action="{{ route('cloudzy.admin.brand.update') }}" enctype="multipart/form-data">
        @csrf
        <div class="cza-card">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Brand identity</h2>
                    <p class="cza-card__hint">Every field is optional — empty fields fall back to PNLCS's own company name and logo.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <div class="cza-field">
                    <label for="cz-brand-name">Brand name</label>
                    <input type="text" name="name" id="cz-brand-name" value="{{ old('name', $branding['name']) }}" maxlength="80" placeholder="{{ $defaultName }}">
                    <span class="cza-hint">Shown in the sidebar, the topbar navbar and the browser title.</span>
                </div>
                <div class="cza-grid cza-grid--2">
                    <div class="cza-field">
                        <label for="cz-brand-mark">Brand mark</label>
                        <input type="text" name="mark" id="cz-brand-mark" value="{{ old('mark', $branding['mark']) }}" maxlength="2" placeholder="{{ mb_substr($defaultName, 0, 1) }}">
                        <span class="cza-hint">One or two letters. Empty = first letter of the brand name.</span>
                    </div>
                    <div class="cza-field">
                        <label for="cz-brand-tagline">Tagline</label>
                        <input type="text" name="tagline" id="cz-brand-tagline" value="{{ old('tagline', $branding['tagline']) }}" maxlength="120" placeholder="Optional">
                        <span class="cza-hint">Small text beside the brand name.</span>
                    </div>
                </div>
                <div class="cza-field">
                    <label for="cz-brand-logo">Logo</label>
                    <div class="cza-upload">
                        <span class="cza-upload__preview">
                            @if($branding['logo_url'] !== '')
                            <img src="{{ $branding['logo_url'] }}" alt="Current logo">
                            @else
                            <span class="cza-note">none</span>
                            @endif
                        </span>
                        <div style="flex:1 1 auto;">
                            <input type="file" name="logo" id="cz-brand-logo" accept=".png,.jpg,.jpeg,.webp">
                            <span class="cza-hint">PNG, JPG or WebP up to 2 MB. Replaces the brand mark when set.</span>
                        </div>
                    </div>
                </div>
                @if($branding['logo_url'] !== '')
                <label class="cza-check">
                    <input type="hidden" name="remove_logo" value="0">
                    <input type="checkbox" name="remove_logo" value="1">
                    Remove the current logo
                </label>
                @endif
            </div>
            <div class="cza-card__head" style="border-top:1px solid var(--cza-line); border-bottom:0;">
                <span class="cza-note">Applied to the client area on the next page load.</span>
                <button type="submit" class="cza-btn">Save branding</button>
            </div>
        </div>
    </form>

    {{-- Hosting mega-menu promotion: the card at the foot of the Hosting dropdown. --}}
    <form method="POST" action="{{ route('cloudzy.admin.brand.nav-promo') }}">
        @csrf
        <div class="cza-card">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Hosting menu promotion</h2>
                    <p class="cza-card__hint">The offer card shown at the bottom of the Hosting dropdown mega menu on the public homepage.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <label class="cza-check" style="margin-bottom:14px;">
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $navPromo['enabled'] ?? true))>
                    Show the promotion card
                </label>
                <div class="cza-field">
                    <label for="cz-promo-text">Promotion text</label>
                    <input type="text" name="text" id="cz-promo-text" value="{{ old('text', $navPromo['text'] ?? '') }}" maxlength="160" placeholder="Get 50% off your first hosting plan!">
                </div>
                <div class="cza-grid cza-grid--2">
                    <div class="cza-field">
                        <label for="cz-promo-label">Button label</label>
                        <input type="text" name="button_label" id="cz-promo-label" value="{{ old('button_label', $navPromo['button_label'] ?? '') }}" maxlength="60" placeholder="Claim Now">
                    </div>
                    <div class="cza-field">
                        <label for="cz-promo-url">Button URL</label>
                        <input type="text" name="button_url" id="cz-promo-url" value="{{ old('button_url', $navPromo['button_url'] ?? '') }}" maxlength="500" placeholder="/client/register">
                        <span class="cza-hint">Root-relative path, anchor or https URL.</span>
                    </div>
                </div>
            </div>
            <div class="cza-card__head" style="border-top:1px solid var(--cza-line); border-bottom:0;">
                <span class="cza-note">Empty text or button label hides the card on the homepage.</span>
                <button type="submit" class="cza-btn">Save promotion</button>
            </div>
        </div>
    </form>

    {{-- Footer manager: override contact/description/copyright and toggle columns. --}}
    <form method="POST" action="{{ route('cloudzy.admin.brand.footer') }}">
        @csrf
        <div class="cza-card">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Footer</h2>
                    <p class="cza-card__hint">Public homepage footer. Leave text fields empty to use the homepage section content, white-label settings and PNLCS defaults. Columns and elements can be hidden individually.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <div class="cza-field">
                    <label for="cz-ft-desc">Footer description</label>
                    <textarea name="description" id="cz-ft-desc" rows="2" maxlength="400" placeholder="About text under the brand name (empty = default)">{{ old('description', $footerSettings['description'] ?? '') }}</textarea>
                </div>
                <div class="cza-grid cza-grid--2">
                    <div class="cza-field">
                        <label for="cz-ft-email">Contact email</label>
                        <input type="text" name="email" id="cz-ft-email" value="{{ old('email', $footerSettings['email'] ?? '') }}" maxlength="160" placeholder="info@yourcompany.com">
                    </div>
                    <div class="cza-field">
                        <label for="cz-ft-support">Support email</label>
                        <input type="text" name="support_email" id="cz-ft-support" value="{{ old('support_email', $footerSettings['support_email'] ?? '') }}" maxlength="160" placeholder="support@yourcompany.com">
                    </div>
                    <div class="cza-field">
                        <label for="cz-ft-website">Website label</label>
                        <input type="text" name="website" id="cz-ft-website" value="{{ old('website', $footerSettings['website'] ?? '') }}" maxlength="160" placeholder="yourcompany.com">
                    </div>
                    <div class="cza-field">
                        <label for="cz-ft-url">Website URL</label>
                        <input type="text" name="url" id="cz-ft-url" value="{{ old('url', $footerSettings['url'] ?? '') }}" maxlength="500" placeholder="https://yourcompany.com">
                    </div>
                    <div class="cza-field">
                        <label for="cz-ft-copy">Copyright override</label>
                        <input type="text" name="copyright" id="cz-ft-copy" value="{{ old('copyright', $footerSettings['copyright'] ?? '') }}" maxlength="200" placeholder="© Your Company (empty = white-label / name + year)">
                    </div>
                </div>

                <div class="cza-grid cza-grid--2" style="margin-top:14px; gap:8px 24px;">
                    @foreach([
                        'show_domains' => 'Domains column',
                        'show_hosting' => 'Hosting column (real products)',
                        'show_support' => 'Support column',
                        'show_github' => 'GitHub link',
                        'show_payments' => 'Payment icons',
                    ] as $key => $label)
                    <label class="cza-check">
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $footerSettings[$key] ?? true))>
                        {{ $label }}
                    </label>
                    @endforeach
                </div>

                @php
                    $czPayOptions = $paymentOptions ?? [];
                    $czSelectedPay = old('payments', $footerSettings['payments'] ?? []);
                    if (!is_array($czSelectedPay)) { $czSelectedPay = []; }
                    try {
                        $czAssetBase = rtrim((string) app(\App\Services\ThemeManager::class)->getAssetUrl(), '/');
                    } catch (\Throwable) { $czAssetBase = ''; }
                    if ($czAssetBase === '') { $czAssetBase = '/themes/cloudzy/assets'; }
                @endphp
                @if(!empty($czPayOptions))
                <div class="cza-paypick" style="margin-top:16px; padding:14px; border:1px solid var(--cza-line); border-radius:10px; {{ ($footerSettings['show_payments'] ?? true) ? '' : 'opacity:.55;' }}">
                    <div class="cza-field" style="margin-bottom:10px;">
                        <label style="font-weight:700;">Payment badges</label>
                        <span class="cza-hint">Shown in the footer when “Payment icons” is on. Untick all to show none. Logos are local theme assets.</span>
                    </div>
                    <div class="cza-paypick__grid">
                        @foreach($czPayOptions as $opt)
                        <label class="cza-paypick__item">
                            <input type="checkbox" name="payments[]" value="{{ $opt['id'] }}" @checked(in_array($opt['id'], $czSelectedPay, true))>
                            <img src="{{ $czAssetBase.'/'.$opt['asset'] }}" alt="{{ $opt['label'] }}" width="42" height="27" loading="lazy">
                            <span>{{ $opt['label'] }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>
                @endif
            </div>
            <div class="cza-card__head" style="border-top:1px solid var(--cza-line); border-bottom:0;">
                <span class="cza-note">Hosting links come from your active products; empty columns are hidden automatically.</span>
                <button type="submit" class="cza-btn">Save footer</button>
            </div>
        </div>
    </form>

    {{-- PNLCS white-label: the former Setup → Appearance → White-label tab. --}}
    <form method="POST" action="{{ route('cloudzy.admin.brand.whitelabel') }}">
        @csrf
        <div class="cza-card">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">White-label</h2>
                    <p class="cza-card__hint">Replaces the PNLCS name across the admin bar, emails, invoices and the setup checklist.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <div class="cza-grid cza-grid--2">
                    <div class="cza-field">
                        <label for="cz-wl-name">Company name</label>
                        <input type="text" name="company_name" id="cz-wl-name" value="{{ old('company_name', $whitelabel['company_name']) }}" maxlength="100" placeholder="{{ $defaultName }}">
                    </div>
                    <div class="cza-field">
                        <label for="cz-wl-url">Company URL</label>
                        <input type="url" name="company_url" id="cz-wl-url" value="{{ old('company_url', $whitelabel['company_url']) }}" maxlength="255" placeholder="https://myhosting.com">
                    </div>
                    <div class="cza-field">
                        <label for="cz-wl-email">Support email</label>
                        <input type="email" name="support_email" id="cz-wl-email" value="{{ old('support_email', $whitelabel['support_email']) }}" maxlength="255" placeholder="support@myhosting.com">
                    </div>
                    <div class="cza-field">
                        <label for="cz-wl-copy">Copyright text</label>
                        <input type="text" name="copyright" id="cz-wl-copy" value="{{ old('copyright', $whitelabel['copyright']) }}" maxlength="200">
                    </div>
                </div>
                <label class="cza-check" style="margin-top:12px;">
                    <input type="hidden" name="remove_branding" value="0">
                    <input type="checkbox" name="remove_branding" value="1" @checked(old('remove_branding', $whitelabel['remove_branding']))>
                    Remove PNLCS branding
                </label>
            </div>
            <div class="cza-card__head" style="border-top:1px solid var(--cza-line); border-bottom:0;">
                <span class="cza-note">Read by PNLCS core on the next page load.</span>
                <button type="submit" class="cza-btn">Save white-label</button>
            </div>
        </div>
    </form>

    {{-- Site logo and favicon: the former Setup → Appearance → Themes cards. --}}
    <form method="POST" action="{{ route('cloudzy.admin.brand.assets') }}" enctype="multipart/form-data">
        @csrf
        <div class="cza-card" id="site-logo">
            <div class="cza-card__head">
                <div>
                    <h2 class="cza-card__title">Site logo &amp; favicon</h2>
                    <p class="cza-card__hint">The PNLCS-wide logo (admin bar, emails, invoices) and the browser tab icon.</p>
                </div>
            </div>
            <div class="cza-card__body">
                <div class="cza-grid cza-grid--2">
                    <div class="cza-field">
                        <label for="cz-site-logo">Site logo</label>
                        @if($logoPath !== '')
                        <div style="margin-bottom:8px;"><img src="{{ $logoPath }}" alt="Current site logo" style="max-height:48px; max-width:180px;"></div>
                        <label class="cza-check">
                            <input type="hidden" name="remove_logo" value="0">
                            <input type="checkbox" name="remove_logo" value="1"> Remove the site logo
                        </label>
                        @endif
                        <input type="file" name="logo" id="cz-site-logo" accept=".png,.jpg,.jpeg,.webp">
                        <span class="cza-hint">PNG, JPG or WebP up to 2 MB.</span>
                        @if($logoPath === '' && !empty($studioLogoAvailable))
                        <label class="cza-check" style="margin-top:8px;">
                            <input type="hidden" name="use_studio_logo" value="0">
                            <input type="checkbox" name="use_studio_logo" value="1" @checked(old('use_studio_logo', '0') === '1')>
                            Use the current Studio brand logo as the site logo
                        </label>
                        <span class="cza-hint">Saves an independent re-encoded copy in public/branding; deleting one logo leaves the other intact.</span>
                        @endif
                    </div>
                    <div class="cza-field">
                        <label for="cz-site-favicon">Favicon</label>
                        @if($faviconPath !== '')
                        <div style="margin-bottom:8px;"><img src="{{ $faviconPath }}" alt="Current favicon" style="width:32px; height:32px;"></div>
                        <label class="cza-check">
                            <input type="hidden" name="remove_favicon" value="0">
                            <input type="checkbox" name="remove_favicon" value="1"> Remove the favicon
                        </label>
                        @endif
                        <input type="file" name="favicon" id="cz-site-favicon" accept=".png,.ico">
                        <span class="cza-hint">PNG or ICO up to 512 KB.</span>
                    </div>
                </div>
            </div>
            <div class="cza-card__head" style="border-top:1px solid var(--cza-line); border-bottom:0;">
                <span class="cza-note">Stored in public/branding, like PNLCS's own uploads.</span>
                <button type="submit" class="cza-btn">Save logo &amp; favicon</button>
            </div>
        </div>
    </form>
</div>
@endsection
