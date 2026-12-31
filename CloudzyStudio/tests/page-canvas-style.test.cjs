const test = require('node:test');
const assert = require('node:assert/strict');
const policy = require('../assets/js/page-canvas-style.js');

test('canvas matches Page::box bounds and Palette::normalize hex formats', () => {
    const sanitize = vars => policy.sanitizeStyleMessage({type: 'style', kind: 'widget', id: 'w', vars, classes: []}).vars;
    for (const box of ['pad', 'mar']) {
        const keys = ['t', 'r', 'b', 'l'].map(side => `--czw-el-${box}-${side}`);
        const valid = Object.fromEntries(keys.map((key, i) => [key, ['0px', '160px', '10rem', '0.25rem'][i]]));
        assert.deepEqual(sanitize(valid), valid);
        for (const bad of ['-1px', '161px', '10.01rem', '2em', '10%', '0', '1vw']) {
            assert.deepEqual(sanitize({...valid, [keys[2]]: bad}), {});
        }
    }
    for (const key of ['color', 'bg', 'hover-color', 'hover-bg'].map(k => '--czw-el-' + k)) {
        for (const hex of ['AbC', '#abc', '#AABBCC']) assert.deepEqual(sanitize({[key]: hex}), {[key]: '#aabbcc'});
        for (const bad of ['#12345678', '#abcd', 'red', 'rgb(0,0,0)']) assert.deepEqual(sanitize({[key]: bad}), {});
    }
    assert.deepEqual(sanitize({constructor: '1px', toString: '1px'}), {});
});

test('accepts structured allowlisted style values and classes', () => {
    const result = policy.sanitizeStyleMessage({
        type: 'style',
        kind: 'widget',
        id: 'widget_1',
        vars: {
            '--czw-el-color': '#123abc',
            '--czw-el-fs': '24px',
            '--czw-el-btn-fs': '20px',
            '--czw-el-hover-scale': '1.08'
        },
        classes: ['czw-el-color', 'czw-el-btn-fs', 'czw-el-shadow-sm']
    });

    assert.deepEqual(result, {
        kind: 'widget',
        id: 'widget_1',
        vars: {
            '--czw-el-color': '#123abc',
            '--czw-el-fs': '24px',
            '--czw-el-btn-fs': '20px',
            '--czw-el-hover-scale': '1.08'
        },
        classes: ['czw-el-color', 'czw-el-btn-fs', 'czw-el-shadow-sm']
    });
});

test('drops injected properties, unsafe values, and unapproved classes', () => {
    const result = policy.sanitizeStyleMessage({
        type: 'style',
        kind: 'section',
        id: 'sec-1',
        vars: {
            '--czw-el-color': '#fff; background:url(https://evil.test)',
            '--background': 'url(https://evil.test)',
            '--czw-el-btn-fs': '200px',
            '--czw-el-opacity': '2'
        },
        classes: ['czw-el-color', 'attacker-controlled']
    });

    assert.deepEqual(result, {
        kind: 'section',
        id: 'sec-1',
        vars: {},
        classes: ['czw-el-color']
    });
});

test('accepts only light and dark preview schemes from parent messages', () => {
    assert.equal(policy.sanitizeScheme('light'), 'light');
    assert.equal(policy.sanitizeScheme('dark'), 'dark');
    assert.equal(policy.sanitizeScheme('DARK'), null);
    assert.equal(policy.sanitizeScheme('dark; body{display:none}'), null);
    assert.equal(policy.sanitizeScheme(''), null);
    assert.equal(policy.sanitizeScheme(null), null);

    assert.equal(policy.schemeFromMessage({ __czParent: true, type: 'scheme', scheme: 'dark' }), 'dark');
    assert.equal(policy.schemeFromMessage({ __czParent: true, type: 'scheme', scheme: 'light' }), 'light');
    assert.equal(policy.schemeFromMessage({ type: 'scheme', scheme: 'dark' }), null);
    assert.equal(policy.schemeFromMessage({ __czParent: true, type: 'scheme', scheme: 'neon' }), null);
    assert.equal(policy.schemeFromMessage({ __czParent: true, type: 'style', scheme: 'dark' }), null);
});

test('rejects legacy delimiter strings, invalid identities, and malformed message shapes', () => {
    assert.equal(policy.sanitizeStyleMessage({
        type: 'style', kind: 'widget', id: 'w1', vars: '--czw-el-color:#fff', classes: []
    }), null);
    assert.equal(policy.sanitizeStyleMessage({
        type: 'style', kind: 'other', id: 'w1', vars: {}, classes: []
    }), null);
    assert.equal(policy.sanitizeStyleMessage({
        type: 'style', kind: 'widget', id: 'x"],body{display:none}', vars: {}, classes: []
    }), null);
});
