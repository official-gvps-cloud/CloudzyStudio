/*
 * Cloudzy Studio — Style Builder behaviour.
 *
 * The PHP engine (Support\Style) is the single generator. This script only:
 *   - collects the Quick inputs and asks the server to derive the token set,
 *   - applies the result to the variable editor and the live preview iframe
 *     (postMessage; the preview page sets CSS custom properties directly),
 *   - toggles scheme/device/page for the preview,
 *   - and on submit disables override fields that merely repeat the
 *     generated value, so only real exceptions are stored.
 * Without JavaScript the form still saves everything natively.
 */
(function () {
    'use strict';

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form && form.matches && form.matches('form[data-cz-confirm]')
            && !window.confirm(form.getAttribute('data-cz-confirm'))) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);

    var form = document.getElementById('cza-style-form');
    if (!form) { return; }

    var previewFrame = form.querySelector('[data-cz-preview-frame]');
    var previewBox = form.querySelector('[data-cz-preview]');
    var previewUrl = form.querySelector('[data-cz-preview-url]');
    // Unsaved-changes pill: any edit to a named field marks the form dirty;
    // saving or resetting reloads the page, which clears it.
    var dirtyPill = form.querySelector('[data-cz-dirty-pill]');
    var dirty = false;
    function markDirty() {
        if (dirty) { return; }
        dirty = true;
        if (dirtyPill) { dirtyPill.hidden = false; }
    }
    var debounceTimer = null;
    var scheme = 'light';
    var lastGenerated = null;
    // Each derivation tags its request; a late response from an older
    // request (slow or serialized server) is dropped instead of posting a
    // stale token set over a fresh one.
    var requestSeq = 0;
    var previewSeq = 0;
    var colorKeys = new Set(('primary primary_light primary_dark accent accent_dark nav_bg sidebar_bg sidebar_text '
        + 'body_bg card_bg border_color text_color muted_color footer_bg hero_bg_start hero_bg_mid hero_bg_end '
        + 'welcome_accent welcome_primary welcome_secondary table_header_bg success danger warning info link_color '
        + 'link_hover_color heading_color card_shadow input_bg input_border input_focus_border badge_bg overlay_bg').split(' '));
    var tokenKeys = new Set();
    var utf8 = new TextEncoder();

    function record(value) { return !!value && typeof value === 'object' && !Array.isArray(value); }

    function hexColor(value) {
        var hex = value.trim().replace(/^#/, '');
        if (/^[a-f\d]{3}$/i.test(hex)) { hex = hex.replace(/./g, '$&$&'); }
        return /^[a-f\d]{6}$/i.test(hex) ? '#' + hex.toLowerCase() : '';
    }

    function validToken(key, value) {
        if (!tokenKeys.has(key) || typeof value !== 'string' || !value.trim()
            || !/^[\p{L}\p{N} #%.,()'"+*\/_-]+$/u.test(value) || utf8.encode(value).length > 200
            || /\/\*|\*\/|(?:url|expression)\s*\(/i.test(value)
            || (value.match(/'/g) || []).length % 2 || (value.match(/"/g) || []).length % 2) { return false; }
        var depth = 0;
        for (var ch of value) {
            if (ch === '(') { depth++; }
            else if (ch === ')' && --depth < 0) { return false; }
        }
        return depth === 0 && (!colorKeys.has(key)
            || /^(?:#[0-9a-fA-F]{3,4}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|[a-zA-Z]{3,20}|(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix|var)\([A-Za-z0-9\s.,%/#()+-]*\))$/.test(value));
    }

    function checkedSchemes(data) {
        if (!record(data) || !record(data.light) || !record(data.dark)) { return null; }
        var result = { light: {}, dark: {} };
        ['light', 'dark'].forEach(function (mode) {
            Object.keys(data[mode]).forEach(function (key) {
                if (validToken(key, data[mode][key])) { result[mode][key] = data[mode][key].trim(); }
            });
        });
        return result;
    }

    function collectInputs() {
        var inputs = {};
        form.querySelectorAll('input[name^="inputs["], select[name^="inputs["]').forEach(function (field) {
            var match = field.name.match(/^inputs\[([^\]]+)\]$/);
            if (match) { inputs[match[1]] = field.value; }
        });
        return inputs;
    }

    function collectPreset() {
        var checked = form.querySelector('input[name="preset"]:checked');
        return checked ? checked.value : 'clearwater';
    }

    function iframeWindow() {
        return previewFrame && previewFrame.contentWindow ? previewFrame.contentWindow : null;
    }

    function collectDecoration() {
        var field = form.querySelector('[name="decoration"]');
        return field ? field.value : 'default';
    }

    function pushDecoration() {
        var win = iframeWindow();
        if (win) {
            win.postMessage({ type: 'cloudzy-decoration', decoration: collectDecoration() }, window.location.origin);
        }
    }

    // Apply the fetched tokens to the live preview only after the server has
    // applied the same key/value allowlist used for persisted styles.
    function postTokens(base) {
        var tokens = checkedSchemes(base);
        if (!iframeWindow() || !tokens) { return; }
        form.querySelectorAll('[data-cz-token-input]').forEach(function (field) {
            var container = field.closest('[data-cz-var]');
            if (!container) { return; }
            var key = container.getAttribute('data-token');
            var mode = container.getAttribute('data-scheme');
            if (Object.hasOwn(tokens, mode) && validToken(key, field.value) && field.value !== container.getAttribute('data-generated')) {
                tokens[mode][key] = field.value;
            }
        });

        var url = form.getAttribute('data-preview-tokens-url') || '';
        if (!url) { return; }
        var seq = ++previewSeq;
        fetch(url, {
            method: 'POST',
            body: JSON.stringify({ tokens: tokens }),
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token(),
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin'
        })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(checkedSchemes)
            .then(function (safeTokens) {
                if (!safeTokens || seq !== previewSeq) { return; }
                var win = iframeWindow();
                if (win) { win.postMessage({ type: 'cloudzy-style', tokens: safeTokens, theme: scheme }, window.location.origin); }
            })
            .catch(function () { /* keep the last server-validated preview */ });
    }

    function pushToPreview() {
        postTokens(lastGenerated);
    }

    function refreshGenerated() {
        var seq = ++requestSeq;
        var payload = new FormData();
        payload.append('preset', collectPreset());
        var inputs = collectInputs();
        Object.keys(inputs).forEach(function (key) { payload.append('inputs[' + key + ']', inputs[key]); });
        var url = form.getAttribute('data-tokens-url') || '';

        return fetch(url, {
            method: 'POST',
            body: payload,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token() },
            credentials: 'same-origin',
        })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(checkedSchemes)
            .then(function (data) {
                if (!data || seq !== requestSeq) { return; }
                lastGenerated = data;
                applyGenerated(data);
                postTokens(data);
            })
            .catch(function () { /* keep the last good values */ });
    }

    function token() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function applyGenerated(data) {
        form.querySelectorAll('[data-cz-var]').forEach(function (container) {
            var key = container.getAttribute('data-token');
            var mode = container.getAttribute('data-scheme');
            var generated = (data[mode] || {})[key];
            if (generated === undefined) { return; }
            var field = container.querySelector('[data-cz-token-input]');
            if (!field) { return; }
            // A token row is an override only when the admin typed into it
            // (data-dirty) — never because its value differs from the newly
            // generated one: at this moment every pre-existing value differs
            // from the fresh derivation, and treating that as "dirty" would
            // post the whole OLD palette as if it were hand-tuned.
            var dirty = field.dataset.dirty === '1';
            if (!dirty) {
                field.value = generated;
            }
            container.setAttribute('data-generated', generated);
            container.classList.toggle('is-modified', field.value !== generated);
            var picker = container.querySelector('input[type="color"]');
            if (picker && /^#[0-9a-f]{6}$/i.test(field.value)) { picker.value = field.value; }
        });
    }

    function scheduleRefresh() {
        requestSeq++;
        previewSeq++;
        if (debounceTimer) { window.clearTimeout(debounceTimer); }
        debounceTimer = window.setTimeout(refreshGenerated, 200);
    }

    /* Quick inputs and preset changes drive the engine. */
    form.querySelectorAll('[data-cz-quick-input], input[type="radio"][data-cz-preset]').forEach(function (field) {
        field.addEventListener('change', function () {
            // A preset refills the Quick inputs with its own values before
            // the engine call, so what the admin sees is what is derived.
            if (field.matches('[data-cz-preset]')) {
                var presetValues;
                try { presetValues = JSON.parse(field.getAttribute('data-preset-inputs')); } catch (e) { return; }
                if (record(presetValues)) {
                    Object.keys(presetValues).forEach(function (key) {
                        if (!/^[a-z0-9_]+$/i.test(key) || !['string', 'number'].includes(typeof presetValues[key])) { return; }
                        var input = form.querySelector('input[name="inputs[' + key + ']"], select[name="inputs[' + key + ']"]');
                        if (input) {
                            input.value = presetValues[key];
                            syncPicker(input);
                        }
                    });
                }
            }
            scheduleRefresh();
        });
        if (field.matches('input[type="text"]')) {
            field.addEventListener('input', scheduleRefresh);
        }
    });

    /* Compact preset dropdown: the radio inputs stay the source of truth for
       the native POST; this only decorates the <details> disclosure — it
       mirrors the checked preset (name + brand swatches) into the summary,
       closes on pick/Escape/outside-click, and hands focus to the checked
       option when the list opens so the arrow keys can walk the radios.
       Without JavaScript the details and radios still work natively: the
       summary toggles with Enter/Space and the group posts with the form. */
    var presetPicker = form.querySelector('[data-cz-picker="preset"]');
    if (presetPicker) {
        var pickerToggle = presetPicker.querySelector('[data-cz-picker-toggle]');
        var pickerValue = presetPicker.querySelector('[data-cz-picker-value]');
        var pickerSwatches = presetPicker.querySelector('[data-cz-picker-swatches]');
        var pickerRadios = Array.prototype.slice.call(presetPicker.querySelectorAll('[data-cz-preset]'));

        var selectedPresetRadio = function () {
            return pickerRadios.filter(function (radio) { return radio.checked; })[0] || null;
        };

        // Copy the checked option's name and chip colours into the collapsed
        // summary so the closed control still identifies the active preset.
        var syncPresetSummary = function () {
            var checked = selectedPresetRadio();
            if (!checked) { return; }
            var option = checked.closest('label');
            var name = option ? option.querySelector('.cza-preset__name') : null;
            if (name && pickerValue) { pickerValue.textContent = name.textContent; }
            if (pickerSwatches) {
                pickerSwatches.textContent = '';
                if (option) {
                    option.querySelectorAll('.cza-preset__chip').forEach(function (chip) {
                        pickerSwatches.appendChild(chip.cloneNode(true));
                    });
                }
            }
            pickerRadios.forEach(function (radio) {
                var row = radio.closest('label');
                if (row) { row.classList.toggle('is-selected', radio.checked); }
            });
        };

        var setPickerOpen = function (open) {
            presetPicker.open = open;
            if (pickerToggle) { pickerToggle.setAttribute('aria-expanded', open ? 'true' : 'false'); }
        };

        // Opening the list moves focus onto the checked radio; the native
        // radio group then walks the options with the arrow keys.
        presetPicker.addEventListener('toggle', function () {
            setPickerOpen(presetPicker.open);
            if (presetPicker.open) {
                var target = selectedPresetRadio() || pickerRadios[0];
                if (target && target.focus) { target.focus(); }
            }
        });

        // ArrowDown/ArrowUp on the closed summary open the list directly
        // (Enter/Space already toggle it natively).
        if (pickerToggle) {
            pickerToggle.setAttribute('aria-expanded', presetPicker.open ? 'true' : 'false');
            pickerToggle.addEventListener('keydown', function (event) {
                if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') { return; }
                event.preventDefault();
                setPickerOpen(true);
                var target = event.key === 'ArrowUp' ? pickerRadios[pickerRadios.length - 1] : (selectedPresetRadio() || pickerRadios[0]);
                if (target && target.focus) { target.focus(); }
            });
        }

        // Escape closes from anywhere inside the list and returns focus to
        // the summary; a click outside closes without stealing focus.
        presetPicker.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && presetPicker.open) {
                event.stopPropagation();
                setPickerOpen(false);
                if (pickerToggle && pickerToggle.focus) { pickerToggle.focus(); }
            }
        });
        document.addEventListener('click', function (event) {
            if (presetPicker.open && (!event.target || !presetPicker.contains(event.target))) {
                setPickerOpen(false);
            }
        });

        // Picking a preset updates the summary and collapses the list; the
        // data-cz-preset change listener above then refills the Quick inputs
        // and re-derives the tokens as before.
        pickerRadios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                syncPresetSummary();
                setPickerOpen(false);
                if (pickerToggle && pickerToggle.focus) { pickerToggle.focus(); }
            });
        });

        syncPresetSummary();
    }

    /* Mirror typed, picked and preset colours without overwriting partial input. */
    var pickers = new WeakMap();
    function syncPicker(input) {
        var picker = pickers.get(input);
        if (!picker) { return; }
        var color = hexColor(input.value);
        if (color) { picker.value = color; }
    }
    form.querySelectorAll('[data-cz-color-for]').forEach(function (picker) {
        var target = form.elements.namedItem(picker.getAttribute('data-cz-color-for'));
        if (!target) { return; }
        pickers.set(target, picker);
        syncPicker(target);
        target.addEventListener('input', function () { syncPicker(target); });
        target.addEventListener('change', function () { syncPicker(target); });
        picker.addEventListener('input', function () {
            target.value = picker.value;
            target.dispatchEvent(new Event('input', { bubbles: true }));
            target.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });

    /* Token editors: mark dirty state; pickers mirror them below. */
    form.querySelectorAll('[data-cz-token-input]').forEach(function (field) {
        field.addEventListener('input', function () {
            var container = field.closest('[data-cz-var]');
            if (!container) { return; }
            var generated = container.getAttribute('data-generated');
            field.setCustomValidity(validToken(container.getAttribute('data-token'), field.value) ? '' : 'Enter a valid style value.');
            if (field.value === generated) { delete field.dataset.dirty; } else { field.dataset.dirty = '1'; }
            container.classList.toggle('is-modified', field.value !== generated);
            schedulePreviewPush();
        });
    });

    /* Reset one variable to its generated value. */
    form.querySelectorAll('[data-cz-var-reset]').forEach(function (button) {
        button.addEventListener('click', function () {
            var container = button.closest('[data-cz-var]');
            if (!container) { return; }
            var field = container.querySelector('[data-cz-token-input]');
            if (!field) { return; }
            field.value = container.getAttribute('data-generated');
            field.setCustomValidity('');
            delete field.dataset.dirty;
            container.classList.remove('is-modified');
            var picker = container.querySelector('input[type="color"]');
            if (picker && /^#[0-9a-f]{6}$/i.test(field.value)) { picker.value = field.value; }
            markDirty();
            schedulePreviewPush();
        });
    });

    /* Variable filter: narrows the rows of the active scheme by their label
       or token name, plus an optional group chip. Non-matching rows hide,
       groups that end up empty leave the flow, an active query opens the
       groups it still matches, and the count doubles as a polite live
       region. Escape clears; switching the scheme below re-applies the
       same filter to the newly shown panel. */
    var varSearch = form.querySelector('[data-cz-var-search]');
    var activeVarGroup = '';
    var refreshVarFilter = function () { /* replaced once the filter exists */ };
    if (varSearch) {
        var varCount = form.querySelector('[data-cz-var-count]');
        var varEmpty = form.querySelector('[data-cz-var-empty]');
        refreshVarFilter = function () {
            var query = varSearch.value.trim().toLowerCase();
            var panel = form.querySelector('[data-cz-vars-scheme]:not([hidden])');
            if (!panel) { return; }
            var filtering = query !== '' || activeVarGroup !== '';
            var shown = 0;
            var total = 0;
            panel.querySelectorAll('[data-cz-var]').forEach(function (row) {
                var label = row.querySelector('.cza-var__label');
                var field = typeof row.querySelector === 'function' ? row.querySelector('[data-cz-token-input]') : null;
                // The token key (row data-token, shown small under the label)
                // is the technical name worth matching — not the input name,
                // which embeds the scheme and would match on "light"/"dark".
                // The current value matches too, so a pasted hex or px value
                // finds the rows that carry it.
                var haystack = ((label ? label.textContent : '')
                    + ' ' + (row.getAttribute('data-token') || '')
                    + ' ' + (field && typeof field.value === 'string' ? field.value : '')).toLowerCase();
                var match = query === '' || haystack.indexOf(query) !== -1;
                if (match && activeVarGroup !== '') {
                    var group = typeof row.closest === 'function' ? row.closest('details') : null;
                    match = !!group && group.getAttribute('data-cz-var-group') === activeVarGroup;
                }
                row.hidden = !match;
                if (match) { shown++; }
                total++;
            });
            panel.querySelectorAll('details').forEach(function (group) {
                var visible = group.querySelectorAll('[data-cz-var]:not([hidden])').length;
                group.hidden = filtering && visible === 0;
                if (filtering) { group.open = visible > 0; }
            });
            if (varCount) { varCount.textContent = filtering ? shown + ' of ' + total : ''; }
            if (varEmpty) { varEmpty.hidden = !filtering || shown > 0; }
        };
        varSearch.addEventListener('input', refreshVarFilter);
        // The native search clear button fires `search`; keep the count honest.
        varSearch.addEventListener('search', refreshVarFilter);
        varSearch.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && varSearch.value !== '') {
                event.stopPropagation();
                varSearch.value = '';
                refreshVarFilter();
            }
        });
    }

    /* Group chips with counts: one chip per token group narrows the list to
       that group's rows (search composes on top); "All" resets. Real
       buttons with aria-pressed so keyboard users get the same state. */
    var varGroups = form.querySelector('[data-cz-var-groups]');
    if (varGroups) {
        var varChips = Array.prototype.slice.call(varGroups.querySelectorAll('[data-cz-var-chip]'));
        var syncVarChips = function () {
            varChips.forEach(function (chip) {
                var value = chip.getAttribute('data-cz-var-chip') || '';
                var active = value === activeVarGroup;
                chip.classList.toggle('is-active', active);
                chip.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        };
        varChips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                var value = chip.getAttribute('data-cz-var-chip') || '';
                activeVarGroup = activeVarGroup === value ? '' : value;
                syncVarChips();
                refreshVarFilter();
            });
        });
        syncVarChips();
    }

    /* Scheme toggle: variable panel + preview scheme. */
    document.querySelectorAll('[data-cz-scheme-toggle]').forEach(function (group) {
        group.querySelectorAll('button[data-scheme]').forEach(function (button) {
            button.addEventListener('click', function () {
                scheme = button.getAttribute('data-scheme');
                document.querySelectorAll('[data-cz-scheme-toggle]').forEach(function (otherGroup) {
                    otherGroup.querySelectorAll('button[data-scheme]').forEach(function (other) {
                        var active = other.getAttribute('data-scheme') === scheme;
                        other.classList.toggle('is-active', active);
                        other.setAttribute('aria-pressed', active ? 'true' : 'false');
                    });
                });
                form.querySelectorAll('[data-cz-vars-scheme]').forEach(function (panel) {
                    panel.hidden = panel.getAttribute('data-cz-vars-scheme') !== scheme;
                });
                // The filter matches against the visible panel, so re-apply
                // it now that a different scheme's rows are shown.
                refreshVarFilter();
                pushToPreview();
            });
        });
    });

    /* Device toggle. */
    var deviceToggle = form.querySelector('[data-cz-device-toggle]');
    if (deviceToggle) {
        deviceToggle.querySelectorAll('button[data-device]').forEach(function (button) {
            button.addEventListener('click', function () {
                var device = button.getAttribute('data-device');
                deviceToggle.querySelectorAll('button').forEach(function (other) {
                    other.classList.toggle('is-active', other === button);
                    other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
                });
                if (previewBox) { previewBox.setAttribute('data-device', device); }
                previewBox.classList.toggle('cza-preview--mobile', device === 'mobile');
            });
        });
    }

    /* Page buttons: switch the preview route, then push the live style. */
    var pages = form.querySelector('[data-cz-preview-pages]');
    if (pages) {
        pages.querySelectorAll('button[data-page]').forEach(function (button) {
            button.addEventListener('click', function () {
                pages.querySelectorAll('button').forEach(function (other) {
                    other.classList.toggle('is-active', other === button);
                });
                // The sign-in and guest storefront pages preview the
                // logged-out shell, so the server-side branch uses the
                // guest navigation (inheriting the main one when blank).
                reloadPreviewShell(collectLayout(previewPageIsGuest()).navigation || 'sidebar');
            });
        });
    }

    /* Layout section: push navigation/shell changes to the preview without
       a reload. The preview receiver maps these onto the same data-cz-*
       attributes the real client layout renders server-side. */
    function collectLayout(forGuest) {
        var layout = {};
        form.querySelectorAll('[name^="layout["]').forEach(function (field) {
            var match = field.name.match(/^layout\[([^\]]+)\]$/);
            if (!match) { return; }
            var key = match[1];
            // Checkbox + hidden 0 share a name; the checkbox is the control.
            if (field.type === 'checkbox') {
                layout[key] = field.checked;
            } else if (field.tagName === 'SELECT' || field.type === 'hidden') {
                if (layout[key] === undefined || field.tagName === 'SELECT') {
                    layout[key] = field.value;
                }
            }
        });
        // Normalise the boolean-ish hidden/checkbox pairs to real booleans.
        ['condensed', 'boxed'].forEach(function (key) {
            var cb = form.querySelector('input[type="checkbox"][name="layout[' + key + ']"]');
            if (cb) { layout[key] = cb.checked; }
        });
        // The sign-in and guest storefront pages preview the logged-out
        // audience: overlay the non-empty guest overrides on the main values
        // so the Layout section's visitor fields show up on the pages they
        // apply to. A blank guest key means "inherit the main value".
        if (forGuest) {
            ['navigation', 'mode', 'footer'].forEach(function (key) {
                var select = form.querySelector('select[name="layout[guest_' + key + ']"]');
                if (select && select.value) { layout[key] = select.value; }
            });
        }
        // Mirror Settings::resolveLayout(): rail is derived from the sidebar
        // mode and never stored independently, so the preview engages or
        // releases the 3-column shell the same way a save does.
        layout.rail = layout.mode !== 'full';
        return layout;
    }

    // Which preview page chip is active (null when the chips are absent or
    // the DOM stub does not implement the lookup).
    function activePreviewPage() {
        var chips = form.querySelector('[data-cz-preview-pages]');
        if (!chips || typeof chips.querySelector !== 'function') { return null; }
        var active = chips.querySelector('button[data-page].is-active');
        return active ? active.getAttribute('data-page') : null;
    }

    // The pages whose shell resolves the logged-out audience: the auth
    // screen and the guest storefront preview.
    function previewPageIsGuest() {
        var page = activePreviewPage();
        return page === 'login' || page === 'storefront';
    }

    function pushLayout() {
        var win = iframeWindow();
        if (!win) { return; }
        win.postMessage({ type: 'cloudzy-layout', layout: collectLayout(previewPageIsGuest()) }, window.location.origin);
    }

    // Side and Sidebar mode only affect the sidebar shell. Disable them
    // (dimmed; the shared hidden hints are wired via aria-describedby)
    // while Topbar navigation is selected, for the main layout and the
    // guest overrides alike, so the panel never offers controls that would
    // silently do nothing; a submit listener re-enables them so their
    // saved values still POST.
    function syncSidebarOnlyFields() {
        // The guest controls react to the EFFECTIVE navigation: a blank
        // guest select inherits the main layout's current value, so a Topbar
        // main layout disables the guest sidebar fields too (and stays
        // reactive when the main navigation changes).
        var mainNav = form.querySelector('select[name="layout[navigation]"]');
        var guestNav = form.querySelector('select[name="layout[guest_navigation]"]');
        var guestSidebarMode = !guestNav || (guestNav.value
            ? guestNav.value !== 'topbar'
            : (!mainNav || mainNav.value !== 'topbar'));
        form.querySelectorAll('[data-cz-sidebar-only], [data-cz-guest-sidebar-only]').forEach(function (field) {
            var guest = field.hasAttribute('data-cz-guest-sidebar-only');
            var sidebarMode;
            if (guest) {
                sidebarMode = guestSidebarMode;
            } else {
                var navigation = form.querySelector('select[name="layout[navigation]"]');
                if (!navigation) { return; }
                sidebarMode = navigation.value !== 'topbar';
            }
            field.querySelectorAll('select').forEach(function (select) {
                select.disabled = !sidebarMode;
            });
            field.setAttribute(guest ? 'data-cz-guest-sidebar-only' : 'data-cz-sidebar-only', sidebarMode ? 'enabled' : 'disabled');
        });
    }

    function previewPageUrl() {
        var pages = form.querySelector('[data-cz-preview-pages]');
        var base = pages ? pages.getAttribute('data-base-url') : '';
        if (!base) { return ''; }
        var active = pages.querySelector('button[data-page].is-active');
        var page = active ? active.getAttribute('data-page') : 'dashboard';
        return page === 'dashboard' ? base : base.replace(/\/dashboard$/, '/' + page);
    }

    // The preview's shell branch (sidebar vs topbar) is rendered server-side,
    // so switching navigation reloads the frame with the requested shell;
    // handlePreviewLoad re-applies every other unsaved value on top.
    function reloadPreviewShell(navValue) {
        var base = previewPageUrl();
        if (!previewFrame || !base) { return; }
        var url = base + '?nav=' + encodeURIComponent(navValue) + '&_cz_reload=' + Date.now();
        if (previewUrl) { previewUrl.textContent = base + '?nav=' + encodeURIComponent(navValue); }
        previewFrame.src = url;
    }

    function handlePreviewLoad() {
        pushToPreview();
        pushLayout();
        pushDecoration();
    }

    if (previewFrame) {
        previewFrame.addEventListener('load', handlePreviewLoad);
    }
    var decorationField = form.querySelector('[name="decoration"]');
    if (decorationField) {
        decorationField.addEventListener('change', pushDecoration);
    }

    // The guest navigation the preview must show: the guest select's value
    // when set, otherwise the inherited main navigation (the same rule
    // Settings::resolveLayout() applies to a blank guest override).
    function effectiveGuestNavigation() {
        var guestNav = form.querySelector('select[name="layout[guest_navigation]"]');
        if (guestNav && guestNav.value) { return guestNav.value; }
        var mainNav = form.querySelector('select[name="layout[navigation]"]');
        return mainNav && mainNav.value ? mainNav.value : 'sidebar';
    }

    form.addEventListener('change', function (event) {
        var target = event.target;
        if (marksDirty(target)) { markDirty(); }
        if (target && target.name && target.name.indexOf('layout[') === 0) {
            if (target.name === 'layout[navigation]') {
                // A guest page inherits this value while its guest select is
                // blank, so the reload must use the effective navigation —
                // not just the newly picked main value.
                reloadPreviewShell(previewPageIsGuest() ? effectiveGuestNavigation() : target.value);
            } else if (target.name === 'layout[guest_navigation]') {
                // The shell branch is server-rendered; switching the guest
                // navigation re-renders a guest page the same way. A blank
                // guest select inherits the MAIN navigation, never a
                // hardcoded sidebar.
                pushLayout();
                if (previewPageIsGuest()) {
                    reloadPreviewShell(effectiveGuestNavigation());
                }
            } else {
                pushLayout();
            }
            syncSidebarOnlyFields();
        }
    });

    /* Any typed edit marks the form dirty (the pill appears); the pill
       hides again on submit, and a full page reload after save/reset
       clears the state. Form-ASSOCIATED controls (the dark-mode checkbox
       and the import file input) live inside this form's DOM but post to
       their own forms, so they never dirty the style form. */
    function marksDirty(target) {
        return !!target && !!target.name && (!target.form || target.form === form);
    }
    form.addEventListener('input', function (event) {
        if (marksDirty(event.target)) { markDirty(); }
    });

    /* Submit: only real exceptions are stored as overrides. */
    form.addEventListener('submit', function () {
        // Disabled sidebar-only selects must still carry their pre-switch
        // values so a Topbar save never silently resets side/mode.
        form.querySelectorAll('[data-cz-sidebar-only] select, [data-cz-guest-sidebar-only] select').forEach(function (select) {
            select.disabled = false;
        });
        form.querySelectorAll('[data-cz-token-input]').forEach(function (field) {
            var container = field.closest('[data-cz-var]');
            if (!container) { return; }
            field.disabled = field.value === container.getAttribute('data-generated');
        });
        if (dirtyPill) { dirtyPill.hidden = true; }
    });
    window.addEventListener('pageshow', function () {
        form.querySelectorAll('[data-cz-token-input]').forEach(function (field) { field.disabled = false; });
    });

    var scheduledPush = null;
    function schedulePreviewPush() {
        previewSeq++;
        if (scheduledPush) { window.clearTimeout(scheduledPush); }
        scheduledPush = window.setTimeout(pushToPreview, 120);
    }

    /* First generated set: seed from the server-rendered data attributes. */
    lastGenerated = { light: {}, dark: {} };
    form.querySelectorAll('[data-cz-var]').forEach(function (container) {
        var mode = container.getAttribute('data-scheme');
        var key = container.getAttribute('data-token');
        if (!Object.hasOwn(lastGenerated, mode) || !/^[a-z][a-z0-9_]*$/.test(key)) { return; }
        tokenKeys.add(key);
        lastGenerated[mode][key] = container.getAttribute('data-generated');
    });

    /* The tokens endpoint URL is rendered by the view. */
    var tokensUrlInput = document.getElementById('cza-tokens-url');
    if (tokensUrlInput) {
        form.setAttribute('data-tokens-url', tokensUrlInput.value);
    }
    var previewTokensUrlInput = document.getElementById('cza-preview-tokens-url');
    if (previewTokensUrlInput) {
        form.setAttribute('data-preview-tokens-url', previewTokensUrlInput.value);
    }

    // Seed a preview that finished loading before this deferred script ran;
    // the load listener above reapplies the current value after every reload.
    // The preview pane is position:sticky; shadow it once it pins below the
    // sticky shell header so scrolled content reads as passing under it.
    // The sticky top is the header's ACTUAL height (it grows a wrapped tab
    // row on narrow containers), read live from the rendered header.
    if (previewBox) {
        var header = document.querySelector('.cza-header');
        var stickyTop = function () {
            var top = header ? header.getBoundingClientRect().bottom : 0;
            return top > 0 ? top : 1;
        };
        var syncStuck = function () {
            previewBox.classList.toggle('is-stuck', previewBox.getBoundingClientRect().top <= stickyTop() + 1);
        };
        syncStuck();
        window.addEventListener('scroll', syncStuck, { passive: true });
        if (header && typeof window.ResizeObserver === 'function') {
            new ResizeObserver(syncStuck).observe(header);
        }
    }

    /* Shadow generator rows: keep the trailing <output> in step with the
       slider (the preview itself re-derives through the token engine). */
    form.querySelectorAll('input[type="range"][data-cz-shadow-unit]').forEach(function (slider) {
        var output = slider.closest('.cza-shadow-row');
        output = output ? output.querySelector('[data-cz-shadow-output]') : null;
        if (!output) { return; }
        var syncShadowOutput = function () {
            output.textContent = slider.value + slider.getAttribute('data-cz-shadow-unit');
        };
        slider.addEventListener('input', syncShadowOutput);
        slider.addEventListener('change', syncShadowOutput);
        syncShadowOutput();
    });

    syncSidebarOnlyFields();
    handlePreviewLoad();
})();

