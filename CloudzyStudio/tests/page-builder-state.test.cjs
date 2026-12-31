const test = require('node:test');
const assert = require('node:assert/strict');
const state = require('../assets/js/page-builder-state.js');

const serialize = (value) => JSON.stringify(value);

test('widget props normalization fills missing editable fields from own data only', () => {
    const defaults = {
        caption: '',
        src: '',
        items: [{ src: '', alt: '' }],
        variant: 'default'
    };
    const inherited = Object.create({ caption: 'inherited' });
    inherited.src = 'own.png';
    const normalized = state.normalizeWidgetProps(inherited, defaults);
    assert.equal(normalized.caption, '');
    assert.equal(Object.hasOwn(normalized, 'caption'), true);
    assert.equal(normalized.src, 'own.png');
    assert.equal(Object.hasOwn(normalized, 'src'), true);
    assert.equal(normalized.variant, 'default');

    const hostile = JSON.parse('{"items":[{"alt":"only","__proto__":{"polluted":true}}],"__proto__":{"caption":"inherited"}}');
    const items = state.normalizeWidgetProps(hostile, defaults);
    assert.equal(items.caption, '');
    assert.equal(Object.hasOwn(items, '__proto__'), false);
    assert.equal(items.items[0].src, '');
    assert.equal(items.items[0].alt, 'only');
    assert.equal(Object.hasOwn(items.items[0], '__proto__'), false);
    assert.equal(Object.prototype.polluted, undefined);
    assert.equal(state.editText(items, 'caption', 'Edited'), true);
    assert.equal(state.editText(items, 'items.0.alt', 'Edited alt'), true);
});

test('save response preserves edits made after the request snapshot and keeps them dirty', () => {
    const sent = { sections: [{ title: 'before save' }] };
    const editedWhileSaving = { sections: [{ title: 'after save started' }] };
    const sanitizedServerResponse = { sections: [{ title: 'before save', normalized: true }] };
    const result = state.reconcileSave(editedWhileSaving, serialize(sent), sanitizedServerResponse, serialize);

    assert.equal(result.document, editedWhileSaving);
    assert.equal(result.savedJson, serialize(sent));
    assert.notEqual(serialize(result.document), result.savedJson);
    assert.equal(result.adopted, false);
});

test('Library drafts begin dirty with the published page as an undoable base', () => {
    const result = state.initialHistory('{"sections":[]}', '{"sections":[{"id":"library"}]}', true);
    assert.deepEqual(result.entries, ['{"sections":[]}', '{"sections":[{"id":"library"}]}']);
    assert.equal(result.index, 1);
    assert.deepEqual(state.initialHistory('same', 'same', true), { entries: ['same'], index: 0 });
});

test('dirty revision restore requires confirmation and leaves a clean restore unblocked', () => {
    let promptCount = 0;
    assert.equal(state.confirmDirtyAction(false, () => { promptCount += 1; return false; }), true);
    assert.equal(promptCount, 0);
    assert.equal(state.confirmDirtyAction(true, () => { promptCount += 1; return false; }), false);
    assert.equal(state.confirmDirtyAction(true, () => { promptCount += 1; return true; }), true);
    assert.equal(promptCount, 2);
});

test('preview reload URLs bypass cached session-draft documents', () => {
    assert.equal(
        state.cacheBustUrl('/admin/cloudzy/website/preview/abc', 123),
        '/admin/cloudzy/website/preview/abc?_cz_reload=123'
    );
    assert.equal(
        state.cacheBustUrl('/admin/cloudzy/preview/dashboard?mode=dark', 456),
        '/admin/cloudzy/preview/dashboard?mode=dark&_cz_reload=456'
    );
});

test('revision restore keeps the previous published document available to Undo', () => {
    assert.deepEqual(state.revisionHistory('before restore', 'restored'), {
        entries: ['before restore', 'restored'],
        index: 1
    });
    assert.deepEqual(state.revisionHistory('same', 'same'), {
        entries: ['same'],
        index: 0
    });
});

test('preview scheme storage key is isolated from saved page documents', () => {
    const source = require('node:fs').readFileSync(require('node:path').join(__dirname, '..', 'assets', 'js', 'page-builder.js'), 'utf8');
    const match = source.match(/var PREVIEW_SCHEME_KEY = '([^']+)';/);
    assert.ok(match);
    assert.equal(match[1], 'cloudzy.studio.website.previewScheme');
    assert.doesNotMatch(source, /doc\.previewScheme|document\.previewScheme/);
});

test('save response adopts the server document only when the editor stayed unchanged', () => {
    const sent = { sections: [{ title: 'saved' }] };
    const server = { sections: [{ title: 'saved', normalized: true }] };
    const result = state.reconcileSave(sent, serialize(sent), server, serialize);

    assert.equal(result.document, server);
    assert.equal(result.savedJson, serialize(server));
    assert.equal(result.adopted, true);
});
