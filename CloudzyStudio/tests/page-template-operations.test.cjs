const test = require('node:test');
const assert = require('node:assert/strict');
const operations = require('../assets/js/page-template-operations.js');

function makeIdFactory() {
    let next = 0;
    return (prefix) => `${prefix}-fresh-${++next}`;
}

function template(sectionCount = 2) {
    return {
        schema: 1,
        sections: Array.from({ length: sectionCount }, (_, sectionIndex) => ({
            id: `tpl-section-${sectionIndex}`,
            columns: [{
                width: 12,
                widgets: [
                    { id: `tpl-widget-${sectionIndex}-a`, type: 'heading' },
                    { id: `tpl-widget-${sectionIndex}-b`, type: 'text' }
                ]
            }]
        }))
    };
}

function allIds(document) {
    return document.sections.flatMap((section) => [
        section.id,
        ...section.columns.flatMap((column) => column.widgets.map((widget) => widget.id))
    ]);
}

test('append preserves the page and regenerates every inserted section and widget ID', () => {
    const page = { schema: 1, sections: [{ id: 'existing-section', columns: [{ widgets: [{ id: 'existing-widget' }] }] }] };
    const before = JSON.stringify(page);
    const source = template();
    const sourceBefore = JSON.stringify(source);
    const result = operations.append(page, source, makeIdFactory(), 40);
    const resultIds = allIds(result);

    assert.equal(result.sections.length, 3);
    assert.equal(result.sections[0].id, 'existing-section');
    assert.equal(result.sections[0].columns[0].widgets[0].id, 'existing-widget');
    assert.equal(new Set(resultIds).size, resultIds.length);
    assert.ok(resultIds.slice(2).every((id) => id.includes('-fresh-')));
    assert.equal(JSON.stringify(page), before);
    assert.equal(JSON.stringify(source), sourceBefore);

    const history = [before, JSON.stringify(result)];
    assert.deepEqual(JSON.parse(history[0]), page, 'one snapshot undo restores the exact pre-append document');
});

test('generated IDs cannot collide with source or existing document IDs', () => {
    const page = { schema: 1, sections: [{ id: 'existing-section', columns: [{ widgets: [{ id: 'existing-widget' }] }] }] };
    const source = template(1);
    const candidates = ['existing-section', 'existing-widget', 'tpl-section-0', 'tpl-widget-0-a', 'tpl-widget-0-b'];
    let next = 0;
    const result = operations.append(page, source, () => candidates.shift() || `fresh-${++next}`, 40);
    const insertedIds = allIds(result).slice(2);

    assert.equal(new Set(allIds(result)).size, allIds(result).length);
    assert.ok(insertedIds.every((id) => id.startsWith('fresh-')));
});

test('append rejects an over-limit document without truncating or mutating inputs', () => {
    const page = { schema: 1, sections: Array.from({ length: 39 }, (_, i) => ({ id: `existing-${i}` })) };
    const source = template(2);
    const pageBefore = JSON.stringify(page);
    const sourceBefore = JSON.stringify(source);

    assert.throws(() => operations.append(page, source, makeIdFactory(), 40), /40-section page limit/);
    assert.equal(JSON.stringify(page), pageBefore);
    assert.equal(JSON.stringify(source), sourceBefore);
    assert.equal(page.sections.length, 39);
});

test('append accepts an exact fit and replace regenerates all template IDs', () => {
    const page = { schema: 1, sections: Array.from({ length: 38 }, (_, i) => ({ id: `existing-${i}` })) };
    const added = operations.append(page, template(2), makeIdFactory(), 40);
    assert.equal(added.sections.length, 40);

    const replaced = operations.replace(page, template(2), makeIdFactory(), 40);
    assert.equal(replaced.sections.length, 2);
    assert.ok(allIds(replaced).every((id) => id.includes('-fresh-')));
});
