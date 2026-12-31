const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const state = require('../assets/js/page-builder-state.js');
const templateOperations = require('../assets/js/page-template-operations.js');
const source = name => fs.readFileSync(require.resolve(`../assets/js/${name}.js`), 'utf8');
const origin = 'https://studio.test';
const token = 'abcd'.repeat(6);
const page = (count = 1) => ({
    schema: 1,
    sections: Array.from({length: count}, (_, i) => ({
        id: `s${i}`, layout: 'full', background: 'default',
        columns: [{width: 12, widgets: [{id: `w${i}`, type: 'text', props: {text: 'before', items: [{title: 'first'}]}}]}]
    }))
});

function editor(documentText, resume = token, options = {}) {
    const requests = [], messages = [], error = {}, toast = {}, frame = {contentWindow: {}};
    const attrs = {'data-draft-url': '/draft', 'data-draft-token': resume};
    const sectionPresets = options.sectionPresets || {};
    const pageTemplates = options.pageTemplates || {};
    const widgetRegistry = options.widgetRegistry || {};
    function button(buttonAttrs) {
        return {
            attrs: buttonAttrs, listeners: {},
            getAttribute(key) { return Object.hasOwn(this.attrs, key) ? this.attrs[key] : null; },
            addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); },
            fire(type) { (this.listeners[type] || []).forEach(fn => fn({stopPropagation() {}})); }
        };
    }
    const buttons = {
        section: Object.keys(sectionPresets).map(key => button({'data-cz-section-preset': key})),
        template: Object.keys(pageTemplates).map(key => button({'data-cz-page-template': key})),
        append: Object.keys(pageTemplates).map(key => button({'data-cz-page-template-append': key}))
    };
    const root = {
        classList: {toggle() {}},
        querySelectorAll: key => ({
            '[data-cz-section-preset]': buttons.section,
            '[data-cz-page-template]': buttons.template,
            '[data-cz-page-template-append]': buttons.append
        })[key] || [],
        querySelector: key => ({'[data-cz-canvas-frame]': frame, '[data-cz-page-error]': error, '[data-cz-toast]': toast})[key],
        getAttribute: key => attrs[key]
    };
    const window = {
        CZPageBuilderState: state, CZPageTemplateOperations: templateOperations,
        location: {origin, href: origin + '/website'},
        get localStorage() { throw Error('disabled'); },
        addEventListener(type, fn) { if (type === 'message') messages.push(fn); }
    };
    const nodes = {
        'cza-page-document': {textContent: documentText},
        'cza-section-presets': {textContent: JSON.stringify(sectionPresets)},
        'cza-page-templates': {textContent: JSON.stringify(pageTemplates)},
        'cza-widget-registry': {textContent: JSON.stringify(widgetRegistry)}
    };
    const document = {
        getElementById: id => id === 'cza-page-builder' ? root : (nodes[id] || {textContent: 'null'}),
        querySelector() {}, addEventListener() {}
    };
    let autosave;
    const context = vm.createContext({
        window, document, URL, setTimeout() {}, clearTimeout() {}, setInterval(fn) { autosave = fn; },
        async fetch(url, options) {
            requests.push(JSON.parse(options.body));
            return {ok: true, text: async () => JSON.stringify({token, url: '/preview/' + token})};
        }
    });
    vm.runInContext(source('page-builder'), context);
    return {
        requests, error, toast, autosave, context, buttons,
        send(data) { messages.forEach(fn => fn({origin, source: frame.contentWindow, data: {__czCanvas: true, ...data}})); }
    };
}

test('canvas inline-edit messages only update existing own text and item fields', () => {
    const e = editor(JSON.stringify(page()));
    const edit = path => e.send({type: 'inline-edit', widgetId: 'w0', path, value: 'edited'});
    for (const path of ['__proto__.polluted', 'constructor.prototype.polluted', 'items.0.__proto__.polluted',
        'items.0.prototype', 'items.0.constructor', 'items.length', 'items.9.title', 'items.0', 'unknown', 'text.length']) {
        edit(path);
    }
    assert.equal(vm.runInContext('Object.prototype.polluted', e.context), undefined);
    e.autosave();
    assert.equal(e.requests.length, 1);
    edit('text');
    edit('items.0.title');
    e.autosave();
    assert.deepEqual(e.requests[1].document.sections[0].columns[0].widgets[0].props,
        {text: 'edited', items: [{title: 'edited'}]});
    assert.equal(state.editText(Object.create({text: 'inherited'}), 'text', 'after'), false);
});

test('inserted section presets and page templates normalize missing editable props', () => {
    const registry = {
        image: {
            label: 'Image', fields: [
                {key: 'src', type: 'image'}, {key: 'alt', type: 'text'}, {key: 'caption', type: 'text'}
            ]
        },
        'docker-apps': {
            label: 'Docker', fields: [
                {key: 'eyebrow', type: 'text'}, {key: 'title', type: 'text'}
            ], variants: ['showcase']
        }
    };
    const preset = {
        section: {
            id: 'preset-section', layout: 'full', background: 'default',
            columns: [{width: 12, widgets: [{id: 'preset-widget', type: 'image', props: {src: ''}}]}]
        }
    };
    const template = {
        label: 'Starter',
        document: {
            schema: 1,
            sections: [{
                id: 'tpl-section', layout: 'full', background: 'default',
                columns: [{width: 12, widgets: [{id: 'tpl-widget', type: 'docker-apps', props: {title: 'Apps'}}]}]
            }]
        }
    };
    const e = editor(JSON.stringify(page()), token, {
        widgetRegistry: registry,
        sectionPresets: {media: preset},
        pageTemplates: {starter: template}
    });
    const widgets = request => request.document.sections
        .flatMap(section => section.columns.flatMap(column => column.widgets));

    e.buttons.section[0].fire('click');
    e.autosave();
    const image = widgets(e.requests[1]).find(widget => widget.type === 'image');
    assert.equal(image.props.caption, '');
    assert.equal(Object.hasOwn(image.props, 'caption'), true);
    e.send({type: 'inline-edit', widgetId: image.id, path: 'caption', value: 'Edited caption'});
    e.autosave();
    assert.equal(widgets(e.requests[2]).find(widget => widget.id === image.id).props.caption, 'Edited caption');

    e.buttons.append[0].fire('click');
    e.autosave();
    const docker = widgets(e.requests[3]).find(widget => widget.type === 'docker-apps');
    assert.equal(docker.props.eyebrow, '');
    assert.equal(Object.hasOwn(docker.props, 'eyebrow'), true);
    e.send({type: 'inline-edit', widgetId: docker.id, path: 'eyebrow', value: 'Live apps'});
    e.autosave();
    assert.equal(widgets(e.requests[4]).find(widget => widget.id === docker.id).props.eyebrow, 'Live apps');
});

test('resume uses the server token on first sync; invalid documents never overwrite a draft', () => {
    assert.equal(editor(JSON.stringify(page())).requests[0].token, token);
    assert.equal(editor(JSON.stringify(page()), 'z'.repeat(24)).requests[0].token, undefined);
    for (const raw of ['{', 'null', '{"schema":2,"sections":[]}', '{"schema":1,"sections":[null]}', JSON.stringify(page(41))]) {
        const e = editor(raw);
        assert.equal(e.requests.length, 0);
        assert.match(e.error.textContent, /Could not load/);
    }
});

test('section limit rejects adds, duplicates and moves before removing any source widget', () => {
    const e = editor(JSON.stringify(page(40)));
    for (const message of [{type: 'add-section'}, {type: 'section-duplicate', sectionId: 's0'},
        {type: 'widget-drop-new-section', from: {widgetId: 'w0'}}]) {
        e.toast.textContent = '';
        e.send(message);
        assert.match(e.toast.textContent, /40 sections/);
    }
    e.autosave();
    assert.equal(e.requests.length, 1);
});

test('inspector widths always total 12 and invalid drag spans are ignored', () => {
    for (let count = 1; count <= 4; count++) {
        const columns = Array.from({length: count}, () => ({}));
        for (let width = 1; width <= 12; width++) {
            state.rebalance(columns, count - 1, width);
            assert.equal(state.validSpans(columns.map(c => c.width), count), true);
            assert.equal(columns.at(-1).width, count === 1 ? 12 : Math.min(13 - count, width));
        }
    }
    for (const spans of [[12], [0, 12], [6, 7], [6.5, 5.5], ['6', 6]]) assert.equal(state.validSpans(spans, 2), false);
    const e = editor(JSON.stringify(page()));
    e.send({type: 'column-resize', sectionId: 's0', spans: [8]});
    e.autosave();
    assert.equal(e.requests.length, 1);
});

test('Style keeps quick colours and navigation in sync and filters preview responses', async () => {
    const node = (attrs = {}) => ({
        attrs, classList: {toggle() {}}, listeners: {},
        getAttribute(key) { return attrs[key]; },
        addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); },
        fire(type) { for (const fn of this.listeners[type] || []) fn(); }
    });
    const quick = Object.assign(node(), {name: 'inputs[primary]', value: '#112233', matches: s => s.includes('text')});
    const picker = node({'data-cz-color-for': quick.name});
    const preset = Object.assign(node({'data-preset-inputs': '{"primary":"#abcdef"}'}), {matches: s => s.includes('preset')});
    const nav = {name: 'layout[navigation]', tagName: 'SELECT', value: 'topbar'};
    const button = node({'data-page': 'services'});
    const pages = Object.assign(node({'data-base-url': origin + '/preview/dashboard'}), {
        querySelectorAll: () => [button], querySelector: () => button
    });
    const sent = [];
    const frame = Object.assign(node(), {contentWindow: {postMessage: data => sent.push(data)}});
    const rows = ['light', 'dark'].flatMap(mode => ['primary', 'font_family'].map(key =>
        node({'data-scheme': mode, 'data-token': key, 'data-generated': key === 'primary' ? '#abc' : 'Inter'})));
    const form = Object.assign(node({'data-preview-tokens-url': '/tokens'}), {
        elements: {namedItem: () => quick},
        querySelector: key => ({
            '[data-cz-preview-frame]': frame, '[data-cz-preview-pages]': pages,
            'input[name="inputs[primary]"], select[name="inputs[primary]"]': quick
        })[key],
        querySelectorAll: key => ({
            '[data-cz-quick-input], input[type="radio"][data-cz-preset]': [quick, preset],
            '[data-cz-color-for]': [picker], '[name^="layout["]': [nav], '[data-cz-var]': rows
        })[key] || []
    });
    const document = {getElementById: id => id === 'cza-style-form' ? form : null, addEventListener() {}, querySelector() {}, querySelectorAll: () => []};
    const window = {location: {origin}, addEventListener() {}, setTimeout() {}};
    const response = {light: {primary: '#abc', font_family: "'Inter", unknown: 'bad'},
        dark: {primary: '#abcdef;display:none', font_family: '"Inter", sans-serif'}};
    vm.runInNewContext(source('builder'), {document, window, TextEncoder, fetch: async () => ({ok: true, json: async () => response})});
    await new Promise(resolve => setImmediate(resolve));
    const tokens = sent.find(m => m.type === 'cloudzy-style').tokens;
    assert.deepEqual({...tokens.light}, {primary: '#abc'});
    assert.deepEqual({...tokens.dark}, {font_family: '"Inter", sans-serif'});
    quick.value = '#C09';
    quick.fire('input');
    assert.equal(picker.value, '#cc0099');
    preset.fire('change');
    assert.equal(picker.value, '#abcdef');
    preset.attrs['data-preset-inputs'] = '{';
    preset.fire('change');
    assert.equal(quick.value, '#abcdef');
    button.fire('click');
    const url = new URL(frame.src);
    assert.equal(url.pathname, '/preview/services');
    assert.equal(url.searchParams.get('nav'), 'topbar');
});
