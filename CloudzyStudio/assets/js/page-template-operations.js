(function (root, factory) {
    var operations = factory();
    if (typeof module === 'object' && module.exports) { module.exports = operations; }
    if (root) { root.CZPageTemplateOperations = operations; }
}(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';

    function prepare(document_, templateDocument, makeId, maxSections, append) {
        var currentSections = document_ && Array.isArray(document_.sections) ? document_.sections : [];
        var templateSections = templateDocument && Array.isArray(templateDocument.sections) ? templateDocument.sections : null;
        if (!templateSections || typeof makeId !== 'function') { throw new TypeError('Invalid page template.'); }
        if (templateSections.length > maxSections ||
            (append && (currentSections.length > maxSections || currentSections.length + templateSections.length > maxSections))) {
            throw new RangeError('This template would exceed the ' + maxSections + '-section page limit.');
        }

        var usedIds = new Set();
        function collectIds(source) {
            (source.sections || []).forEach(function (section) {
                if (typeof section.id === 'string') { usedIds.add(section.id); }
                (section.columns || []).forEach(function (column) {
                    (column.widgets || []).forEach(function (widget) {
                        if (typeof widget.id === 'string') { usedIds.add(widget.id); }
                    });
                });
            });
        }
        collectIds(document_ || {});
        collectIds(templateDocument);

        function freshId(prefix) {
            for (var attempt = 0; attempt < 100; attempt++) {
                var id = makeId(prefix);
                if (typeof id === 'string' && !usedIds.has(id)) {
                    usedIds.add(id);
                    return id;
                }
            }
            throw new Error('Could not generate unique template IDs.');
        }

        var copy = JSON.parse(JSON.stringify(templateDocument));
        copy.sections.forEach(function (section) {
            section.id = freshId('sec');
            (section.columns || []).forEach(function (column) {
                (column.widgets || []).forEach(function (widget) { widget.id = freshId('w'); });
            });
        });

        return Object.assign({}, document_, {
            sections: append ? currentSections.concat(copy.sections) : copy.sections
        });
    }

    return {
        append: function (document_, templateDocument, makeId, maxSections) {
            return prepare(document_, templateDocument, makeId, maxSections, true);
        },
        replace: function (document_, templateDocument, makeId, maxSections) {
            return prepare(document_, templateDocument, makeId, maxSections, false);
        }
    };
}));
