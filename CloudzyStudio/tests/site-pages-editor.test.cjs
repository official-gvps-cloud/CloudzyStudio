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

async function bootEditor(documentState, registry = { text: { label: 'Text', fields: [] } }) {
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

    const maps = {
        '[data-sp-status]': makeElement('div'),
        '[data-sp-sections]': makeElement('div'),
        '[data-sp-history]': makeElement('div'),
        '[data-sp-history-list]': makeElement('div'),
        '[data-sp-save]': makeElement('button'),
        '[data-sp-general="title"]': Object.assign(makeElement('input'), { value: '' }),
        '[data-sp-general="description"]': Object.assign(makeElement('input'), { value: '' })
    };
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
    const fetch = (url, options) => {
        requests.push({ url, body: JSON.parse(options.body) });
        return Promise.resolve({ ok: true, json: () => Promise.resolve({ success: true, message: 'ok' }) });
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
