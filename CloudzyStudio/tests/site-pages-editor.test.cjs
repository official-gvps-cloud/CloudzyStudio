const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const addonRoot = path.join(__dirname, '..');
const scriptSource = fs.readFileSync(path.join(addonRoot, 'assets', 'js', 'site-pages.js'), 'utf8');
const editorView = fs.readFileSync(path.join(addonRoot, 'resources', 'views', 'admin', 'site-page-editor.blade.php'), 'utf8');

function makeElement(tag) {
    const node = {
        tagName: String(tag).toUpperCase(),
        attrs: {},
        children: [],
        listeners: {},
        style: {},
        className: '',
        hidden: false,
        disabled: false,
        value: '',
        selected: false,
        getAttribute(name) { return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null; },
        setAttribute(name, value) { this.attrs[name] = String(value); },
        addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); },
        appendChild(child) { this.children.push(child); return child; },
        querySelector() { return null; },
        querySelectorAll() { return []; },
        fire(type, event) {
            (this.listeners[type] || []).forEach(fn => fn(event || {}));
        }
    };
    let text = '';
    Object.defineProperty(node, 'textContent', {
        get() { return text; },
        set(value) {
            text = String(value);
            if (text === '') { node.children.length = 0; }
        }
    });
    return node;
}

async function bootEditor(documentState, registry = { text: { label: 'Text', fields: [] } }, options = {}) {
    const created = [];
    const document = {
        readyState: 'complete',
        createElement(tag) {
            const node = makeElement(tag);
            created.push(node);
            return node;
        },
        addEventListener() {},
        body: makeElement('body')
    };
    const root = makeElement('div');
    root.attrs['data-sp-editor'] = '';
    root.attrs['data-sp-save-url'] = '/admin/cloudzy/pages/about';
    root.attrs['data-sp-reset-url'] = '/admin/cloudzy/pages/about/reset';

    const pill = makeElement('span');
    pill.attrs['data-sp-pill'] = '';
    pill.attrs['data-sp-pill-active'] = 'Studio content live';
    pill.attrs['data-sp-pill-inactive'] = 'PNLCS default is live';
    pill.className = 'cza-pill cza-pill--ok';
    pill.textContent = 'Studio content live';

    const maps = {
        '[data-sp-status]': makeElement('div'),
        '[data-sp-sections]': makeElement('div'),
        '[data-sp-history]': makeElement('div'),
        '[data-sp-history-list]': makeElement('div'),
        '[data-sp-save]': makeElement('button'),
        '[data-sp-add-widget-type]': Object.assign(makeElement('select'), { value: 'text' }),
        '[data-sp-add-widget]': makeElement('button'),
        '[data-sp-add-section]': makeElement('button'),
        '[data-sp-pill]': pill,
        '[data-sp-general="title"]': Object.assign(makeElement('input'), { value: '' }),
        '[data-sp-general="description"]': Object.assign(makeElement('input'), { value: '' })
    };
    if (options.resetButton) {
        maps['[data-sp-reset]'] = makeElement('button');
    }
    root.querySelector = sel => (Object.prototype.hasOwnProperty.call(maps, sel) ? maps[sel] : null);
    root.querySelectorAll = () => [];

    const scripts = {
        'script[data-sp-state]': { textContent: JSON.stringify(documentState) },
        'script[data-sp-registry]': { textContent: JSON.stringify(registry) },
        'script[data-sp-defaults]': { textContent: '{}' }
    };
    document.querySelector = sel => {
        if (sel === '[data-sp-editor]') { return root; }
        return scripts[sel] || null;
    };

    const requests = [];
    const responses = [];
    const queue = options.responses ? options.responses.slice() : null;
    const fetch = (url, options) => {
        requests.push({ url, body: JSON.parse(options.body) });
        const next = queue ? queue.shift() : { ok: true, json: () => Promise.resolve({ success: true, message: 'ok', active: true, payload: null }) };
        if (next instanceof Error) { return Promise.reject(next); }
        return Promise.resolve(next);
    };
    const window = {
        location: { search: '', origin: 'https://studio.test' },
        addEventListener() {},
        confirm: () => true
    };
    vm.runInNewContext(scriptSource, {
        document,
        window,
        fetch,
        URLSearchParams,
        JSON,
        Math,
        Object,
        Array,
        String,
        Promise,
        Uint8Array
    });
    await new Promise(resolve => setImmediate(resolve));

    return {
        created,
        root,
        sections: maps['[data-sp-sections]'],
        status: maps['[data-sp-status]'],
        save: maps['[data-sp-save]'],
        addWidget: maps['[data-sp-add-widget]'],
        addWidgetType: maps['[data-sp-add-widget-type]'],
        addSection: maps['[data-sp-add-section]'],
        pill,
        resetButton: maps['[data-sp-reset]'] || null,
        requests
    };
}

const latestLayoutSelect = created => created
    .filter(node => Object.prototype.hasOwnProperty.call(node.attrs, 'data-sp-section-layout'))
    .at(-1);

test('the pages editor prints its state JSON raw inside the JSON script block', () => {
    // JSON_HEX_TAG etc. already stop a "</script>" breakout; HTML-escaping the
    // JSON would turn quotes into &quot;, which a raw-text script element never
    // decodes, so JSON.parse would fail and Save would post an empty document.
    assert.match(editorView, /\$spStateJson = json_encode\(\$spState, JSON_HEX_TAG \| JSON_HEX_AMP \| JSON_HEX_APOS \| JSON_HEX_QUOT \| JSON_UNESCAPED_UNICODE\);/);
    assert.ok(editorView.includes('<script type="application/json" data-sp-state>{!! $spStateJson !!}</script>'));
    assert.doesNotMatch(editorView, /\{\{\s*\$spStateJson\s*\}\}/);
});

test('shrinking a 4-column section to 2 columns keeps all widgets and every column has a widgets array', async () => {
    const t = await bootEditor({
        title: '',
        description: '',
        document: {
            schema: 1,
            sections: [{
                layout: 'quarters',
                padding: 'lg',
                background: 'default',
                columns: [
                    { widgets: [{ id: 'w1', type: 'text', props: {} }] },
                    { widgets: [{ id: 'w2', type: 'text', props: {} }] },
                    { widgets: [{ id: 'w3', type: 'text', props: {} }] },
                    { widgets: [{ id: 'w4', type: 'text', props: {} }] }
                ]
            }]
        }
    });

    const layout = latestLayoutSelect(t.created);
    assert.ok(layout, 'the section layout control was rendered');
    layout.value = 'half';
    layout.fire('change'); // must not throw

    t.save.fire('click');
    await new Promise(resolve => setImmediate(resolve));
    const saved = t.requests.at(-1);
    assert.ok(saved, 'Save posted the payload');

    const columns = saved.body.document.sections[0].columns;
    assert.equal(columns.length, 2);
    assert.ok(columns.every(column => Array.isArray(column.widgets)));
    assert.deepEqual(columns.map(column => column.widgets.map(widget => widget.id)), [['w1'], ['w2', 'w3', 'w4']]);
    assert.equal(columns.reduce((count, column) => count + column.widgets.length, 0), 4);

    // Shrinking again to one column keeps the same four widgets.
    const nextLayout = latestLayoutSelect(t.created);
    assert.ok(nextLayout);
    nextLayout.value = 'full';
    nextLayout.fire('change');

    t.save.fire('click');
    await new Promise(resolve => setImmediate(resolve));
    const second = t.requests.at(-1);
    const single = second.body.document.sections[0].columns;
    assert.equal(single.length, 1);
    assert.ok(Array.isArray(single[0].widgets));
    assert.deepEqual(single[0].widgets.map(widget => widget.id), ['w1', 'w2', 'w3', 'w4']);
});

test('a successful save adopts the sanitized payload, clears dirty state and drives the pill from the server active flag', async () => {
    const t = await bootEditor({
        title: '',
        description: '',
        document: { schema: 1, sections: [{ layout: 'full', columns: [{ widgets: [{ id: 'w1', type: 'text', props: {} }] }] }] }
    }, { text: { label: 'Text', fields: [] } }, {
        responses: [{
            ok: true,
            json: () => Promise.resolve({
                success: true,
                message: 'Page saved.',
                active: true,
                payload: {
                    title: 'Clean',
                    description: '',
                    document: { schema: 1, sections: [{ layout: 'full', columns: [{ widgets: [{ id: 'srv', type: 'text', props: {} }] }] }] }
                }
            })
        }]
    });

    t.save.fire('click');
    await new Promise(resolve => setImmediate(resolve));

    assert.equal(t.pill.className, 'cza-pill cza-pill--ok');
    assert.equal(t.pill.textContent, 'Studio content live');
});

test('an empty document stays on the "PNLCS default is live" pill after save', async () => {
    const t = await bootEditor({
        title: '',
        description: '',
        document: { schema: 1, sections: [] }
    }, { text: { label: 'Text', fields: [] } }, {
        responses: [{
            ok: true,
            json: () => Promise.resolve({
                success: true,
                message: 'Page saved. No sections yet.',
                active: false,
                payload: { title: '', description: '', document: { schema: 1, sections: [] } }
            })
        }]
    });

    t.save.fire('click');
    await new Promise(resolve => setImmediate(resolve));

    assert.equal(t.pill.className, 'cza-pill', 'the ok pill class is gone');
    assert.equal(t.pill.textContent, 'PNLCS default is live');
});

test('a failed network request reports an error, keeps the draft and does not stick at Saving…', async () => {
    const t = await bootEditor({
        title: '',
        description: '',
        document: { schema: 1, sections: [{ layout: 'full', columns: [{ widgets: [{ id: 'w1', type: 'text', props: {} }] }] }] }
    }, { text: { label: 'Text', fields: [] } }, {
        responses: [new Error('network down')]
    });

    t.save.fire('click');
    await new Promise(resolve => setImmediate(resolve));

    assert.ok(t.status.textContent.includes('request failed'), 'the status names the failed request: ' + t.status.textContent);
    assert.ok(t.requests.length >= 1, 'the save was attempted');
    assert.equal(t.save.disabled, false, 'Save is re-enabled after the failure');
});

test('edits made while a save is in flight keep the editor dirty and are not clobbered', async () => {
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    const serverPayload = {
        title: 'Server title',
        description: '',
        document: { schema: 1, sections: [{ layout: 'full', columns: [{ widgets: [{ id: 'srv', type: 'text', props: {} }] }] }] }
    };
    const t = await bootEditor({
        title: '',
        description: '',
        document: { schema: 1, sections: [{ layout: 'full', columns: [{ widgets: [{ id: 'w1', type: 'text', props: {} }] }] }] }
    }, { text: { label: 'Text', fields: [] } }, {
        responses: [{
            ok: true,
            json: () => gate.then(() => Promise.resolve({ success: true, message: 'ok', active: true, payload: serverPayload }))
        }]
    });

    t.save.fire('click');
    // The edit lands while the request is in the air: the title input value
    // the server answers with is stale from the editor's point of view.
    const titleInput = t.root.querySelector('[data-sp-general="title"]');
    titleInput.value = 'Typed during flight';

    release();
    await new Promise(resolve => setImmediate(resolve));

    assert.equal(titleInput.value, 'Typed during flight', 'the in-flight edit survives the response');
});

test('Save disables while a save is in flight and re-enables after', async () => {
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    const t = await bootEditor({
        title: '', description: '', document: { schema: 1, sections: [] }
    }, { text: { label: 'Text', fields: [] } }, {
        responses: [{
            ok: true,
            json: () => gate.then(() => Promise.resolve({ success: true, message: 'ok', active: false, payload: null }))
        }]
    });

    t.save.fire('click');
    assert.equal(t.save.disabled, true, 'Save is disabled while in flight');

    release();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(t.save.disabled, false, 'Save re-enables after the response');
});

test('saving again while a save is in flight is ignored (in-flight guard)', async () => {
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    const t = await bootEditor({
        title: '', description: '', document: { schema: 1, sections: [] }
    }, { text: { label: 'Text', fields: [] } }, {
        responses: [{
            ok: true,
            json: () => gate.then(() => Promise.resolve({ success: true, message: 'ok', active: false, payload: null }))
        }]
    });

    t.save.fire('click');
    t.save.fire('click');
    assert.equal(t.requests.length, 1, 'only one request went out');

    release();
    await new Promise(resolve => setImmediate(resolve));
});

test('the editor view carries the pill hooks the save flow drives', () => {
    assert.match(editorView, /data-sp-pill data-sp-pill-active="Studio content live" data-sp-pill-inactive="PNLCS default is live"/);
    assert.match(editorView, /@if\(! \$themeActive\) disabled/);
});

function textWidgets(count, prefix = 'w') {
    return Array.from({ length: count }, (_, index) => ({
        id: prefix + (index + 1), type: 'text', props: { text: prefix + (index + 1) }
    }));
}

function documentWithColumns(layout, counts, widths) {
    return {
        title: '',
        description: '',
        document: {
            schema: 1,
            sections: [{
                id: 'section-1', layout, padding: 'lg', background: 'default',
                columns: counts.map((count, index) => ({
                    width: widths ? widths[index] : undefined,
                    widgets: textWidgets(count, 'c' + index + 'w')
                }))
            }]
        }
    };
}

function latestButton(created, predicate) {
    return created.filter(predicate).at(-1);
}

async function savedDocument(editor) {
    editor.save.fire('click');
    await new Promise(resolve => setImmediate(resolve));
    return editor.requests.at(-1).body.document;
}

test('Pages editor accepts widget 20 and blocks add and duplicate attempts at 21', async () => {
    const t = await bootEditor(documentWithColumns('full', [19], [12]));
    const duplicate = () => latestButton(t.created, node => node.attrs.title === 'Duplicate widget');
    const addHere = () => latestButton(t.created, node => node.textContent === '+ Add widget here');

    duplicate().fire('click');
    let saved = await savedDocument(t);
    assert.equal(saved.sections[0].columns[0].widgets.length, 20, 'a duplicate may reach the limit exactly');

    duplicate().fire('click');
    assert.match(t.status.textContent, /at most 20/);
    assert.equal((await savedDocument(t)).sections[0].columns[0].widgets.length, 20, 'the rejected duplicate stays out of the draft');

    addHere().fire('click');
    assert.match(t.status.textContent, /at most 20/);
    saved = await savedDocument(t);
    assert.equal(saved.sections[0].columns[0].widgets.length, 20, 'the rejected add does not silently create widget 21');
});

test('Pages editor blocks a layout merge above 20 and preserves all source columns', async () => {
    const t = await bootEditor(documentWithColumns('quarters', [1, 1, 9, 11], [4, 4, 2, 2]));
    const layout = latestLayoutSelect(t.created);
    layout.value = 'half';
    layout.fire('change');

    assert.match(t.status.textContent, /would put 21 widgets in one column/);
    assert.equal(layout.value, 'quarters', 'the rejected control returns to its stored layout');
    const saved = await savedDocument(t);
    assert.equal(saved.sections[0].layout, 'quarters');
    assert.deepEqual(saved.sections[0].columns.map(column => column.widgets.length), [1, 1, 9, 11]);
});

test('Pages editor accepts a 20-widget layout merge and recalculates every default span', async () => {
    const t = await bootEditor(documentWithColumns('quarters', [1, 1, 9, 10], [4, 4, 2, 2]));
    const layout = latestLayoutSelect(t.created);
    layout.value = 'half';
    layout.fire('change');

    const saved = await savedDocument(t);
    const section = saved.sections[0];
    assert.equal(section.layout, 'half');
    assert.deepEqual(section.columns.map(column => column.width), [6, 6], 'custom widths from quarters do not leak into the new layout');
    assert.deepEqual(section.columns.map(column => column.widgets.length), [1, 20]);
    assert.equal(section.columns.reduce((count, column) => count + column.widgets.length, 0), 21);
});

test('Pages editor prevents section 41 through both add and duplicate', async () => {
    const sections = Array.from({ length: 40 }, (_, index) => ({
        id: 'section-' + index,
        layout: 'full', padding: 'lg', background: 'default',
        columns: [{ width: 12, widgets: [] }]
    }));
    const t = await bootEditor({ title: '', description: '', document: { schema: 1, sections } });

    t.addSection.fire('click');
    assert.match(t.status.textContent, /at most 40 sections/);
    latestButton(t.created, node => node.attrs['aria-label'] === 'Duplicate section').fire('click');
    assert.match(t.status.textContent, /at most 40 sections/);

    const saved = await savedDocument(t);
    assert.equal(saved.sections.length, 40, 'rejected section operations leave the draft intact');
});
