/* Small, deterministic state helpers for the Website editor. */
(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) { module.exports = api; }
    if (root) { root.CZPageBuilderState = api; }
}(typeof window !== 'undefined' ? window : null, function () {
    'use strict';

    // The canvas edits a text field or a text field on an existing repeater row.
    function editText(props, path, value) {
        if (typeof path !== 'string' || typeof value !== 'string' || !props) { return false; }
        var match = /^(?:items\.(0|[1-9]\d*)\.)?([a-zA-Z_]\w*)$/.exec(path);
        if (!match || ['__proto__', 'prototype', 'constructor'].includes(match[2])) { return false; }
        var target = props;
        if (match[1] !== undefined) {
            if (!Object.hasOwn(props, 'items') || !Array.isArray(props.items)
                || !Object.hasOwn(props.items, match[1])) { return false; }
            target = props.items[match[1]];
        }
        var key = match[2];
        if (!target || typeof target !== 'object' || Array.isArray(target)
            || !Object.hasOwn(target, key) || typeof target[key] !== 'string') { return false; }
        target[key] = value;
        return true;
    }

    // Inserted presets/templates may carry only the props they set explicitly.
    // Fill every declared editable field from the registry defaults, copying
    // only own source keys so inherited data and dangerous keys never leak in.
    function normalizeWidgetProps(props, defaults) {
        var source = props && typeof props === 'object' && !Array.isArray(props) ? props : {};
        var base = defaults && typeof defaults === 'object' && !Array.isArray(defaults) ? defaults : {};
        var blocked = ['__proto__', 'prototype', 'constructor'];
        function safe(key) { return blocked.indexOf(key) === -1; }
        function own(target, key, value) {
            Object.defineProperty(target, key, { value: value, enumerable: true, configurable: true, writable: true });
        }
        var normalized = {};
        Object.keys(base).forEach(function (key) {
            if (key !== 'items' && safe(key)) { own(normalized, key, base[key]); }
        });
        Object.keys(source).forEach(function (key) {
            if (key !== 'items' && safe(key)) { own(normalized, key, source[key]); }
        });
        if (Array.isArray(base.items)) {
            var template = base.items[0] && typeof base.items[0] === 'object' && !Array.isArray(base.items[0])
                ? base.items[0] : {};
            var rows = Array.isArray(source.items) ? source.items : base.items;
            normalized.items = rows.map(function (row) {
                var copy = {};
                Object.keys(template).forEach(function (key) {
                    if (safe(key)) { own(copy, key, template[key]); }
                });
                if (row && typeof row === 'object' && !Array.isArray(row)) {
                    Object.keys(row).forEach(function (key) {
                        if (safe(key)) { own(copy, key, row[key]); }
                    });
                }
                return copy;
            });
        }
        return normalized;
    }

    function validSpans(spans, count) {
        return spans.length === count && Array.from(spans).every(function (n) {
            return Number.isInteger(n) && n > 0;
        }) && spans.reduce(function (sum, n) { return sum + n; }, 0) === 12;
    }

    // Reserve one track per sibling, then distribute the remaining tracks evenly.
    function rebalance(columns, index, width) {
        var siblings = columns.length - 1;
        if (!siblings) { columns[0].width = 12; return; }
        var chosen = Math.min(12 - siblings, Math.max(1, width));
        var extra = (12 - chosen) % siblings;
        columns.forEach(function (col, i) {
            col.width = i === index ? chosen : Math.floor((12 - chosen) / siblings) + (extra-- > 0 ? 1 : 0);
        });
    }

    function createHistory(initial, limit) {
        var entries = [initial];
        var index = 0;
        var max = Math.max(2, Number(limit) || 50);

        return {
            push: function (snapshot) {
                if (entries[index] === snapshot) { return false; }
                entries = entries.slice(0, index + 1);
                entries.push(snapshot);
                if (entries.length > max) { entries.shift(); }
                index = entries.length - 1;
                return true;
            },
            undo: function () {
                if (index <= 0) { return null; }
                index -= 1;
                return entries[index];
            },
            redo: function () {
                if (index >= entries.length - 1) { return null; }
                index += 1;
                return entries[index];
            },
            reset: function (snapshot) {
                entries = [snapshot];
                index = 0;
            },
            canUndo: function () { return index > 0; },
            canRedo: function () { return index < entries.length - 1; },
            current: function () { return entries[index]; }
        };
    }

    function initialHistory(publishedJson, draftJson, loadedDraft) {
        if (loadedDraft && publishedJson !== draftJson) {
            return { entries: [publishedJson, draftJson], index: 1 };
        }
        return { entries: [draftJson], index: 0 };
    }

    function reconcileSave(currentDocument, sentJson, returnedDocument, serialize) {
        var unchanged = serialize(currentDocument) === sentJson;
        if (!unchanged) {
            return { document: currentDocument, savedJson: sentJson, adopted: false };
        }
        var documentToKeep = returnedDocument || currentDocument;
        return {
            document: documentToKeep,
            savedJson: serialize(documentToKeep),
            adopted: !!returnedDocument
        };
    }

    function confirmDirtyAction(dirty, confirmAction) {
        if (!dirty) { return true; }
        return typeof confirmAction === 'function' && confirmAction() === true;
    }

    function boundedMilliseconds(value, fallback, maximum) {
        var parsed = Number(value);
        if (!Number.isFinite(parsed)) { return fallback; }
        return Math.max(0, Math.min(maximum, Math.round(parsed)));
    }

    function cacheBustUrl(url, stamp) {
        var value = String(url || '');
        if (!value) { return value; }
        var separator = value.indexOf('?') === -1 ? '?' : '&';
        return value + separator + '_cz_reload=' + encodeURIComponent(String(stamp));
    }

    function revisionHistory(previousJson, restoredJson) {
        if (previousJson === restoredJson) {
            return { entries: [restoredJson], index: 0 };
        }
        return { entries: [previousJson, restoredJson], index: 1 };
    }

    return {
        editText: editText,
        normalizeWidgetProps: normalizeWidgetProps,
        validSpans: validSpans,
        rebalance: rebalance,
        createHistory: createHistory,
        initialHistory: initialHistory,
        reconcileSave: reconcileSave,
        confirmDirtyAction: confirmDirtyAction,
        boundedMilliseconds: boundedMilliseconds,
        cacheBustUrl: cacheBustUrl,
        revisionHistory: revisionHistory
    };
}));
