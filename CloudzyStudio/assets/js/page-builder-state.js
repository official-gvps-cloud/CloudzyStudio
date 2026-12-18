/* Small, deterministic state helpers for the Website editor. */
(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) { module.exports = api; }
    if (root) { root.CZPageBuilderState = api; }
}(typeof window !== 'undefined' ? window : null, function () {
    'use strict';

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
        createHistory: createHistory,
        initialHistory: initialHistory,
        reconcileSave: reconcileSave,
        confirmDirtyAction: confirmDirtyAction,
        boundedMilliseconds: boundedMilliseconds,
        cacheBustUrl: cacheBustUrl,
        revisionHistory: revisionHistory
    };
}));
