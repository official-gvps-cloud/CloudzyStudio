const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync(require.resolve('../assets/js/email-templates.js'), 'utf8');
const viewSource = fs.readFileSync(require.resolve('../resources/views/admin/emails.blade.php'), 'utf8');
const cssSource = fs.readFileSync(require.resolve('../assets/css/emails.css'), 'utf8');
const moduleSource = fs.readFileSync(require.resolve('../CloudzyStudioModule.php'), 'utf8');

const config = {
    csrf: 'csrf-token',
    previewDraftUrl: '/admin/cloudzy/emails/5/preview',
    historyUrl: '/admin/cloudzy/emails/5/history',
    restoreUrl: '/admin/cloudzy/emails/5/history/ID/restore',
    fields: {
        invoice: {
            CompanyName: 'Company name',
            client_name: 'Client name',
            invoice_num: 'Invoice number',
            add_card_url: 'Add-card link'
        },
        general: {
            CompanyName: 'Company name',
            client_name: 'Client name'
        }
    }
};

const flush = () => new Promise(resolve => setImmediate(resolve));

/* Minimal DOM nodes with just the surface email-templates.js touches. The
   selector matcher covers the selectors the script asks for: tag names,
   .classes, #ids and [attribute] / [attribute="value"]. */
function matchesSelector(node, selector) {
    if (!node || typeof node.getAttribute !== 'function') return false;
    const attr = /^\[([a-z0-9\-]+)(?:="([^"]*)")?\]$/i.exec(selector);
    if (attr) {
        const value = node.getAttribute(attr[1]);
        if (value === null) return false;
        return attr[2] === undefined || value === attr[2];
    }
    if (selector.startsWith('.')) return node.classList.contains(selector.slice(1));
    if (selector.startsWith('#')) return node.getAttribute('id') === selector.slice(1);
    return node.tagName === selector.toUpperCase();
}

function matchesChain(node, selector) {
    let current = node;
    while (current) {
        if (matchesSelector(current, selector)) return current;
        current = current.parentNode;
    }
    return null;
}

function findAll(root, selector) {
    const found = [];
    const walk = node => {
        for (const child of node.children || []) {
            if (matchesSelector(child, selector)) found.push(child);
            walk(child);
        }
    };
    walk(root);
    return found;
}

function dispatch(target, type, extra = {}) {
    const event = {
        type,
        target,
        currentTarget: null,
        defaultPrevented: false,
        preventDefault() { this.defaultPrevented = true; },
        stopPropagation() { this.stopped = true; },
        ...extra
    };
    let node = target;
    while (node) {
        event.currentTarget = node;
        const listeners = node.listeners && node.listeners[type] ? node.listeners[type].slice() : [];
        for (const fn of listeners) fn(event);
        if (event.stopped) break;
        node = node.parentNode;
    }
    return event;
}

function makeNode(tag, attrs = {}, extra = {}) {
    const classes = new Set();
    const node = {
        tagName: String(tag).toUpperCase(),
        attrs: { ...attrs },
        children: [],
        parentNode: null,
        listeners: {},
        hidden: false,
        disabled: false,
        value: '',
        type: attrs.type || '',
        title: '',
        rows: 0,
        focused: false,
        selectionStart: undefined,
        selectionEnd: undefined,
        classList: {
            add(name) { classes.add(name); },
            remove(name) { classes.delete(name); },
            toggle(name, force) {
                if (force === undefined) {
                    if (classes.has(name)) classes.delete(name); else classes.add(name);
                } else if (force) {
                    classes.add(name);
                } else {
                    classes.delete(name);
                }
            },
            contains(name) { return classes.has(name); }
        },
        get className() { return Array.from(classes).join(' '); },
        set className(value) {
            classes.clear();
            String(value).split(/\s+/).filter(Boolean).forEach(name => classes.add(name));
        },
        getAttribute(key) { return Object.hasOwn(this.attrs, key) ? this.attrs[key] : null; },
        setAttribute(key, value) { this.attrs[key] = String(value); },
        removeAttribute(key) { delete this.attrs[key]; },
        addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); },
        appendChild(child) {
            if (child.parentNode) {
                const index = child.parentNode.children.indexOf(child);
                if (index !== -1) child.parentNode.children.splice(index, 1);
            }
            child.parentNode = this;
            this.children.push(child);
            return child;
        },
        focus() { this.focused = true; },
        setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end; },
        closest(selector) { return matchesChain(this, selector); },
        querySelectorAll(selector) { return findAll(this, selector); },
        querySelector(selector) { return findAll(this, selector)[0] || null; },
        fire(type, extra) { return dispatch(this, type, extra); }
    };
    if (attrs.class) node.className = attrs.class;
    let text = '';
    Object.defineProperty(node, 'textContent', {
        get() { return text; },
        set(value) {
            text = String(value);
            if (text === '') {
                (node.children || []).forEach(child => { child.parentNode = null; });
                node.children.length = 0;
            }
        }
    });
    Object.assign(node, extra);
    return node;
}

function builder(markdown, options = {}) {
    const requests = [];
    const reloads = [];
    const confirms = [];
    const historyItems = options.historyItems || [];
    const restoreResponse = options.restoreResponse || {
        ok: true,
        status: 200,
        data: { success: true, message: 'Snapshot restored.' }
    };

    const root = makeNode('div', { class: 'cza-mail' });
    const form = makeNode('form', { 'data-cz-mail-form': '' });
    const typeSelect = makeNode('select', { id: 'cz-mail-type' });
    typeSelect.value = 'invoice';
    const subject = makeNode('input', { type: 'text', 'data-cz-mail-subject': '' });
    subject.value = options.subject || 'New Invoice #{invoice_num}';
    const message = makeNode('textarea', { name: 'message', 'data-cz-mail-message': '' });
    message.value = markdown;
    const blocksEl = makeNode('div', { 'data-cz-mail-blocks': '' });
    blocksEl.hidden = true;
    const blockControls = makeNode('div', { 'data-cz-mail-block-controls': '' });
    blockControls.hidden = true;
    const sourceWrap = makeNode('div', { 'data-cz-mail-source': '' });
    const chips = makeNode('div', { 'data-cz-mail-chips': '' });
    const unresolvedNote = makeNode('span', { 'data-cz-mail-unresolved': '' });
    unresolvedNote.hidden = true;
    const previewButton = makeNode('button', { type: 'button', 'data-cz-mail-preview': '' });
    previewButton.textContent = 'Update preview';
    const frame = makeNode('iframe', { 'data-cz-mail-frame': '', sandbox: '', referrerpolicy: 'no-referrer' });
    const search = makeNode('input', { type: 'search', 'data-cz-mail-search': '' });
    const historyButton = makeNode('button', { type: 'button', 'data-cz-mail-history': '' });
    const historyPanel = makeNode('div', { 'data-cz-mail-history-panel': '' });
    historyPanel.hidden = true;
    const historyList = makeNode('div', { 'data-cz-mail-history-list': '' });
    const historyStatus = makeNode('p', { 'data-cz-mail-history-status': '' });
    historyStatus.hidden = true;
    const closeHistory = makeNode('button', { type: 'button', 'data-cz-mail-close-history': '' });
    const historyCount = makeNode('span', { 'data-cz-mail-history-count': '' });
    historyCount.hidden = true;
    const countEl = makeNode('span', { 'data-cz-mail-count': '' });
    countEl.textContent = options.countText || '';
    const resetForm = makeNode('form', { 'data-cz-mail-reset': '' });
    const langSelect = makeNode('select', { id: 'cz-mail-lang', 'data-cz-mail-autosubmit': '' });
    const langForm = { submitted: false, submit() { this.submitted = true; } };
    langSelect.form = langForm;

    const modeButtons = [
        makeNode('button', { type: 'button', 'data-cz-mail-mode': 'blocks' }),
        makeNode('button', { type: 'button', 'data-cz-mail-mode': 'source' })
    ];
    modeButtons[0].classList.add('is-active');
    const addButtons = ['heading', 'paragraph', 'button', 'divider'].map(type =>
        makeNode('button', { type: 'button', 'data-cz-mail-add': type }));

    [typeSelect, subject, chips, blocksEl, blockControls, sourceWrap, unresolvedNote, previewButton, historyButton]
        .forEach(child => form.appendChild(child));
    sourceWrap.appendChild(message);

    [form, ...modeButtons, ...addButtons, countEl, historyCount, langSelect, frame, search, historyPanel, resetForm]
        .forEach(child => root.appendChild(child));

    historyPanel.appendChild(historyList);
    historyPanel.appendChild(historyStatus);
    historyPanel.appendChild(closeHistory);

    (options.append || []).forEach(child => root.appendChild(child));

    const configEl = { textContent: JSON.stringify(config) };
    const document = {
        listeners: {},
        getElementById(id) { return id === 'cz-mail-config' ? configEl : null; },
        querySelector(selector) { return selector === '.cza-mail' ? root : null; },
        createElement(tag) { return makeNode(tag); },
        addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); }
    };

    function fetch(url, requestOptions = {}) {
        requests.push({ url, options: requestOptions });
        if (url === config.previewDraftUrl) {
            return Promise.resolve({
                ok: true,
                status: 200,
                text: async () => '<!doctype html><p>preview</p>'
            });
        }
        if (url === config.historyUrl) {
            return Promise.resolve({
                ok: true,
                status: 200,
                json: async () => ({ success: true, items: historyItems })
            });
        }
        if (url.indexOf('/admin/cloudzy/emails/5/history/') === 0 && url.endsWith('/restore')) {
            return Promise.resolve({
                ok: restoreResponse.ok,
                status: restoreResponse.status,
                json: async () => restoreResponse.data
            });
        }
        return Promise.resolve({ ok: false, status: 404, json: async () => ({}), text: async () => '' });
    }

    class FakeFormData {
        constructor(formNode) {
            this.values = {};
            const messageNode = findAll(formNode, '[data-cz-mail-message]')[0];
            this.values.message = messageNode ? messageNode.value : '';
        }
        set(key, value) { this.values[key] = String(value); }
        get(key) { return this.values[key]; }
    }

    const window = {
        confirm(message) {
            confirms.push(String(message));
            return typeof options.confirm === 'function' ? options.confirm(message) : true;
        },
        location: { reload() { reloads.push(true); } }
    };

    vm.runInNewContext(source, { window, document, FormData: FakeFormData, fetch });

    const api = {
        root, form, typeSelect, subject, message, blocksEl, blockControls, sourceWrap, chips,
        unresolvedNote, previewButton, frame, search, historyButton, historyPanel, historyList,
        historyStatus, closeHistory, historyCount, countEl, resetForm, langSelect, langForm,
        modeButtons, addButtons, requests, reloads, confirms,
        blockNodes: () => blocksEl.children.filter(node => node.classList.contains('cza-mail__block')),
        blockTypes: () => api.blockNodes().map(node => node.getAttribute('data-cz-mail-block')),
        blockFields: index => findAll(api.blockNodes()[index], '[data-cz-mail-block-field]'),
        field(index, name) {
            return findAll(api.blockNodes()[index], `[data-cz-mail-block-field="${name}"]`)[0];
        },
        editField(index, name, value) {
            const field = api.field(index, name);
            field.value = value;
            field.fire('input');
            return field;
        },
        action(action, index) {
            const button = findAll(api.blockNodes()[index], '[data-cz-mail-block-action]')
                .find(candidate => candidate.getAttribute('data-cz-mail-block-action') === action);
            if (!button) throw new Error(`No ${action} action on block ${index}`);
            button.fire('click');
            return button;
        },
        findAction(action, index) {
            return findAll(api.blockNodes()[index], '[data-cz-mail-block-action]')
                .find(candidate => candidate.getAttribute('data-cz-mail-block-action') === action);
        },
        findChip(token) {
            return chips.children.find(chip => chip.getAttribute('data-insert') === token);
        },
        focus(node, start, end) {
            if (start !== undefined) node.selectionStart = start;
            if (end !== undefined) node.selectionEnd = end;
            node.fire('focusin');
        }
    };

    return api;
}

test('the builder parses stored markdown into editable blocks and keeps the textarea in sync', () => {
    const markdown = "## Welcome {client_name}\n\nFirst line\nsecond line\n\n"
        + "[Open the invoice](https://panel.example.test/invoice)\n\n---\n\nLast paragraph.";
    const b = builder(markdown);

    assert.equal(b.blocksEl.hidden, false);
    assert.equal(b.blockControls.hidden, false);
    assert.equal(b.sourceWrap.hidden, true);
    assert.deepEqual(b.blockTypes(), ['heading', 'paragraph', 'button', 'divider', 'paragraph']);
    assert.equal(b.message.value, markdown);

    assert.equal(b.field(0, 'text').value, 'Welcome {client_name}');
    assert.equal(b.field(1, 'text').value, 'First line\nsecond line');
    assert.equal(b.field(2, 'label').value, 'Open the invoice');
    assert.equal(b.field(2, 'url').value, 'https://panel.example.test/invoice');
    assert.equal(b.blockFields(3).length, 0, 'a divider has no editable fields');
    assert.equal(b.field(4, 'text').value, 'Last paragraph.');

    assert.equal(b.modeButtons[0].classList.contains('is-active'), true);
    assert.equal(b.modeButtons[0].getAttribute('aria-pressed'), 'true');
    assert.equal(b.modeButtons[1].classList.contains('is-active'), false);
    assert.deepEqual(
        b.chips.children.map(chip => chip.getAttribute('data-insert')),
        ['{CompanyName}', '{client_name}', '{invoice_num}', '{add_card_url}']
    );
});

test('editing a block rewrites the markdown without re-rendering the edited field', () => {
    const b = builder("## Title\n\nFirst paragraph");
    const paragraph = b.field(1, 'text');

    b.editField(1, 'text', 'Changed\nsecond line');
    assert.equal(b.message.value, "## Title\n\nChanged\nsecond line");
    assert.equal(b.field(1, 'text'), paragraph, 'input edits keep the same field node (no focus loss)');

    b.editField(0, 'text', 'New title');
    assert.equal(b.message.value, "## New title\n\nChanged\nsecond line");
});

test('adding, duplicating, moving and removing blocks all rewrite the markdown', () => {
    const b = builder('## Title\n\nFirst paragraph');
    const add = type => b.addButtons.find(button => button.getAttribute('data-cz-mail-add') === type);

    add('heading').fire('click');
    assert.deepEqual(b.blockTypes(), ['heading', 'paragraph', 'heading']);
    assert.equal(b.message.value, '## Title\n\nFirst paragraph\n\n##');
    b.editField(2, 'text', 'Second heading');
    assert.equal(b.message.value, '## Title\n\nFirst paragraph\n\n## Second heading');

    add('button').fire('click');
    b.editField(3, 'label', 'Pay now');
    b.editField(3, 'url', 'https://example.test/pay');
    add('divider').fire('click');
    assert.equal(
        b.message.value,
        '## Title\n\nFirst paragraph\n\n## Second heading\n\n[Pay now](https://example.test/pay)\n\n---'
    );

    // Boundary controls are disabled and do nothing.
    assert.equal(b.findAction('up', 0).disabled, true);
    assert.equal(b.findAction('down', 4).disabled, true);
    b.action('up', 0);
    assert.deepEqual(b.blockTypes(), ['heading', 'paragraph', 'heading', 'button', 'divider']);

    // Move the first heading down one place.
    b.action('down', 0);
    assert.deepEqual(b.blockTypes(), ['paragraph', 'heading', 'heading', 'button', 'divider']);
    assert.equal(
        b.message.value,
        'First paragraph\n\n## Title\n\n## Second heading\n\n[Pay now](https://example.test/pay)\n\n---'
    );

    // Duplicate the paragraph, then remove the duplicate.
    b.action('duplicate', 0);
    assert.deepEqual(b.blockTypes(), ['paragraph', 'paragraph', 'heading', 'heading', 'button', 'divider']);
    b.action('remove', 1);
    assert.deepEqual(b.blockTypes(), ['paragraph', 'heading', 'heading', 'button', 'divider']);

    // Move the divider up, then remove the button.
    b.action('up', 4);
    assert.deepEqual(b.blockTypes(), ['paragraph', 'heading', 'heading', 'divider', 'button']);
    b.action('remove', 4);
    assert.equal(b.message.value, 'First paragraph\n\n## Title\n\n## Second heading\n\n---');
});

test('the Blocks/Source switch re-parses the textarea and re-serialises the blocks', () => {
    const messy = builder(
        "##  Hello {client_name}  \r\n\r\n\r\nLine one\r\nline two\r\n\r\n"
        + "[Pay](https://example.test/pay)\r\n\r\n---\r\n\r\nBye\r\n"
    );

    // Source mode canonicalises the parsed blocks into the textarea.
    messy.modeButtons[1].fire('click');
    assert.equal(messy.blocksEl.hidden, true);
    assert.equal(messy.blockControls.hidden, true);
    assert.equal(messy.sourceWrap.hidden, false);
    assert.equal(messy.modeButtons[1].classList.contains('is-active'), true);
    assert.equal(messy.modeButtons[0].classList.contains('is-active'), false);
    assert.equal(messy.modeButtons[1].getAttribute('aria-pressed'), 'true');
    assert.equal(
        messy.message.value,
        "## Hello {client_name}\n\nLine one\nline two\n\n[Pay](https://example.test/pay)\n\n---\n\nBye"
    );

    // Editing the source and switching back re-parses the blocks.
    messy.message.value = "## New title\n\nNew body\n\n[Go](https://example.test/go)";
    messy.message.fire('input');
    messy.modeButtons[0].fire('click');
    assert.equal(messy.blocksEl.hidden, false);
    assert.equal(messy.blockControls.hidden, false);
    assert.equal(messy.sourceWrap.hidden, true);
    assert.equal(messy.modeButtons[0].classList.contains('is-active'), true);
    assert.deepEqual(messy.blockTypes(), ['heading', 'paragraph', 'button']);
    assert.equal(messy.field(0, 'text').value, 'New title');
    assert.equal(messy.field(1, 'text').value, 'New body');
    assert.equal(messy.field(2, 'label').value, 'Go');
    assert.equal(messy.field(2, 'url').value, 'https://example.test/go');
});

test('markdown markers only count at column 0; legacy text stays paragraphs', () => {
    const b = builder(" ## Not a heading\n ---\n [Not a button](https://example.test)\n### Three hashes\n##NoSpace");

    assert.equal(b.blocksEl.children.length, 1);
    assert.equal(b.blocksEl.children[0].classList.contains('cza-mail__blocks-empty'), false);
    assert.deepEqual(b.blockTypes(), ['paragraph']);
    assert.equal(b.field(0, 'text').value,
        " ## Not a heading\n ---\n [Not a button](https://example.test)\n### Three hashes\n##NoSpace");
    assert.equal(b.message.value,
        " ## Not a heading\n ---\n [Not a button](https://example.test)\n### Three hashes\n##NoSpace");
});

test('merge-field chips insert at the cursor of the last-focused field', () => {
    const b = builder("Hello there\n\n[Pay](https://example.test/pay)");
    const paragraph = b.field(0, 'text');
    b.focus(paragraph, 5, 5);
    b.findChip('{client_name}').fire('click');

    assert.equal(paragraph.value, 'Hello{client_name} there');
    assert.equal(paragraph.selectionStart, 5 + '{client_name}'.length);
    assert.equal(paragraph.focused, true);
    assert.equal(b.message.value, 'Hello{client_name} there\n\n[Pay](https://example.test/pay)');

    // The subject keeps its own cursor insert.
    b.focus(b.subject, 0, 0);
    b.findChip('{invoice_num}').fire('click');
    assert.equal(b.subject.value, '{invoice_num}New Invoice #{invoice_num}');

    // Button label and URL fields are insertable too.
    const label = b.field(1, 'label');
    b.focus(label, 0, label.value.length);
    b.findChip('{invoice_num}').fire('click');
    assert.equal(label.value, '{invoice_num}');
    const url = b.field(1, 'url');
    b.focus(url, 0, url.value.length);
    b.findChip('{add_card_url}').fire('click');
    assert.equal(url.value, '{add_card_url}');
    assert.equal(b.message.value, 'Hello{client_name} there\n\n[{invoice_num}]({add_card_url})');

    // With no focused field, the token appends to the last paragraph.
    const c = builder("First\n\nSecond");
    c.findChip('{client_name}').fire('click');
    assert.equal(c.message.value, "First\n\nSecond{client_name}");

    // With no paragraph at all, a new paragraph block is created.
    const d = builder('## Title');
    d.findChip('{client_name}').fire('click');
    assert.deepEqual(d.blockTypes(), ['heading', 'paragraph']);
    assert.equal(d.message.value, '## Title\n\n{client_name}');

    // Source mode inserts at the textarea cursor.
    const e = builder('Hello world');
    e.modeButtons[1].fire('click');
    e.focus(e.message, 5, 5);
    e.findChip('{client_name}').fire('click');
    assert.equal(e.message.value, 'Hello{client_name} world');
});

test('mode switches drop a stale focus so chips always land in the visible editor', () => {
    // Focus a block field, switch to Source: the chip appends to the source textarea.
    const a = builder('First paragraph');
    a.focus(a.field(0, 'text'), 0, 0);
    a.modeButtons[1].fire('click');
    a.findChip('{client_name}').fire('click');
    assert.equal(a.message.value, 'First paragraph{client_name}');

    // Focus the Source textarea, switch to Blocks: the chip appends to the last paragraph block.
    const b = builder('Source text');
    b.modeButtons[1].fire('click');
    b.focus(b.message, 0, 0);
    b.modeButtons[0].fire('click');
    b.findChip('{client_name}').fire('click');
    assert.equal(b.field(0, 'text').value, 'Source text{client_name}');
    assert.equal(b.message.value, 'Source text{client_name}');

    // Source mode with no focused field appends at the end, never the start.
    const c = builder('Hello');
    c.modeButtons[1].fire('click');
    c.findChip('{client_name}').fire('click');
    assert.equal(c.message.value, 'Hello{client_name}');
});

test('the button URL hint follows the same URL allow-list as the server', () => {
    const b = builder('[Pay](javascript:alert(1))');
    const hint = findAll(b.blockNodes()[0], '[data-cz-mail-url-hint]')[0];

    assert.equal(hint.hidden, false);

    b.editField(0, 'url', 'https://example.test/pay');
    assert.equal(hint.hidden, true);

    b.editField(0, 'url', 'JaVaScRiPt:alert(1)');
    assert.equal(hint.hidden, false);

    b.editField(0, 'url', 'java\tscript:alert(1)');
    assert.equal(hint.hidden, false);

    b.editField(0, 'url', '/client/invoices');
    assert.equal(hint.hidden, true);

    b.editField(0, 'url', '{add_card_url}');
    assert.equal(hint.hidden, true);

    b.editField(0, 'url', '');
    assert.equal(hint.hidden, true);
});

test('the unresolved-field notice mirrors the field list of the selected type', () => {
    const b = builder('Hello {no_such_field}');
    assert.equal(b.unresolvedNote.hidden, false);
    assert.match(b.unresolvedNote.textContent, /\{no_such_field\}/);
    assert.match(b.unresolvedNote.textContent, /invoice/);

    b.editField(0, 'text', 'Hello {client_name}');
    assert.equal(b.unresolvedNote.hidden, true);
    assert.equal(b.unresolvedNote.textContent, '');
});

test('preview posts the current draft and renders the answer in the sandboxed iframe', async () => {
    const b = builder("## Title\n\nHello");
    b.editField(1, 'text', 'Hello {client_name}');
    b.previewButton.fire('click');

    assert.equal(b.previewButton.disabled, true);
    assert.equal(b.previewButton.textContent, 'Rendering…');

    await flush();

    assert.equal(b.requests.length, 1);
    assert.equal(b.requests[0].url, config.previewDraftUrl);
    assert.equal(b.requests[0].options.method, 'POST');
    assert.equal(b.requests[0].options.body.values.message, '## Title\n\nHello {client_name}');
    assert.equal(b.requests[0].options.body.values._token, 'csrf-token');
    assert.equal(b.frame.getAttribute('srcdoc'), '<!doctype html><p>preview</p>');
    assert.equal(b.frame.getAttribute('sandbox'), '', 'the preview iframe keeps sandbox=""');
    assert.equal(b.frame.getAttribute('referrerpolicy'), 'no-referrer');
    assert.equal(b.previewButton.disabled, false);
    assert.equal(b.previewButton.textContent, 'Update preview');
});

test('the list filter narrows groups and updates the template count', () => {
    const groupA = makeNode('div', { class: 'cza-mail__group' });
    const groupB = makeNode('div', { class: 'cza-mail__group' });
    const row1 = makeNode('a', { class: 'cza-mail__row', 'data-name': 'invoice created new invoice' });
    const row2 = makeNode('a', { class: 'cza-mail__row', 'data-name': 'invoice paid paid' });
    const row3 = makeNode('a', { class: 'cza-mail__row', 'data-name': 'service suspension suspended' });
    groupA.appendChild(row1);
    groupA.appendChild(row2);
    groupB.appendChild(row3);

    const b = builder('Hello', { append: [groupA, groupB], countText: '3 templates' });

    b.search.value = 'paid';
    b.search.fire('input');
    assert.equal(row1.hidden, true);
    assert.equal(row2.hidden, false);
    assert.equal(row3.hidden, true);
    assert.equal(groupA.hidden, false);
    assert.equal(groupB.hidden, true);
    assert.equal(b.countEl.textContent, '1 of 3 templates');

    b.search.value = 'zzz';
    b.search.fire('input');
    assert.equal(groupA.hidden, true);
    assert.equal(groupB.hidden, true);
    assert.equal(b.countEl.textContent, '0 of 3 templates');

    b.search.value = '';
    b.search.fire('input');
    assert.equal(row1.hidden, false);
    assert.equal(groupA.hidden, false);
    assert.equal(groupB.hidden, false);
    assert.equal(b.countEl.textContent, '3 templates');
});

test('the History panel lists snapshots and restores one through the server', async () => {
    const items = [
        { id: 'abcdef123456', saved_at: '2026-12-30T10:20:30+00:00', subject: 'Invoice Created', excerpt: 'Dear Alex,' },
        { id: 'abcdef123457', saved_at: '2026-12-29T08:00:00+00:00', subject: 'Invoice Overdue', excerpt: 'Your invoice is overdue.' }
    ];
    const b = builder('Hello', { historyItems: items });

    b.historyButton.fire('click');
    assert.equal(b.historyPanel.hidden, false);
    await flush();

    const historyRequest = b.requests.find(request => request.url === config.historyUrl);
    assert.ok(historyRequest, 'opening History fetches the list');
    assert.equal(historyRequest.options.headers.Accept, 'application/json');
    assert.equal(b.historyList.children.length, 2);

    const firstRow = b.historyList.children[0];
    assert.equal(firstRow.classList.contains('cza-mail__history-row'), true);
    assert.equal(findAll(firstRow, 'strong')[0].textContent, 'Invoice Created');
    assert.equal(findAll(firstRow, 'strong')[0].classList.contains('cza-mail__history-subject'), true);
    const restoreButton = findAll(firstRow, 'button')[0];
    assert.equal(restoreButton.getAttribute('data-cz-mail-history-restore'), 'abcdef123456');
    assert.equal(b.historyCount.textContent, '2');
    assert.equal(b.historyCount.hidden, false);

    restoreButton.fire('click');
    await flush();

    const restoreRequest = b.requests.find(request => request.url === '/admin/cloudzy/emails/5/history/abcdef123456/restore');
    assert.ok(restoreRequest, 'Restore posts to the restore route');
    assert.equal(restoreRequest.options.method, 'POST');
    assert.equal(restoreRequest.options.headers['X-CSRF-TOKEN'], 'csrf-token');
    assert.equal(restoreRequest.options.body, JSON.stringify({ confirm: true }));
    assert.equal(b.confirms.length, 1);
    assert.equal(b.reloads.length, 1);

    b.closeHistory.fire('click');
    assert.equal(b.historyPanel.hidden, true);
});

test('a failed restore shows the server message and does not reload', async () => {
    const items = [
        { id: 'abcdef123456', saved_at: '2026-12-30T10:20:30+00:00', subject: 'Invoice Created', excerpt: '' }
    ];
    const b = builder('Hello', {
        historyItems: items,
        restoreResponse: { ok: false, status: 404, data: { success: false, message: 'That snapshot no longer exists.' } }
    });

    b.historyButton.fire('click');
    await flush();
    findAll(b.historyList.children[0], 'button')[0].fire('click');
    await flush();

    assert.equal(b.historyStatus.hidden, false);
    assert.equal(b.historyStatus.textContent, 'That snapshot no longer exists.');
    assert.equal(b.historyStatus.classList.contains('is-error'), true);
    assert.equal(b.reloads.length, 0);
});

test('the language select auto-submits and reset asks before flipping the custom flag', () => {
    const b = builder('Hello');
    b.langSelect.fire('change');
    assert.equal(b.langForm.submitted, true);

    let prevented = false;
    b.resetForm.fire('submit', { preventDefault() { prevented = true; } });
    assert.equal(prevented, false, 'confirm -> true lets the reset form submit');

    const blocked = builder('Hello', { confirm: () => false });
    let blockedSubmit = false;
    blocked.resetForm.fire('submit', { preventDefault() { blockedSubmit = true; } });
    assert.equal(blockedSubmit, true, 'confirm -> false cancels the reset');
});

test('the view and stylesheet wire every hook the builder and history panel use', () => {
    for (const hook of [
        'data-cz-mail-form', 'data-cz-mail-subject', 'data-cz-mail-message', 'data-cz-mail-chips',
        'data-cz-mail-unresolved', 'data-cz-mail-preview', 'data-cz-mail-reset',
        'data-cz-mail-autosubmit', 'data-cz-mail-search', 'data-cz-mail-count',
        'data-cz-mail-frame', 'data-cz-mail-blocks', 'data-cz-mail-block-controls',
        'data-cz-mail-source', 'data-cz-mail-mode="blocks"', 'data-cz-mail-mode="source"',
        'data-cz-mail-add="heading"', 'data-cz-mail-add="paragraph"',
        'data-cz-mail-add="button"', 'data-cz-mail-add="divider"',
        'data-cz-mail-history', 'data-cz-mail-history-panel', 'data-cz-mail-history-list',
        'data-cz-mail-history-status', 'data-cz-mail-close-history', 'data-cz-mail-history-count'
    ]) {
        assert.ok(viewSource.includes(hook), `emails.blade.php must include ${hook}`);
    }
    assert.ok(viewSource.includes("'previewDraftUrl'"));
    assert.ok(viewSource.includes("'historyUrl'"));
    assert.ok(viewSource.includes("'restoreUrl'"));
    assert.ok(viewSource.includes("'fields' => \$fields"));
    assert.match(viewSource, /sandbox=""/);
    assert.match(viewSource, /referrerpolicy="no-referrer"/);
    assert.match(viewSource, /loading="lazy"/);
    assert.doesNotMatch(viewSource, /allow-scripts/);

    assert.match(cssSource, /\.cza-mail__grid\s*\{/);
    assert.match(cssSource, /minmax\(280px, 320px\)/);
    assert.match(cssSource, /--cza-control-h/);
    assert.match(cssSource, /@media \(max-width: 980px\)/);
    assert.match(cssSource, /\.cza-mail__history\s*\{/);
    assert.match(cssSource, /\.cza-mail__frame\s*\{/);
    assert.match(cssSource, /height: 560px/);

    // The cache-bust suffix moves with every asset change; pin only the
    // shape (VERSION plus a dash-number suffix), never one exact suffix.
    assert.match(moduleSource, /ASSET_VERSION = self::VERSION\.'-\d+'/);
});
