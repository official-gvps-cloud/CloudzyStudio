const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = name => fs.readFileSync(require.resolve(`../assets/js/${name}.js`), 'utf8');
const viewSource = name => fs.readFileSync(require.resolve(`../resources/views/admin/${name}`), 'utf8');
const origin = 'https://studio.test';
const styleView = viewSource('style.blade.php');
const shellView = viewSource('layout.blade.php');
const adminCss = fs.readFileSync(require.resolve('../assets/css/admin.css'), 'utf8');

/* Minimal DOM nodes with just the surface builder.js touches. focus() calls
   are recorded globally so tests can assert where keyboard focus landed. */
const focused = [];
const node = (attrs = {}, extra = {}) => {
    const sets = new Set();
    const n = Object.assign({
        attrs: { ...attrs },
        listeners: {},
        classList: {
            toggle(class_, force) {
                if (force === undefined) { sets.has(class_) ? sets.delete(class_) : sets.add(class_); }
                else if (force) { sets.add(class_); }
                else { sets.delete(class_); }
            },
            contains: class_ => sets.has(class_)
        },
        dataset: {},
        hidden: false,
        open: false,
        checked: false,
        value: '',
        disabled: false,
        children: [],
        focused: false,
        getAttribute(key) { return Object.hasOwn(this.attrs, key) ? this.attrs[key] : null; },
        setAttribute(key, val) { this.attrs[key] = String(val); },
        addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); },
        fire(type, event = {}) {
            for (const fn of this.listeners[type] || []) {
                fn({ key: '', preventDefault() {}, stopPropagation() {}, ...event });
            }
        },
        focus() { this.focused = true; focused.push(this); },
        cloneNode() { return node(this.attrs); },
        contains(target) { return this.subtree.includes(target); },
        appendChild(child) { this.children.push(child); return child; },
        subtree: []
    }, extra);
    /* Mirrors the platform: assigning textContent wipes child nodes, so
       re-syncing the picker summary does not pile up stale swatch clones. */
    let text = typeof extra.textContent === 'string' ? extra.textContent : '';
    Object.defineProperty(n, 'textContent', {
        get() { return text; },
        set(v) { text = v; if (v === '') { n.children.length = 0; } }
    });
    return n;
};

/* A preset dropdown as the view renders it: summary + three brand chips per
   option, the checked radio marked. `bySelector` maps the selectors
   builder.js asks for onto live lookups so answers track mutations. */
function presetPickerForm(state = {}) {
    const names = ['Clearwater', 'Ocean', 'Midnight'];
    const colors = [['#0ea5e9', '#0369a1', '#22d3ee'], ['#2563eb', '#1e40af', '#38bdf8'], ['#111827', '#374151', '#6b7280']];
    const toggle = node({ 'data-cz-picker-toggle': '' });
    const value = node({}, {});
    const swatches = node({});
    const chips = colors[0].map(color => node({ style: `background: ${color}` }));
    const radios = names.map((name, i) => node({ 'data-cz-preset': '', 'data-preset-inputs': JSON.stringify({ primary: colors[i][0] }) }, {
        checked: i === 0,
        matches: s => s.includes('preset')
    }));
    const options = radios.map((radio, i) => {
        const option = node({});
        const nameSpan = node({}, { textContent: names[i] });
        option.querySelector = sel => (sel === '.cza-preset__name' ? nameSpan : null);
        option.querySelectorAll = sel => (sel === '.cza-preset__chip' ? colors[i].map(color => node({ style: `background: ${color}` })) : []);
        radio.closest = sel => (sel === 'label' ? option : null);
        option.subtree = [radio, nameSpan];
        return option;
    });
    const picker = node({ 'data-cz-picker': 'preset' }, {
        subtree: [toggle, value, swatches, ...options, ...radios],
        querySelector: sel => ({ '[data-cz-picker-toggle]': toggle, '[data-cz-picker-value]': value, '[data-cz-picker-swatches]': swatches }[sel] || null),
        querySelectorAll: sel => (sel === '[data-cz-preset]' ? radios : [])
    });
    const quick = node({ name: 'inputs[primary]' }, { value: '#112233', matches: s => s.includes('text') });
    const form = node({ 'data-preview-tokens-url': '/tokens' }, {
        elements: { namedItem: () => quick },
        subtree: [picker],
        querySelector: sel => ({
            '[data-cz-picker="preset"]': picker,
            '[data-cz-preview-frame]': undefined,
            'input[name="inputs[primary]"], select[name="inputs[primary]"]': quick
        })[sel],
        querySelectorAll: sel => ({
            '[data-cz-quick-input], input[type="radio"][data-cz-preset]': [quick, ...radios],
            '[data-cz-color-for]': [], '[data-cz-token-input]': [], '[data-cz-var]': []
        })[sel] || []
    });
    const document = {
        clickListeners: [],
        getElementById: id => (id === 'cza-style-form' ? form : null),
        addEventListener(type, fn) { if (type === 'click') { this.clickListeners.push(fn); } },
        querySelector: () => null,
        querySelectorAll: () => []
    };
    const window = { location: { origin }, addEventListener() {}, setTimeout() { return 0; }, clearTimeout() {} };
    vm.runInNewContext(source('builder'), { document, window, TextEncoder });
    return { picker, toggle, value, swatches, radios, options, document, form, ...state };
}

test('preset dropdown mirrors the checked preset and closes on pick, Escape and outside clicks', () => {
    const t = presetPickerForm();

    // Initial sync: summary shows the server-rendered selection.
    assert.equal(t.value.textContent, 'Clearwater');
    assert.equal(t.swatches.children.length, 3);
    assert.equal(t.options[0].classList.contains('is-selected'), true);
    assert.equal(t.options[1].classList.contains('is-selected'), false);
    assert.equal(t.toggle.getAttribute('aria-expanded'), 'false');

    // ArrowDown on the closed summary opens and focuses the checked radio.
    focused.length = 0;
    t.toggle.fire('keydown', { key: 'ArrowDown' });
    assert.equal(t.picker.open, true);
    assert.equal(t.toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(focused.at(-1), t.radios[0]);

    // ArrowUp opens and focuses the last option.
    t.picker.open = false;
    focused.length = 0;
    t.toggle.fire('keydown', { key: 'ArrowUp' });
    assert.equal(focused.at(-1), t.radios.at(-1));

    // The details toggle event re-syncs state and moves focus into the list.
    t.picker.open = true;
    t.picker.fire('toggle');
    assert.equal(t.toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(focused.at(-1), t.radios[0]);

    // Choosing another preset updates name + swatches, closes, restores focus.
    t.radios[2].checked = true;
    t.radios[0].checked = false;
    focused.length = 0;
    t.radios[2].fire('change');
    assert.equal(t.value.textContent, 'Midnight');
    assert.equal(t.swatches.children.length, 3);
    assert.equal(t.swatches.children[0].attrs.style, 'background: #111827');
    assert.equal(t.picker.open, false);
    assert.equal(t.toggle.getAttribute('aria-expanded'), 'false');
    assert.equal(t.options[2].classList.contains('is-selected'), true);
    assert.equal(t.options[0].classList.contains('is-selected'), false);
    assert.equal(focused.at(-1), t.toggle);

    // Escape anywhere in the list closes and returns focus to the summary.
    t.picker.open = true;
    focused.length = 0;
    t.picker.fire('keydown', { key: 'Escape' });
    assert.equal(t.picker.open, false);
    assert.equal(focused.at(-1), t.toggle);

    // A click outside closes; a click on an option does not.
    t.picker.open = true;
    t.document.clickListeners.forEach(fn => fn({ target: {} }));
    assert.equal(t.picker.open, false);
    t.picker.open = true;
    t.document.clickListeners.forEach(fn => fn({ target: t.radios[1] }));
    assert.equal(t.picker.open, true);
});

/* Variable editor: two groups of rows per scheme plus the filter bar. */
function variablesForm() {
    const rowsFor = labels => labels.map(label => {
        const labelSpan = node({}, { textContent: label + 'token' });
        const row = node({ 'data-cz-var': '', 'data-token': label.toLowerCase().replace(/\s+/g, '_') });
        row.querySelector = sel => (sel === '.cza-var__label' ? labelSpan : null);
        return row;
    });
    const makeGroup = rows => {
        const group = node({});
        group.querySelectorAll = sel => {
            if (sel === 'details') { return groups; }
            if (sel === '[data-cz-var]') { return rows; }
            if (sel === '[data-cz-var]:not([hidden])') { return rows.filter(row => !row.hidden); }
            return [];
        };
        return group;
    };
    const lightRows = rowsFor(['Primary brand', 'Border color']);
    const darkRows = rowsFor(['Link color', 'Overlay']);
    const groups = [makeGroup([lightRows[0]]), makeGroup([lightRows[1]])];
    groups[0].open = true;
    const lightPanel = node({ 'data-cz-vars-scheme': 'light' });
    lightPanel.querySelectorAll = sel => (sel === '[data-cz-var]' ? lightRows : (sel === 'details' ? groups : []));
    const darkPanel = node({ 'data-cz-vars-scheme': 'dark' }, { hidden: true });
    darkPanel.querySelectorAll = sel => (sel === '[data-cz-var]' ? darkRows : (sel === 'details' ? [] : []));
    const search = node({ 'data-cz-var-search': '' });
    const count = node({ 'data-cz-var-count': '' });
    const empty = node({ 'data-cz-var-empty': '' }, { hidden: true });
    const buttons = {
        light: [node({ 'data-scheme': 'light' }), node({ 'data-scheme': 'light' })],
        dark: [node({ 'data-scheme': 'dark' }), node({ 'data-scheme': 'dark' })]
    };
    const schemeGroups = [0, 1].map(i => {
        const group = node({ 'data-cz-scheme-toggle': '' });
        group.querySelectorAll = sel => (sel === 'button[data-scheme]' ? [buttons.light[i], buttons.dark[i]] : []);
        return group;
    });
    const form = node({}, {
        subtree: [lightPanel, darkPanel, search],
        querySelector: sel => {
            if (sel === '[data-cz-var-search]') { return search; }
            if (sel === '[data-cz-var-count]') { return count; }
            if (sel === '[data-cz-var-empty]') { return empty; }
            if (sel === '[data-cz-vars-scheme]:not([hidden])') { return [lightPanel, darkPanel].find(panel => !panel.hidden); }
            return undefined;
        },
        querySelectorAll: sel => {
            if (sel === '[data-cz-vars-scheme]') { return [lightPanel, darkPanel]; }
            if (sel === '[data-cz-var]') { return [...lightRows, ...darkRows]; }
            if (sel === '[data-cz-token-input]') { return []; }
            return [];
        }
    });
    const document = {
        getElementById: id => (id === 'cza-style-form' ? form : null),
        addEventListener() {},
        querySelector: () => null,
        querySelectorAll: sel => (sel === '[data-cz-scheme-toggle]' ? schemeGroups : [])
    };
    const window = { location: { origin }, addEventListener() {}, setTimeout() { return 0; }, clearTimeout() {} };
    vm.runInNewContext(source('builder'), { document, window, TextEncoder });
    return { search, count, empty, lightPanel, darkPanel, lightRows, darkRows, groups, buttons, form };
}

test('variable filter narrows rows and groups by label or token name and survives scheme switches', () => {
    const t = variablesForm();

    // Unfiltered: the count stays quiet and nothing is hidden.
    t.search.value = '  ';
    t.search.fire('input');
    assert.equal(t.count.textContent, '');
    assert.equal(t.lightRows.some(row => row.hidden), false);
    assert.equal(t.empty.hidden, true);

    // A label match keeps its row, opens its group and hides the other one.
    t.search.value = 'primary';
    t.search.fire('input');
    assert.equal(t.lightRows[0].hidden, false);
    assert.equal(t.lightRows[1].hidden, true);
    assert.equal(t.groups[0].hidden, false);
    assert.equal(t.groups[0].open, true);
    assert.equal(t.groups[1].hidden, true);
    assert.equal(t.count.textContent, '1 of 2');
    assert.equal(t.empty.hidden, true);

    // The token name matches too (border_color row, searched by its key).
    t.search.value = 'border_color';
    t.search.fire('input');
    assert.equal(t.lightRows[1].hidden, false);
    assert.equal(t.lightRows[0].hidden, true);
    assert.equal(t.count.textContent, '1 of 2');

    // No matches: empty state on, groups out of the flow, count honest.
    t.search.value = 'zzz';
    t.search.fire('input');
    assert.equal(t.lightRows.every(row => row.hidden), true);
    assert.equal(t.groups.every(group => group.hidden), true);
    assert.equal(t.count.textContent, '0 of 2');
    assert.equal(t.empty.hidden, false);

    // Escape clears the filter and restores the full list.
    t.search.fire('keydown', { key: 'Escape' });
    assert.equal(t.search.value, '');
    assert.equal(t.lightRows.some(row => row.hidden), false);
    assert.equal(t.groups.every(group => group.hidden), false);
    assert.equal(t.count.textContent, '');

    // Switching scheme hides the light rows, shows the dark ones, and the
    // still-active filter re-applies against the dark labels.
    t.search.value = 'link';
    t.search.fire('input');
    t.buttons.dark[0].fire('click');
    assert.equal(t.lightPanel.hidden, true);
    assert.equal(t.darkPanel.hidden, false);
    assert.equal(t.darkRows[0].hidden, false);
    assert.equal(t.darkRows[1].hidden, true);
    assert.equal(t.count.textContent, '1 of 2');
    assert.equal(t.buttons.dark[0].classList.contains('is-active'), true);
    assert.equal(t.buttons.light[1].classList.contains('is-active'), false);
    assert.equal(t.buttons.dark[1].getAttribute('aria-pressed'), 'true');
    assert.equal(t.buttons.light[0].getAttribute('aria-pressed'), 'false');
});

/* Scheme switches must keep driving the preview: the toolbar and the
   variable bar stay in sync and the sanitized token push still posts. */
test('scheme switches keep both toggles in sync and preserve the preview push', async () => {
    const messages = [];
    const frame = node({ 'data-cz-preview-frame': 'x' }, { contentWindow: { postMessage: data => messages.push(data) } });
    const pages = node({ 'data-base-url': origin + '/preview/dashboard' }, { querySelectorAll: () => [] });
    const container = (scheme, token, generated) => {
        const field = node({ 'data-cz-token-input': 'x' }, { value: generated });
        const wrap = node({ 'data-cz-var': '', 'data-token': token, 'data-scheme': scheme, 'data-generated': generated });
        wrap.querySelector = sel => (sel === '[data-cz-token-input]' ? field : null);
        field.closest = () => wrap;
        return field;
    };
    const fields = [container('light', 'primary', '#abc'), container('dark', 'link_color', '#123456')];
    const form = node({ 'data-preview-tokens-url': '/tokens' }, {
        querySelector: sel => ({
            '[data-cz-preview-frame]': frame,
            '[data-cz-preview]': undefined,
            '[data-cz-preview-url]': undefined,
            '[data-cz-preview-pages]': pages,
            '[data-cz-picker="preset"]': undefined,
            '[data-cz-var-search]': undefined,
            '[data-cz-device-toggle]': undefined,
            '[name="decoration"]': undefined,
            '.cza-toolbar': undefined,
            'select[name="layout[navigation]"]': undefined,
            'input[type="checkbox"][name="layout[condensed]"]': undefined,
            'input[type="checkbox"][name="layout[boxed]"]': undefined
        })[sel],
        querySelectorAll: sel => ({
            '[data-cz-quick-input], input[type="radio"][data-cz-preset]': [],
            '[data-cz-color-for]': [], '[data-cz-token-input]': fields,
            '[data-cz-var]': fields.map(field => field.closest()),
            '[data-cz-vars-scheme]': [], '[name^="layout["]': [], '[data-cz-sidebar-only]': []
        })[sel] || []
    });
    const buttons = {
        light: [node({ 'data-scheme': 'light' }), node({ 'data-scheme': 'light' })],
        dark: [node({ 'data-scheme': 'dark' }), node({ 'data-scheme': 'dark' })]
    };
    const schemeGroups = [0, 1].map(i => {
        const group = node({ 'data-cz-scheme-toggle': '' });
        group.querySelectorAll = sel => (sel === 'button[data-scheme]' ? [buttons.light[i], buttons.dark[i]] : []);
        return group;
    });
    const document = {
        getElementById: id => (id === 'cza-style-form' ? form : null),
        addEventListener() {},
        querySelector: () => null,
        querySelectorAll: sel => (sel === '[data-cz-scheme-toggle]' ? schemeGroups : [])
    };
    const window = { location: { origin }, addEventListener() {}, setTimeout() { return 0; }, clearTimeout() {} };
    vm.runInNewContext(source('builder'), {
        document, window, TextEncoder,
        fetch: async () => ({ ok: true, json: async () => ({ light: {}, dark: {} }) })
    });
    await new Promise(resolve => setImmediate(resolve));

    buttons.dark[0].fire('click');
    await new Promise(resolve => setImmediate(resolve));
    const push = messages.filter(message => message.type === 'cloudzy-style').at(-1);
    assert.ok(push, 'scheme switch did not post a preview token push');
    assert.equal(push.theme, 'dark');
    assert.deepEqual({ ...push.tokens.light }, {});
    assert.deepEqual({ ...push.tokens.dark }, {});
    assert.equal(buttons.dark[0].classList.contains('is-active'), true);
    assert.equal(buttons.dark[1].classList.contains('is-active'), true);
    assert.equal(buttons.light[0].classList.contains('is-active'), false);
    assert.equal(buttons.light[0].getAttribute('aria-pressed'), 'false');
    assert.equal(buttons.dark[1].getAttribute('aria-pressed'), 'true');
});

/* ── Static structure of the rebuilt Style screen ──────────────────────── */

test('the Style screen renders the 3-pane structure with accordion sections', () => {
    assert.match(styleView, /class="cza-style"/);
    assert.match(styleView, /class="cza-grid cza-grid--style"/);
    assert.match(styleView, /class="cza-style__panel"/);
    assert.match(styleView, /class="cza-style__stage"/);
    for (const section of ['Quick', 'Brand colours', 'Fonts', 'Shape', 'Layout', 'Background']) {
        assert.match(styleView, new RegExp(`<summary class="cza-acc__summary">${section}</summary>`), section);
    }
    // Every accordion section stays inside the single native form.
    const formStart = styleView.indexOf('id="cza-style-form"');
    const formEnd = styleView.indexOf('</form>', formStart);
    const form = styleView.slice(formStart, formEnd);
    for (const needle of ['data-cz-picker="preset"', 'name="inputs[{{ $key }}]"', 'name="inputs[shadow_hue]"',
        'name="inputs[font_body]"', 'name="inputs[radius_base]"', 'name="layout[navigation]"', 'name="decoration"']) {
        assert.ok(form.includes(needle), needle);
    }
});

test('brand colours carry combined swatch+hex fields with a server-derived scale', () => {
    assert.match(styleView, /class="cza-color-row"/);
    assert.match(styleView, /class="cza-scale"/);
    assert.match(styleView, /Style::derivedScale\(\$style\['inputs'\]\[\$key\]\)/);
    // The scale is display-only: no POST keys inside it.
    assert.doesNotMatch(styleView, /name="[^"]*cza-scale/);
    assert.match(adminCss, /\.cza-scale__step b\s*\{/);
});

test('the shadow generator feeds the token pipeline with an optional hue', () => {
    for (const key of ['shadow_blur', 'shadow_strength', 'shadow_offset', 'shadow_hue']) {
        assert.match(styleView, new RegExp(`name="inputs\\[${key}\\]"`), key);
    }
    assert.match(styleView, /data-cz-shadow-output/);
    assert.match(styleView, /data-cz-color-for="inputs\[shadow_hue\]"/);
    assert.match(adminCss, /\.cza-shadow-row\s*\{/);
});

test('the variables card has group chips with counts, keyboard accessible', () => {
    assert.match(styleView, /data-cz-var-groups/);
    assert.match(styleView, /data-cz-var-chip=""/);
    assert.match(styleView, /data-cz-var-chip="\{\{ \$group \}\}"/);
    assert.match(styleView, /aria-pressed="false"/);
    assert.match(styleView, /data-cz-var-group="\{\{ \$group \}\}"/);
    assert.match(adminCss, /\.cza-vars__groups button\s*\{/);
});

test('the preview pane fills the viewport with the sticky action cluster', () => {
    assert.match(styleView, /data-cz-preview-pages/);
    assert.match(styleView, /data-cz-device-toggle/);
    assert.match(styleView, /data-cz-scheme-toggle/);
    assert.match(styleView, /data-cz-preview-url/);
    assert.match(adminCss, /--cza-header-h:\s*56px/);
    assert.match(adminCss, /\.cza-preview\s*\{[^}]*height:\s*calc\(100vh - var\(--cza-header-h\)/);
    // The guest storefront chip previews the logged-out shell through the
    // full client layout, next to the auth-shell sign-in chip.
    assert.match(styleView, /'storefront' => 'Guest storefront'/);
    assert.match(styleView, /'login' => 'Sign-in'/);
    assert.match(styleView, /data-page="\{\{ \$page \}\}"/);
    // The header grows instead of clipping when the tab strip wraps, and
    // the two-row offsets share the one breakpoint var. The wrap state is
    // a viewport media query, not a container query: .cza-header is the
    // query container itself and a container query never styles its own
    // container, so the released height never applied and the wrapped tab
    // row clipped inside the 56px bar.
    assert.match(adminCss, /@media \(max-width: 1294px\)\s*\{[\s\S]*?\.cza-header\s*\{[^}]*height:\s*auto/);
    assert.match(adminCss, /--cza-header-row2:\s*\d+px/);
    assert.match(adminCss, /\.cza-builder-bar,\s*\n\s*\.cza-vars-card \.cza-vars__bar,\s*\n\s*\.cza \.cza-mail__list\s*\{/);
});

/* Top-level blocks of the flat stylesheet, in source order: a rule or
   at-rule becomes one { prelude, body } entry once its braces balance.
   admin.css uses no nesting and keeps braces out of comments and content
   strings, so a running depth is enough to split it (comments are stripped
   from the captured prelude/body — a leading comment would otherwise ride
   along inside the prelude). Same-specificity overrides (the responsive
   preview/header states) only win when they are printed after the rules
   they must beat, so the test below pins that order instead of trusting
   it. */
const cssBlocks = (css) => {
    const strip = (text) => text.replace(/\/\*[\s\S]*?\*\//g, ' ');
    const blocks = [];
    let depth = 0;
    let preludeStart = 0;
    let bodyStart = -1;
    let prelude = '';
    for (let i = 0; i < css.length; i++) {
        const ch = css[i];
        if (ch === '{') {
            if (depth === 0) { prelude = css.slice(preludeStart, i); bodyStart = i + 1; }
            depth++;
        } else if (ch === '}') {
            depth--;
            if (depth === 0) {
                blocks.push({ start: preludeStart, prelude: strip(prelude).trim(), body: strip(css.slice(bodyStart, i)) });
                preludeStart = i + 1;
            }
        }
    }
    assert.ok(depth === 0, 'admin.css braces balance');
    return blocks;
};

test('responsive preview and header overrides sit after their same-specificity base rules', () => {
    const blocks = cssBlocks(adminCss);
    // The base sticky pane: one top-level `.cza-preview { ... position:
    // sticky ... }` rule.
    const previewBase = blocks.find((b) => !b.prelude.startsWith('@')
        && /\.cza-preview$/.test(b.prelude) && /position:\s*sticky/.test(b.body));
    // The two-row pane pin (1100-1294px) and the stacked release (<=1099px)
    // share the base specificity and must be printed after it, or the base
    // rule beats them and the preview stays sticky on stacked layouts.
    const twoRowPreview = blocks.find((b) => b.prelude === '@media (min-width: 1100px) and (max-width: 1294px)'
        && /\.cza-preview\s*\{/.test(b.body));
    const stackedPreview = blocks.find((b) => b.prelude === '@media (max-width: 1099px)'
        && /\.cza-preview\s*\{[^}]*position:\s*static/.test(b.body));
    assert.ok(previewBase, 'base .cza-preview rule found');
    assert.ok(twoRowPreview, 'two-row .cza-preview override found');
    assert.ok(stackedPreview, 'stacked .cza-preview override found');
    assert.ok(twoRowPreview.start > previewBase.start, 'two-row preview override must follow the base rule');
    assert.ok(stackedPreview.start > previewBase.start, 'stacked preview override must follow the base rule');
    assert.match(stackedPreview.body, /\.cza-preview\s*\{[^}]*height:\s*auto/);
    assert.match(stackedPreview.body, /\.cza-preview\s*\{[^}]*min-height:\s*0/);
    assert.match(stackedPreview.body, /\.cza-preview__frame\s*\{[^}]*min-height:\s*62vh/);
    assert.match(twoRowPreview.body, /top:\s*calc\(var\(--cza-header-h\) \+ var\(--cza-header-row2\)\)/);
    assert.match(twoRowPreview.body, /height:\s*calc\(100vh - var\(--cza-header-h\) - var\(--cza-header-row2\) - var\(--cza-space-4\)\)/);
    // Same for the header: the wrap state (viewport media query, pinned to
    // the two-row offset height) must follow the base 56px rule, and no
    // @container block may style .cza-header itself (a container query
    // cannot style its own container).
    const headerBase = blocks.find((b) => !b.prelude.startsWith('@')
        && /\.cza-header$/.test(b.prelude) && /height:\s*var\(--cza-header-h\)/.test(b.body));
    const headerWrap = blocks.find((b) => b.prelude === '@media (max-width: 1294px)'
        && /\.cza-header\s*\{[^}]*height:\s*auto/.test(b.body));
    assert.ok(headerBase, 'base .cza-header rule found');
    assert.ok(headerWrap, 'viewport media query carries the header wrap state');
    assert.ok(headerWrap.start > headerBase.start, 'header wrap state must follow the base header rule');
    assert.match(headerWrap.body, /min-height:\s*calc\(var\(--cza-header-h\) \+ var\(--cza-header-row2\)\)/);
    assert.match(headerWrap.body, /padding-block:\s*var\(--cza-space-2\)/);
    assert.match(headerWrap.body, /\.cza-header \.cza-tabs\s*\{[^}]*flex-basis:\s*100%/);
    assert.ok(!blocks.some((b) => b.prelude.startsWith('@container')
        && /(^|[;{])\s*\.cza-header\s*\{/.test(b.body)), 'no @container block styles .cza-header itself');
});

test('the shell header is a sticky single row with light text tabs', () => {
    assert.match(shellView, /class="cza-header"/);
    assert.match(shellView, /cza-brand__title">Cloudzy Studio <span class="cza-brand__sub"/);
    // The version reads as its own tiny chip, not glued to the screen name.
    assert.match(shellView, /<span class="cza-version" title="Cloudzy Studio version">v\{\{ \$version \}\}<\/span>/);
    // The header is pinned to exactly one 56px row (the core admin h1
    // line-height must not inflate it).
    assert.match(adminCss, /\.cza-header\s*\{[^}]*position:\s*sticky;[^}]*top:\s*0;/);
    assert.match(adminCss, /\.cza-header\s*\{[^}]*height:\s*var\(--cza-header-h\);/);
    assert.match(adminCss, /\.cza-brand__title\s*\{[^}]*line-height:\s*1\.2;/);
    assert.match(adminCss, /backdrop-filter:\s*blur\(8px\)/);
    // Tabs are light text pills on the header surface — no bordered track.
    assert.doesNotMatch(adminCss, /\.cza-tabs\s*\{[^}]*border:\s*1px solid var\(--cza-line\)/);
    // Active tabs stay clearly visible in both schemes: a soft brand-tinted
    // pill with the deep accent text (dark mode overrides the text colour).
    assert.match(adminCss, /\.cza-tabs a\.is-active\s*\{[^}]*background:\s*color-mix\(in srgb, var\(--cza-primary\) 14%, transparent\);/);
    assert.match(adminCss, /html\[data-app="admin"\]\[data-theme="dark"\] \.cza \.cza-tabs a\.is-active\s*\{[^}]*color: #8ab4e8;/);
});

test('the token layer exposes the space scale, control height and the shared label component', () => {
    for (const token of ['--cza-space-1: 4px', '--cza-space-2: 8px', '--cza-space-3: 12px',
        '--cza-space-4: 16px', '--cza-space-5: 24px', '--cza-control-h: 34px']) {
        assert.ok(adminCss.includes(token), token);
    }
    // The 36px control baseline is gone; every control uses the token.
    assert.doesNotMatch(adminCss, /height:\s*36px/);
    assert.doesNotMatch(adminCss, /min-height:\s*36px/);
    assert.match(adminCss, /\.cza-label,/);
    assert.match(adminCss, /var\(--cza-control-h\)/);
});

test('save/reset and the config import/export live in the preview toolbar', () => {
    assert.match(styleView, /data-cz-dirty-pill hidden/);
    assert.match(styleView, /form="cza-style-form"/);
    assert.match(styleView, /form="cza-reset-form"/);
    assert.match(styleView, /form="cza-import-form"/);
    assert.match(styleView, /enctype="multipart\/form-data"/);
    assert.match(styleView, /route\('cloudzy\.admin\.style\.export'\)/);
    assert.match(styleView, /route\('cloudzy\.admin\.style\.import'\)/);
    // The import file input is form-associated with the sibling form.
    assert.match(styleView, /type="file" name="import_file"[^>]*form="cza-import-form"/);
});

/* ── Unsaved-changes pill and group chips ──────────────────────────────── */

function dirtyPillForm() {
    const pill = node({ 'data-cz-dirty-pill': '' }, { hidden: true });
    // The field mirrors the platform: `name` is a property, not just an
    // attribute, because the dirty listeners read event.target.name.
    const field = node({ name: 'inputs[primary]' }, { value: '#112233', name: 'inputs[primary]', matches: s => s.includes('text') });
    const form = node({}, {
        subtree: [pill, field],
        querySelector: sel => ({
            '[data-cz-dirty-pill]': pill,
            '[data-cz-preview-frame]': undefined,
            '[data-cz-preview]': undefined,
            '[data-cz-preview-url]': undefined,
            '[data-cz-preview-pages]': undefined,
            '[data-cz-picker="preset"]': undefined,
            '[data-cz-var-search]': undefined,
            '[data-cz-var-groups]': undefined,
            '[data-cz-device-toggle]': undefined,
            '[name="decoration"]': undefined,
            'select[name="layout[navigation]"]': undefined,
            'input[type="checkbox"][name="layout[condensed]"]': undefined,
            'input[type="checkbox"][name="layout[boxed]"]': undefined
        })[sel],
        querySelectorAll: sel => ({
            '[data-cz-quick-input], input[type="radio"][data-cz-preset]': [field],
            '[data-cz-color-for]': [], '[data-cz-token-input]': [], '[data-cz-var]': [],
            'input[type="range"][data-cz-shadow-unit]': []
        })[sel] || []
    });
    const document = {
        getElementById: id => (id === 'cza-style-form' ? form : null),
        addEventListener() {},
        querySelector: () => null,
        querySelectorAll: () => []
    };
    const window = { location: { origin }, addEventListener() {}, setTimeout() { return 0; }, clearTimeout() {} };
    vm.runInNewContext(source('builder'), { document, window, TextEncoder });
    return { pill, field, form };
}

test('edits reveal the unsaved pill and submitting hides it again', () => {
    const t = dirtyPillForm();
    assert.equal(t.pill.hidden, true, 'a fresh form is not dirty');

    // Only named field edits count as dirty.
    t.form.fire('input', { target: t.field });
    assert.equal(t.pill.hidden, false);
    t.form.fire('change', { target: t.field });
    assert.equal(t.pill.hidden, false);

    // Saving submits the same native form and clears the pill.
    t.form.fire('submit');
    assert.equal(t.pill.hidden, true);
});

/* Form-ASSOCIATED controls (dark-mode checkbox, import file input) live in
   the style form's DOM but post to their own forms: they must never mark
   the style form dirty. */
test('form-associated controls owned by sibling forms never mark the style form dirty', () => {
    const t = dirtyPillForm();
    // The platform exposes `form` as the owning <form> element; the stub
    // stands in with a truthy non-form value (a sibling form's id).
    const darkMode = node({ name: 'dark_mode_enabled' }, { name: 'dark_mode_enabled', form: 'cja-darkmode-form' });
    const importFile = node({ name: 'import_file' }, { name: 'import_file', form: 'cja-import-form' });

    t.form.fire('change', { target: darkMode });
    t.form.fire('input', { target: darkMode });
    t.form.fire('change', { target: importFile });
    assert.equal(t.pill.hidden, true, 'the sibling-form controls do not dirty the style form');

    // A control that posts to the style form itself still dirties it.
    const owned = node({ name: 'inputs[primary]' }, { name: 'inputs[primary]', form: t.form });
    t.form.fire('input', { target: owned });
    assert.equal(t.pill.hidden, false, 'a same-form control dirties the style form');
    t.form.fire('submit');
    assert.equal(t.pill.hidden, true);
});

/* Guest sidebar-only fields react to the EFFECTIVE navigation: a blank
   guest select inherits the main layout's current value. */
test('guest sidebar fields disable while the inherited main navigation is topbar', () => {
    const builds = (mainNavValue, guestNavValue) => {
        const mainNav = node({ name: 'layout[navigation]' }, { tagName: 'SELECT', name: 'layout[navigation]', value: mainNavValue });
        const guestNav = node({ name: 'layout[guest_navigation]' }, { tagName: 'SELECT', name: 'layout[guest_navigation]', value: guestNavValue });
        const mainField = node({ 'data-cz-sidebar-only': '' }, { hasAttribute: k => Object.hasOwn(mainField.attrs, k) });
        const guestField = node({ 'data-cz-guest-sidebar-only': '' }, { hasAttribute: k => Object.hasOwn(guestField.attrs, k) });
        const guestMode = node({}, { tagName: 'SELECT' });
        const mainMode = node({}, { tagName: 'SELECT' });
        mainField.querySelectorAll = () => [mainMode];
        guestField.querySelectorAll = () => [guestMode];
        const form = node({}, {
            subtree: [mainField, guestField],
            querySelector: sel => ({
                'select[name="layout[navigation]"]': mainNav,
                'select[name="layout[guest_navigation]"]': guestNav
            })[sel],
            querySelectorAll: sel => ({
                '[data-cz-sidebar-only], [data-cz-guest-sidebar-only]': [mainField, guestField]
            })[sel] || []
        });
        const document = {
            getElementById: id => (id === 'cza-style-form' ? form : null),
            addEventListener() {},
            querySelector: () => null,
            querySelectorAll: () => []
        };
        const window = { location: { origin }, addEventListener() {}, setTimeout() { return 0; }, clearTimeout() {} };
        vm.runInNewContext(source('builder'), { document, window, TextEncoder });
        return { form, mainNav, guestNav, mainField, guestField, mainMode, guestMode };
    };

    // Blank guest select + Topbar main: the guest sidebar fields disable.
    let t = builds('topbar', '');
    assert.equal(t.guestMode.disabled, true, 'guest mode disabled while inheriting a topbar main');
    assert.equal(t.mainMode.disabled, true);
    assert.equal(t.guestField.getAttribute('data-cz-guest-sidebar-only'), 'disabled');

    // Switching the MAIN nav reacts (blank guest select inherits it). The
    // change listener lives on the form, so the event fires there.
    t.mainNav.value = 'sidebar';
    t.form.fire('change', { target: t.mainNav });
    assert.equal(t.guestMode.disabled, false, 'blank guest select becomes enabled when main goes sidebar');

    // An explicit guest Topbar disables the guest fields even under a
    // Sidebar main layout.
    t = builds('sidebar', 'topbar');
    assert.equal(t.guestMode.disabled, true, 'explicit guest topbar disables guest sidebar fields');
    assert.equal(t.mainMode.disabled, false, 'the main sidebar fields stay enabled');

    // An explicit guest Sidebar keeps the guest fields enabled.
    t = builds('topbar', 'sidebar');
    assert.equal(t.guestMode.disabled, false, 'explicit guest sidebar enables the guest fields');
});

function groupChipsForm() {
    const groups = [['Colors', ['Primary', 'Border color']], ['Typography', ['Body font']]];
    const detailNodes = [];
    const rows = groups.map(([name, labels]) => {
        const detail = node({ 'data-cz-var-group': name });
        const groupRows = labels.map(label => {
            const labelSpan = node({}, { textContent: label + 'token' });
            const row = node({ 'data-cz-var': '', 'data-token': label.toLowerCase().replace(/\s+/g, '_') });
            row.querySelector = sel => (sel === '.cza-var__label' ? labelSpan : null);
            row.closest = sel => (sel === 'details' ? detail : null);
            return row;
        });
        detail.querySelectorAll = sel => {
            if (sel === '[data-cz-var]') { return groupRows; }
            if (sel === '[data-cz-var]:not([hidden])') { return groupRows.filter(row => !row.hidden); }
            return [];
        };
        detailNodes.push(detail);
        return groupRows;
    });
    const panel = node({ 'data-cz-vars-scheme': 'light' });
    panel.querySelectorAll = sel => {
        if (sel === '[data-cz-var]') { return rows.flat(); }
        if (sel === 'details') { return detailNodes; }
        return [];
    };
    const search = node({ 'data-cz-var-search': '' });
    const count = node({ 'data-cz-var-count': '' });
    const empty = node({ 'data-cz-var-empty': '' }, { hidden: true });
    const chips = [node({ 'data-cz-var-chip': '' }), node({ 'data-cz-var-chip': 'Colors' }), node({ 'data-cz-var-chip': 'Typography' })];
    const groupBar = node({ 'data-cz-var-groups': '' });
    groupBar.querySelectorAll = sel => (sel === '[data-cz-var-chip]' ? chips : []);
    const form = node({}, {
        subtree: [panel, search, groupBar],
        querySelector: sel => {
            if (sel === '[data-cz-var-search]') { return search; }
            if (sel === '[data-cz-var-count]') { return count; }
            if (sel === '[data-cz-var-empty]') { return empty; }
            if (sel === '[data-cz-var-groups]') { return groupBar; }
            if (sel === '[data-cz-vars-scheme]:not([hidden])') { return panel; }
            return undefined;
        },
        querySelectorAll: sel => {
            if (sel === '[data-cz-vars-scheme]') { return [panel]; }
            if (sel === '[data-cz-var]') { return rows.flat(); }
            if (sel === '[data-cz-token-input]') { return []; }
            return [];
        }
    });
    const document = {
        getElementById: id => (id === 'cza-style-form' ? form : null),
        addEventListener() {},
        querySelector: () => null,
        querySelectorAll: () => []
    };
    const window = { location: { origin }, addEventListener() {}, setTimeout() { return 0; }, clearTimeout() {} };
    vm.runInNewContext(source('builder'), { document, window, TextEncoder });
    return { search, count, empty, panel, details: detailNodes, rows: rows.flat(), chips };
}

test('group chips narrow the list to one group and compose with the text filter', () => {
    const t = groupChipsForm();

    // Initial state: All is active, nothing is hidden.
    assert.equal(t.chips[0].classList.contains('is-active'), true);
    assert.equal(t.chips[0].getAttribute('aria-pressed'), 'true');
    assert.equal(t.rows.some(row => row.hidden), false);

    // Picking a group keeps its rows, hides the others and opens the group.
    t.chips[1].fire('click');
    assert.equal(t.chips[1].classList.contains('is-active'), true);
    assert.equal(t.chips[1].getAttribute('aria-pressed'), 'true');
    assert.equal(t.chips[0].classList.contains('is-active'), false);
    assert.equal(t.rows[0].hidden, false);
    assert.equal(t.rows[1].hidden, false);
    assert.equal(t.rows[2].hidden, true);
    assert.equal(t.details[1].hidden, true);
    assert.equal(t.count.textContent, '2 of 3');

    // Clicking the same chip again returns to All.
    t.chips[1].fire('click');
    assert.equal(t.chips[1].classList.contains('is-active'), false);
    assert.equal(t.rows.some(row => row.hidden), false);
    assert.equal(t.count.textContent, '');

    // The text filter composes on top of the active group.
    t.chips[1].fire('click');
    t.search.value = 'border';
    t.search.fire('input');
    assert.equal(t.rows[1].hidden, false);
    assert.equal(t.rows[0].hidden, true);
    assert.equal(t.count.textContent, '1 of 3');
    assert.equal(t.empty.hidden, true);

    // No match in the chosen group: the empty state reports it.
    t.search.value = 'zzz';
    t.search.fire('input');
    assert.equal(t.rows.every(row => row.hidden), true);
    assert.equal(t.details.every(detail => detail.hidden), true);
    assert.equal(t.empty.hidden, false);
});
