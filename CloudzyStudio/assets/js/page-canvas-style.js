(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) { module.exports = api; }
    if (root) { root.CZCanvasStylePolicy = api; }
}(typeof window !== 'undefined' ? window : null, function () {
    'use strict';

    var simpleLengths = {
        '--czw-el-fs': { px: [8, 96], rem: [0.5, 6], em: [0.5, 6] },
        '--czw-el-btn-fs': { px: [8, 40], rem: [0.5, 2.5] },
        '--czw-el-ls': { px: [-2, 10], em: [-0.2, 1] },
        '--czw-el-gap': { px: [0, 96], rem: [0, 6] },
        '--czw-el-min-h': { px: [0, 2000], rem: [0, 120], vh: [0, 100] },
        '--czw-el-radius': { px: [0, 80], rem: [0, 5], '%': [0, 50] },
        '--czw-el-hover-lift': { px: [0, 16] }
    };
    var boxLengths = {};
    ['t', 'r', 'b', 'l'].forEach(function (side) {
        boxLengths['--czw-el-pad-' + side] = { px: [0, 160], rem: [0, 10] };
        boxLengths['--czw-el-mar-' + side] = { px: [0, 160], rem: [0, 10] };
    });
    var allowedProperties = Object.assign({}, simpleLengths, boxLengths, {
        '--czw-el-color': 'color',
        '--czw-el-bg': 'color',
        '--czw-el-lh': { '': [0.8, 3], em: [0.8, 3] },
        '--czw-el-fw': ['300', '400', '500', '600', '700', '800', '900'],
        '--czw-el-ta': ['left', 'center', 'right'],
        '--czw-el-tt': ['none', 'uppercase'],
        '--czw-el-max': { px: [120, 2400], rem: [10, 150], '%': [10, 100], vw: [10, 100] },
        '--czw-el-opacity': 'opacity',
        '--czw-el-hover-color': 'color',
        '--czw-el-hover-bg': 'color',
        '--czw-el-hover-scale': 'scale'
    });
    var fixedClasses = new Set([
        'czw-el-hover-bg', 'czw-el-hover-color', 'czw-el-hover-move', 'czw-el-bg',
        'czw-el-fs', 'czw-el-btn-fs', 'czw-el-fw', 'czw-el-lh', 'czw-el-ls', 'czw-el-tt', 'czw-el-color',
        'czw-el-ta', 'czw-el-gap', 'czw-el-max', 'czw-el-min-h', 'czw-el-radius',
        'czw-el-opacity', 'czw-el-pad', 'czw-el-mar', 'czw-el-shadow-none',
        'czw-el-shadow-sm', 'czw-el-shadow-md', 'czw-el-shadow-lg'
    ]);

    function inRange(raw, ranges) {
        var match = /^(-?\d{1,4}(?:\.\d{1,2})?)(px|rem|em|%|vw|vh)?$/.exec(raw);
        if (!match) { return false; }
        var unit = match[2] || '';
        var range = ranges[unit];
        if (!range) { return false; }
        var number = Number(match[1]);
        return Number.isFinite(number) && number >= range[0] && number <= range[1];
    }

    function validValue(property, value) {
        if (typeof value !== 'string' || value.length === 0 || value.length > 48) { return false; }
        if (!Object.hasOwn(allowedProperties, property)) { return false; }
        var rule = allowedProperties[property];
        if (rule === 'color') { return /^#?(?:[\da-f]{3}|[\da-f]{6})$/i.test(value); }
        if (rule === 'opacity' || rule === 'scale') {
            if (!/^(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/.test(value)) { return false; }
            var number = Number(value);
            return rule === 'opacity' ? number >= 0 && number <= 1 : number >= 1 && number <= 1.15;
        }
        if (Array.isArray(rule)) { return rule.indexOf(value) !== -1; }
        return inRange(value, rule);
    }

    function sanitizeStyleMessage(data) {
        if (!data || data.type !== 'style' || (data.kind !== 'section' && data.kind !== 'widget')
            || typeof data.id !== 'string' || !/^[A-Za-z0-9_-]{1,40}$/.test(data.id)) {
            return null;
        }
        if (!data.vars || typeof data.vars !== 'object' || Array.isArray(data.vars)
            || !Array.isArray(data.classes)) {
            return null;
        }

        var vars = {};
        Object.keys(data.vars).forEach(function (property) {
            var value = data.vars[property];
            if (!validValue(property, value)) { return; }
            if (allowedProperties[property] === 'color') {
                var hex = value.replace(/^#/, '').toLowerCase();
                value = '#' + (hex.length === 3 ? hex.replace(/./g, '$&$&') : hex);
            }
            vars[property] = value;
        });
        // Page::box drops the entire box when any side is invalid.
        ['--czw-el-pad-', '--czw-el-mar-'].forEach(function (prefix) {
            var sides = ['t', 'r', 'b', 'l'].map(function (side) { return prefix + side; });
            if (sides.some(function (key) { return Object.hasOwn(data.vars, key) && !Object.hasOwn(vars, key); })) {
                sides.forEach(function (key) { delete vars[key]; });
            }
        });
        var classes = data.classes.filter(function (name) {
            return typeof name === 'string' && fixedClasses.has(name);
        });
        return { kind: data.kind, id: data.id, vars: vars, classes: classes };
    }

    function sanitizeScheme(value) {
        return value === 'light' || value === 'dark' ? value : null;
    }

    function schemeFromMessage(data) {
        if (!data || data.__czParent !== true || data.type !== 'scheme') { return null; }
        return sanitizeScheme(data.scheme);
    }

    return {
        sanitizeStyleMessage: sanitizeStyleMessage,
        sanitizeScheme: sanitizeScheme,
        schemeFromMessage: schemeFromMessage
    };
}));
