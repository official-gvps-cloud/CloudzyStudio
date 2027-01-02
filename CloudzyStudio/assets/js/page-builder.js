/*
 * Cloudzy Studio — Website builder (parent admin page).
 *
 * The editor is a three-pane builder:
 *   left    tabbed panel: widget palette / section presets / layers outline,
 *   center  a live iframe canvas rendering the REAL page document in edit mode,
 *   right   inspector for the selected section / column / widget, with a
 *           Content tab (structure + widget fields) and a Style tab
 *           (curated presets + a collapsible Advanced section).
 *
 * The document is the single source of truth here. Structural changes are
 * posted to the draft endpoint, which returns a session-bound preview token;
 * the canvas iframe renders that draft server-side. Inline text edits and
 * style tweaks update the document without a reload (the iframe DOM already
 * matches for text; style overrides are pushed live as custom properties).
 * Explicit Save publishes to addon_settings; Reset / Re-seed work as before.
 *
 * Document shape:
 *   { schema, sections: [{ id, layout, padding, background, anchor, class,
 *                          style, columns: [{ width, widgets: [
 *                          { id, type, props, style }] }] }] }
 */
(function () {
    'use strict';

    var root = document.getElementById('cza-page-builder');
    if (!root) { return; }

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var saveUrl = root.getAttribute('data-save-url') || '';
    var resetUrl = root.getAttribute('data-reset-url') || '';
    var seedUrl = root.getAttribute('data-seed-url') || '';
    var draftUrl = root.getAttribute('data-draft-url') || '';
    var uploadUrl = root.getAttribute('data-upload-url') || '';

    var outlineEl = root.querySelector('[data-cz-outline]');
    var inspector = root.querySelector('[data-cz-inspector]');
    var inspectorTitle = root.querySelector('[data-cz-inspector-title]');
    var inspectorHint = root.querySelector('[data-cz-inspector-hint]');
    var inspectorFields = root.querySelector('[data-cz-inspector-fields]');
    var inspectorBreadcrumb = root.querySelector('[data-cz-inspector-breadcrumb]');
    var statusEl = root.querySelector('[data-cz-page-status]');
    var statusPill = root.querySelector('[data-cz-status-pill]');
    var toastEl = root.querySelector('[data-cz-toast]');
    var errorEl = root.querySelector('[data-cz-page-error]');
    var canvasFrame = root.querySelector('[data-cz-canvas-frame]');
    var canvasWrap = root.querySelector('[data-cz-canvas-wrap]');

    var LAYOUT_COLUMNS = { full: 1, half: 2, thirds: 3, quarters: 4 };
    var LAYOUT_SPANS = { full: [12], half: [6, 6], thirds: [4, 4, 4], quarters: [3, 3, 3, 3] };
    var MAX_PAGE_SECTIONS = 40;
    var MAX_WIDGETS_PER_COLUMN = 20;
    var state = window.CZPageBuilderState;
    function record(value) { return !!value && typeof value === 'object' && !Array.isArray(value); }
    function readJson(id) {
        var node = document.getElementById(id);
        try { return node ? JSON.parse(node.textContent) : null; } catch (e) { return null; }
    }
    function readMap(id, valid) {
        var data = readJson(id);
        var result = Object.create(null);
        if (record(data)) {
            Object.keys(data).forEach(function (key) {
                if (record(data[key]) && valid(data[key])) { result[key] = data[key]; }
            });
        }
        return result;
    }
    function validSection(section) {
        return record(section) && typeof section.id === 'string' && Object.hasOwn(LAYOUT_COLUMNS, section.layout)
            && typeof section.background === 'string' && Array.isArray(section.columns)
            && section.columns.length === LAYOUT_COLUMNS[section.layout] && section.columns.every(function (col) {
                return record(col) && Array.isArray(col.widgets) && col.widgets.every(function (widget) {
                    return record(widget) && typeof widget.id === 'string' && typeof widget.type === 'string'
                        && (record(widget.props) || (Array.isArray(widget.props) && !widget.props.length))
                        && (widget.props.items === undefined || (Array.isArray(widget.props.items) && widget.props.items.every(record)));
                });
            });
    }
    function validDocument(page) {
        return record(page) && page.schema === 1 && Array.isArray(page.sections)
            && page.sections.length <= MAX_PAGE_SECTIONS && page.sections.every(validSection);
    }
    var sectionPresets = readMap('cza-section-presets', function (preset) { return validSection(preset.section); });
    var pageTemplates = readMap('cza-page-templates', function (template) { return validDocument(template.document); });
    var widgetRegistry = readMap('cza-widget-registry', function (def) {
        return typeof def.label === 'string' && Array.isArray(def.fields) && def.fields.every(function (f) {
            return record(f) && typeof f.key === 'string' && (!f.options || (Array.isArray(f.options) && f.options.every(Array.isArray)));
        }) && (!def.items || Array.isArray(def.items.keys))
            && (!def.variants || (Array.isArray(def.variants) && def.variants.every(function (v) { return typeof v === 'string'; })));
    });

    // Labels come from the registry, so this must run after it is loaded.
    var WIDGET_LABELS = Object.create(null);
    Object.keys(widgetRegistry).forEach(function (type) { WIDGET_LABELS[type] = widgetRegistry[type].label; });

    var motionOptions = [['none', 'None'], ['fade', 'Fade'], ['rise', 'Rise'], ['zoom', 'Zoom'], ['slide-left', 'Slide left'], ['slide-right', 'Slide right'], ['stagger', 'Stagger']];
    var decorOptions = [['none', 'None'], ['contour', 'Contour rings'], ['orbs', 'Soft orbs'], ['grid', 'Hairline grid'], ['glow', 'Brand glow'], ['noise', 'Subtle noise']];

    function uid(prefix) { return (prefix || 'id') + '-' + Math.random().toString(36).slice(2, 9); }

    function validToken(value) { return typeof value === 'string' && /^[a-f0-9]{24}$/.test(value); }
    var doc = readJson('cza-page-document');
    var loadedLibraryDraft = root.getAttribute('data-loaded-library-draft') === '1';
    var published = loadedLibraryDraft ? readJson('cza-published-page-document') : doc;
    // Never autosave a fallback blank page over a draft we couldn't read.
    if (!state || !validDocument(doc) || !validDocument(published)) {
        showError('Could not load the homepage editor. Reload the page before editing.');
        return;
    }
    var initialJson = snapshot();
    var publishedJson = serializeDocument(published);
    var savedJson = loadedLibraryDraft ? publishedJson : initialJson;
    var selected = null; // { kind: 'section'|'column'|'widget', sectionId, columnId?, widgetId? }
    var inspectorTab = 'content';
    var resumeToken = root.getAttribute('data-draft-token');
    var draftToken = validToken(resumeToken) ? resumeToken : null;
    var canvasReady = false;
    var reloadTimer = null;
    var draftTimer = null;
    var initialHistory = window.CZPageBuilderState
        ? window.CZPageBuilderState.initialHistory(publishedJson, initialJson, loadedLibraryDraft)
        : (loadedLibraryDraft && publishedJson !== initialJson
            ? { entries: [publishedJson, initialJson], index: 1 }
            : { entries: [initialJson], index: 0 });
    var history = initialHistory.entries;
    var historyIndex = initialHistory.index;
    var coalesceKey = null;
    var coalesceTimer = null;
    var toastTimer = null;
    var currentDevice = 'desktop';
    var previewMode = false;
    var PREVIEW_SCHEME_KEY = 'cloudzy.studio.website.previewScheme';
    var previewScheme = 'light';
    try {
        var storedScheme = window.localStorage.getItem(PREVIEW_SCHEME_KEY);
        if (storedScheme === 'light' || storedScheme === 'dark') { previewScheme = storedScheme; }
    } catch (e) { /* storage may be disabled */ }

    function persistPreviewScheme(scheme) {
        try { window.localStorage.setItem(PREVIEW_SCHEME_KEY, scheme); } catch (e) { /* storage may be disabled */ }
    }

    /* ── small helpers ─────────────────────────────────────────────────── */

    function showError(message) {
        if (!errorEl) { return; }
        if (!message) { errorEl.hidden = true; errorEl.textContent = ''; return; }
        errorEl.hidden = false;
        errorEl.textContent = message;
    }

    function setStatus(text) { if (statusEl) { statusEl.textContent = text; } }

    function isDirty() { return snapshot() !== savedJson; }

    // The server stores an empty style as [] (PHP array) while this editor
    // works with {} objects; both mean "no overrides", so the comparison
    // drops empty style entries to keep the dirty state honest.
    function serializeDocument(value) {
        return JSON.stringify(value, function (key, entry) {
            if (key === 'style' && entry && typeof entry === 'object' && Object.keys(entry).length === 0) { return undefined; }
            return entry;
        });
    }

    function snapshot() { return serializeDocument(doc); }

    function markDirty() {
        var dirty = isDirty();
        setStatus(dirty ? 'Unsaved changes' : 'All changes saved');
        if (statusPill) {
            statusPill.textContent = dirty ? 'Unsaved changes' : 'All changes saved';
            statusPill.classList.toggle('is-warn', dirty);
            statusPill.classList.toggle('is-ok', !dirty);
        }
        updateUndoButtons();
    }

    function toast(message, kind) {
        if (!toastEl) { return; }
        toastEl.textContent = message;
        toastEl.className = 'cza-toast is-on' + (kind === 'error' ? ' cza-toast--error' : '');
        if (toastTimer) { clearTimeout(toastTimer); }
        toastTimer = setTimeout(function () { toastEl.classList.remove('is-on'); }, 3200);
    }

    function structureError(message) {
        showError(message);
        toast(message, 'error');
    }

    function columnWidgetCount(column) {
        return column && Array.isArray(column.widgets) ? column.widgets.length : 0;
    }

    function mergedWidgetCount(columns, firstIndex) {
        return columns.slice(firstIndex).reduce(function (count, column) {
            return count + columnWidgetCount(column);
        }, 0);
    }

    function canAddWidgetTo(column) {
        if (columnWidgetCount(column) < MAX_WIDGETS_PER_COLUMN) { return true; }
        structureError('A column can contain at most ' + MAX_WIDGETS_PER_COLUMN + ' widgets. Move or remove a widget before adding another; your draft is still here.');
        return false;
    }

    function ensureColumns(section) {
        var layout = Object.hasOwn(LAYOUT_COLUMNS, section.layout) ? section.layout : 'full';
        section.layout = layout;
        var count = LAYOUT_COLUMNS[layout];
        var spans = LAYOUT_SPANS[layout] || [12];
        if (!Array.isArray(section.columns)) { section.columns = []; }
        while (section.columns.length < count) {
            section.columns.push({ width: spans[section.columns.length] || 12, style: {}, widgets: [] });
        }
        if (section.columns.length > count) {
            if (mergedWidgetCount(section.columns, count - 1) > MAX_WIDGETS_PER_COLUMN) {
                return false;
            }
            var overflow = section.columns.splice(count);
            var last = section.columns[count - 1];
            if (!Array.isArray(last.widgets)) { last.widgets = []; }
            overflow.forEach(function (removed) {
                if (Array.isArray(removed && removed.widgets)) {
                    last.widgets.push.apply(last.widgets, removed.widgets);
                }
            });
        }
        var balanced = state.validSpans(section.columns.map(function (col) { return col.width; }), count);
        section.columns.forEach(function (col, i) {
            if (!Array.isArray(col.widgets)) { col.widgets = []; }
            if (!balanced) { col.width = spans[i]; }
            if (!col.style || typeof col.style !== 'object' || Array.isArray(col.style)) { col.style = {}; }
        });
        return true;
    }

    function defaultProps(type) {
        var def = widgetRegistry[type];
        if (!def) { return {}; }
        var props = {};
        (def.fields || []).forEach(function (f) {
            props[f.key] = f.default !== undefined ? f.default : (f.type === 'select' && f.options && f.options.length ? f.options[0][0] : '');
        });
        if (def.variants && def.variants.length) { props.variant = def.variants[0]; }
        if (def.items) {
            var blank = {};
            def.items.keys.forEach(function (k) { blank[k] = ''; });
            props.items = [blank];
        }
        return props;
    }

    function normalizeWidget(widget) {
        if (!record(widget) || typeof widget.type !== 'string') { return; }
        var defaults = defaultProps(widget.type);
        if (!Object.keys(defaults).length) { return; }
        widget.props = state.normalizeWidgetProps(widget.props, defaults);
    }

    function normalizeSectionWidgets(section) {
        if (!record(section) || !Array.isArray(section.columns)) { return; }
        section.columns.forEach(function (column) {
            if (!record(column) || !Array.isArray(column.widgets)) { return; }
            column.widgets.forEach(normalizeWidget);
        });
    }

    function normalizeDocumentWidgets(document_) {
        if (!record(document_) || !Array.isArray(document_.sections)) { return; }
        document_.sections.forEach(normalizeSectionWidgets);
    }

    function newSection() {
        return {
            id: uid('sec'), layout: 'full', padding: 'lg', background: 'default',
            anchor: '', class: '', style: {}, motion: 'none', decor: 'none', overlap: false,
            bg_image: '', bg_fit: 'cover', overlay: 'none', visibility: 'all', inner_width: 'theme',
            columns: [{ width: 12, style: {}, widgets: [] }]
        };
    }

    function newWidget(type) {
        return { id: uid('w'), type: type, props: defaultProps(type), style: {}, motion: 'none', anchor: '', class: '', visibility: 'all' };
    }

    function colIndexFromId(columnId, section) {
        if (!columnId) { return 0; }
        var m = String(columnId).match(/-c(\d+)$/);
        if (m) { return parseInt(m[1], 10); }
        return 0;
    }

    function findSection(sectionId) {
        for (var i = 0; i < doc.sections.length; i++) {
            if (doc.sections[i].id === sectionId) { return { index: i, section: doc.sections[i] }; }
        }
        return null;
    }

    function findWidgetLocation(widgetId) {
        for (var s = 0; s < doc.sections.length; s++) {
            var section = doc.sections[s];
            ensureColumns(section);
            for (var c = 0; c < section.columns.length; c++) {
                var widgets = section.columns[c].widgets;
                for (var w = 0; w < widgets.length; w++) {
                    if (widgets[w].id === widgetId) {
                        return { s: s, c: c, w: w, section: section, column: section.columns[c], widget: widgets[w] };
                    }
                }
            }
        }
        return null;
    }

    function findColumnLocation(sectionId, columnId) {
        var found = findSection(sectionId);
        if (!found) { return null; }
        ensureColumns(found.section);
        var c = colIndexFromId(columnId, found.section);
        if (!found.section.columns[c]) { c = 0; }
        return { s: found.index, c: c, section: found.section, column: found.section.columns[c] };
    }

    /* ── history ───────────────────────────────────────────────────────── */

    function pushHistory(snapshotOverride) {
        var snap = typeof snapshotOverride === 'string' ? snapshotOverride : snapshot();
        if (history[historyIndex] === snap) { return; }
        history = history.slice(0, historyIndex + 1);
        history.push(snap);
        if (history.length > 50) { history.shift(); }
        historyIndex = history.length - 1;
        updateUndoButtons();
    }

    function flushCoalescedHistory(snapshotOverride) {
        if (coalesceTimer) { clearTimeout(coalesceTimer); }
        coalesceTimer = null;
        if (coalesceKey === null) { return; }
        coalesceKey = null;
        pushHistory(snapshotOverride);
    }

    // Rapid edits in one control form a single transition from the state
    // before the first keystroke to the final state after the quiet period.
    function coalescedHistory(key, beforeSnapshot) {
        if (coalesceKey !== key) {
            if (coalesceKey !== null) { flushCoalescedHistory(beforeSnapshot); }
            coalesceKey = key;
        }
        if (coalesceTimer) { clearTimeout(coalesceTimer); }
        coalesceTimer = setTimeout(function () { flushCoalescedHistory(); }, 700);
    }

    function restoreFromHistory() {
        doc = JSON.parse(history[historyIndex]);
        selected = null;
        renderAll();
        reloadCanvas();
        markDirty();
    }

    function undo() {
        flushCoalescedHistory();
        if (historyIndex <= 0) { return; }
        historyIndex--;
        restoreFromHistory();
    }

    function redo() {
        flushCoalescedHistory();
        if (historyIndex >= history.length - 1) { return; }
        historyIndex++;
        restoreFromHistory();
    }

    function updateUndoButtons() {
        var u = root.querySelector('[data-cz-undo]');
        var r = root.querySelector('[data-cz-redo]');
        if (u) { u.disabled = historyIndex <= 0; }
        if (r) { r.disabled = historyIndex >= history.length - 1; }
    }

    /* ── mutation helpers ─────────────────────────────────────────────── */

    function mutate(fn, opts) {
        flushCoalescedHistory();
        fn();
        showError('');
        pushHistory();
        renderAll();
        markDirty();
        if (!(opts && opts.noReload)) { reloadCanvas(); }
    }

    /* ── outline (left structure tree) ─────────────────────────────────── */

    function renderOutline() {
        if (!outlineEl) { return; }
        outlineEl.innerHTML = '';
        if (!doc.sections || doc.sections.length === 0) {
            outlineEl.innerHTML = '<div class="cza-section-row"><span class="cza-note">No sections yet. Add one or drag a widget onto the canvas.</span></div>';
            return;
        }

        doc.sections.forEach(function (section, sIndex) {
            ensureColumns(section);
            var row = document.createElement('div');
            row.className = 'cza-outline-section' + (selected && selected.kind === 'section' && selected.sectionId === section.id ? ' is-selected' : '');

            var head = document.createElement('div');
            head.className = 'cza-outline-section__head';
            head.innerHTML = '<strong>Section ' + (sIndex + 1) + '</strong>'
                + '<span class="cza-section-row__slug"></span>'
                + '<span class="cza-section-row__spacer"></span>';
            head.querySelector('.cza-section-row__slug').textContent = section.layout + ' · ' + section.background;
            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'cza-btn cza-btn--danger cza-btn--sm';
            remove.textContent = 'Remove';
            remove.addEventListener('click', function (e) {
                e.stopPropagation();
                mutate(function () { doc.sections.splice(sIndex, 1); selected = null; });
            });
            head.appendChild(remove);
            head.addEventListener('click', function () { selectOnCanvas({ kind: 'section', sectionId: section.id }); });
            row.appendChild(head);

            section.columns.forEach(function (col, cIndex) {
                var colEl = document.createElement('div');
                colEl.className = 'cza-outline-column' + (selected && selected.kind === 'column' && selected.sectionId === section.id && selected.columnId === section.id + '-c' + cIndex ? ' is-selected' : '');
                var colLabel = document.createElement('div');
                colLabel.className = 'cza-outline-column__label';
                colLabel.textContent = 'Column ' + (cIndex + 1) + ' · span ' + (col.width || 12);
                colLabel.addEventListener('click', function (e) {
                    e.stopPropagation();
                    selectOnCanvas({ kind: 'column', sectionId: section.id, columnId: section.id + '-c' + cIndex });
                });
                colEl.appendChild(colLabel);

                col.widgets.forEach(function (widget, wIndex) {
                    var wEl = document.createElement('div');
                    wEl.className = 'cza-outline-widget' + (selected && selected.kind === 'widget' && selected.widgetId === widget.id ? ' is-selected' : '');
                    var label = document.createElement('span');
                    label.textContent = WIDGET_LABELS[widget.type] || widget.type;
                    wEl.appendChild(label);
                    var del = document.createElement('button');
                    del.type = 'button';
                    del.className = 'cza-btn cza-btn--ghost cza-btn--sm';
                    del.textContent = '×';
                    del.title = 'Remove widget';
                    del.addEventListener('click', function (e) {
                        e.stopPropagation();
                        mutate(function () {
                            col.widgets.splice(wIndex, 1);
                            selected = { kind: 'column', sectionId: section.id, columnId: section.id + '-c' + cIndex };
                        });
                    });
                    wEl.appendChild(del);
                    wEl.addEventListener('click', function (e) {
                        e.stopPropagation();
                        selectOnCanvas({ kind: 'widget', sectionId: section.id, columnId: section.id + '-c' + cIndex, widgetId: widget.id });
                    });
                    colEl.appendChild(wEl);
                });
                row.appendChild(colEl);
            });

            outlineEl.appendChild(row);
        });
    }

    /* ── selection, breadcrumb, inspector tabs ─────────────────────────── */

    function selectOnCanvas(sel, opts) {
        selected = sel;
        if (!sel) { inspectorTab = 'content'; }
        renderAll();
        if (!(opts && opts.fromCanvas)) {
            postToCanvas({ type: 'select', kind: sel ? sel.kind : 'none', id: sel ? (sel.widgetId || sel.columnId || sel.sectionId) : '' });
        }
    }

    function clearSelection() { selectOnCanvas(null); }

    function breadcrumbParts() {
        if (!selected) { return []; }
        var parts = [];
        var found = findSection(selected.sectionId);
        if (found) { parts.push({ label: 'Section ' + (found.index + 1), sel: { kind: 'section', sectionId: selected.sectionId } }); }
        if (selected.columnId) {
            var col = findColumnLocation(selected.sectionId, selected.columnId);
            if (col) { parts.push({ label: 'Column ' + (col.c + 1), sel: { kind: 'column', sectionId: selected.sectionId, columnId: selected.columnId } }); }
        }
        if (selected.widgetId) {
            var wl = findWidgetLocation(selected.widgetId);
            if (wl) { parts.push({ label: WIDGET_LABELS[wl.widget.type] || wl.widget.type, sel: { kind: 'widget', sectionId: selected.sectionId, columnId: selected.columnId, widgetId: selected.widgetId } }); }
        }
        return parts;
    }

    function renderBreadcrumb() {
        if (!inspectorBreadcrumb) { return; }
        inspectorBreadcrumb.innerHTML = '';
        var parts = breadcrumbParts();
        if (!parts.length) { inspectorBreadcrumb.hidden = true; return; }
        inspectorBreadcrumb.hidden = false;
        parts.forEach(function (part, i) {
            if (i > 0) {
                var sep = document.createElement('span');
                sep.className = 'cza-breadcrumb__sep';
                sep.textContent = '›';
                inspectorBreadcrumb.appendChild(sep);
            }
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cza-breadcrumb__item';
            btn.textContent = part.label;
            btn.addEventListener('click', function () { selectOnCanvas(part.sel); });
            inspectorBreadcrumb.appendChild(btn);
        });
    }

    function setInspectorTab(tab) {
        inspectorTab = tab === 'style' ? 'style' : 'content';
        root.querySelectorAll('[data-cz-inspector-tab]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-cz-inspector-tab') === inspectorTab);
        });
        renderInspector();
    }

    /* ── inspector controls ───────────────────────────────────────────── */

    function field(label, input) {
        var wrap = document.createElement('div');
        wrap.className = 'cza-field';
        var lab = document.createElement('label');
        lab.textContent = label;
        wrap.appendChild(lab);
        wrap.appendChild(input);
        if (input && input.setAttribute) { input.setAttribute('data-field', label); }
        return wrap;
    }

    function textInput(value, onChange) {
        var input = document.createElement('input');
        var historyKey = uid('field');
        input.type = 'text';
        input.value = value || '';
        input.addEventListener('input', function () {
            var before = snapshot();
            onChange(input.value);
            markDirty();
            coalescedHistory(historyKey, before);
            scheduleReload();
        });
        return input;
    }

    function textArea(value, onChange, rows) {
        var input = document.createElement('textarea');
        var historyKey = uid('field');
        input.rows = rows || 4;
        input.value = value || '';
        input.addEventListener('input', function () {
            var before = snapshot();
            onChange(input.value);
            markDirty();
            coalescedHistory(historyKey, before);
            scheduleReload();
        });
        return input;
    }

    function selectInput(value, options, onChange) {
        var select = document.createElement('select');
        options.forEach(function (opt) {
            var o = document.createElement('option');
            o.value = opt[0]; o.textContent = opt[1];
            if (String(value) === String(opt[0])) { o.selected = true; }
            select.appendChild(o);
        });
        select.addEventListener('change', function () { onChange(select.value); });
        return select;
    }

    function chipRow(label, chips, current, onPick) {
        var wrap = document.createElement('div');
        wrap.className = 'cza-field';
        var lab = document.createElement('label');
        lab.textContent = label;
        wrap.appendChild(lab);
        var row = document.createElement('div');
        row.className = 'cza-chips';
        chips.forEach(function (chip) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cza-chip' + (String(current) === String(chip[0]) ? ' is-active' : '');
            btn.textContent = chip[1];
            btn.addEventListener('click', function () {
                row.querySelectorAll('.cza-chip').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                onPick(chip[0]);
            });
            row.appendChild(btn);
        });
        wrap.appendChild(row);
        return wrap;
    }

    function renderItemsEditor(items, keys, onChange) {
        var wrap = document.createElement('div');
        wrap.style.display = 'flex'; wrap.style.flexDirection = 'column'; wrap.style.gap = '10px';

        function redraw() {
            wrap.innerHTML = '';
            items.forEach(function (item, index) {
                var card = document.createElement('div');
                card.className = 'cza-item-card';
                keys.forEach(function (key) {
                    if (key === 'src') {
                        var imageControls = document.createElement('div');
                        imageControls.className = 'cza-field';
                        var imageLabel = document.createElement('label');
                        imageLabel.textContent = 'Image path';
                        imageControls.appendChild(imageLabel);
                        imageControls.appendChild(imagePickerField(item, key));
                        card.appendChild(imageControls);
                        return;
                    }
                    var input = (key === 'answer' || key === 'desc')
                        ? textArea(item[key] || '', function (v) { item[key] = v; }, 2)
                        : textInput(item[key] || '', function (v) { item[key] = v; });
                    card.appendChild(field(key, input));
                });
                var rm = document.createElement('button');
                rm.type = 'button'; rm.className = 'cza-btn cza-btn--danger cza-btn--sm'; rm.textContent = 'Remove item';
                rm.addEventListener('click', function () {
                    mutate(function () { items.splice(index, 1); });
                });
                card.appendChild(rm);
                wrap.appendChild(card);
            });
            var add = document.createElement('button');
            add.type = 'button'; add.className = 'cza-btn cza-btn--ghost cza-btn--sm'; add.textContent = 'Add item';
            add.addEventListener('click', function () {
                mutate(function () {
                    var blank = {}; keys.forEach(function (k) { blank[k] = ''; });
                    items.push(blank);
                });
            });
            wrap.appendChild(add);
        }
        redraw();
        return wrap;
    }

    /* ── style helpers (mirror Page::styleVars / styleClasses) ─────────── */

    function ensureStyle(target) {
        if (!target.style || typeof target.style !== 'object' || Array.isArray(target.style)) { target.style = {}; }
        return target.style;
    }

    function styleVars(style) {
        // Structured map (property => value), not a CSS string: the canvas
        // re-validates both sides of the contract before applying anything.
        var map = {
            color: '--czw-el-color', bg: '--czw-el-bg', fs: '--czw-el-fs', btn_fs: '--czw-el-btn-fs', lh: '--czw-el-lh',
            ls: '--czw-el-ls', fw: '--czw-el-fw', ta: '--czw-el-ta', tt: '--czw-el-tt',
            gap: '--czw-el-gap', max: '--czw-el-max', min_h: '--czw-el-min-h',
            radius: '--czw-el-radius', opacity: '--czw-el-opacity'
        };
        var out = {};
        Object.keys(map).forEach(function (key) {
            if (style[key]) { out[map[key]] = String(style[key]); }
        });
        ['pad', 'mar'].forEach(function (key) {
            var box = style[key];
            if (!Array.isArray(box) || box.length !== 4) { return; }
            var prefix = key === 'pad' ? '--czw-el-pad' : '--czw-el-mar';
            ['t', 'r', 'b', 'l'].forEach(function (side, i) {
                if (box[i]) { out[prefix + '-' + side] = String(box[i]); }
            });
        });
        var hover = style.hover || {};
        ['color', 'bg', 'lift', 'scale'].forEach(function (key) {
            if (hover[key]) { out['--czw-el-hover-' + key] = String(hover[key]); }
        });
        return out;
    }

    function styleClasses(style) {
        var classes = [];
        var hover = style.hover || {};
        if (hover.bg) { classes.push('czw-el-hover-bg'); }
        if (hover.color) { classes.push('czw-el-hover-color'); }
        if (hover.lift || hover.scale) { classes.push('czw-el-hover-move'); }
        if (style.shadow) { classes.push('czw-el-shadow-' + style.shadow); }
        ['fs', 'btn_fs', 'fw', 'lh', 'ls', 'tt', 'color', 'ta', 'gap', 'max', 'min_h', 'radius', 'opacity', 'pad', 'mar'].forEach(function (key) {
            if (style[key] && (!Array.isArray(style[key]) || style[key].length)) {
                classes.push('czw-el-' + key.replace(/_/g, '-'));
            }
        });
        if (style.bg) { classes.push('czw-el-bg'); }
        return classes;
    }

    function styleTargetKind(target) {
        return target && target.type ? 'widget' : 'section';
    }

    function pushStyle(target) {
        if (!selected) { return; }
        var id = target.type ? selected.widgetId : selected.sectionId;
        if (!id) { return; }
        postToCanvas({
            type: 'style',
            kind: target.type ? 'widget' : 'section',
            id: id,
            vars: styleVars(target.style || {}),
            classes: styleClasses(target.style || {})
        });
    }

    function applyStyle(target, key, value) {
        var before = snapshot();
        var style = ensureStyle(target);
        if (key.indexOf('hover.') === 0) {
            var hkey = key.slice(6);
            if (!style.hover || typeof style.hover !== 'object') { style.hover = {}; }
            if (value === '' || value === null) { delete style.hover[hkey]; } else { style.hover[hkey] = value; }
            if (Object.keys(style.hover).length === 0) { delete style.hover; }
        } else if (value === '' || value === null) {
            delete style[key];
        } else {
            style[key] = value;
        }
        markDirty();
        coalescedHistory('style:' + (target.type ? selected.widgetId : selected.sectionId) + ':' + key, before);
        pushStyle(target);
        scheduleDraftSync();
    }

    function applyBox(target, key, values) {
        var before = snapshot();
        var style = ensureStyle(target);
        var filled = values.map(function (v) { return String(v || '').trim(); });
        if (filled.every(function (v) { return v === ''; })) {
            delete style[key];
        } else {
            style[key] = filled.map(function (v) { return v === '' ? '0px' : v; });
        }
        markDirty();
        coalescedHistory('style:' + (target.type ? selected.widgetId : selected.sectionId) + ':' + key, before);
        pushStyle(target);
        scheduleDraftSync();
    }

    function resetStyle(target) {
        // Keep the key (the sanitizer always returns an object): the dirty
        // check compares JSON, so deleting it would read as a change forever.
        mutate(function () { target.style = {}; });
        pushStyle(target);
        renderInspector();
    }

    /* ── advanced style controls ──────────────────────────────────────── */

    function colorRow(label, target, key) {
        var style = target.style || {};
        var current = key.indexOf('hover.') === 0
            ? ((style.hover || {})[key.slice(6)] || '')
            : (style[key] || '');
        var row = document.createElement('div');
        row.className = 'cza-field';
        var lab = document.createElement('label');
        lab.textContent = label;
        row.appendChild(lab);
        var line = document.createElement('div');
        line.className = 'cza-color-line';
        var picker = document.createElement('input');
        picker.type = 'color';
        picker.value = /^#[0-9a-f]{6}$/i.test(current) ? current : '#2062c4';
        var text = document.createElement('input');
        text.type = 'text';
        text.placeholder = 'Theme default';
        text.value = current;
        var reset = document.createElement('button');
        reset.type = 'button'; reset.className = 'cza-var__reset'; reset.title = 'Reset'; reset.textContent = '↺';
        picker.addEventListener('input', function () { text.value = picker.value; applyStyle(target, key, picker.value); });
        text.addEventListener('input', function () {
            var v = text.value.trim();
            applyStyle(target, key, /^#[0-9a-f]{3,8}$/i.test(v) ? v : '');
        });
        reset.addEventListener('click', function () {
            text.value = ''; picker.value = '#2062c4';
            applyStyle(target, key, '');
        });
        line.appendChild(picker); line.appendChild(text); line.appendChild(reset);
        row.appendChild(line);
        return row;
    }

    function lengthRow(label, target, key, placeholder, hint) {
        var style = target.style || {};
        var current = key.indexOf('hover.') === 0
            ? ((style.hover || {})[key.slice(6)] || '')
            : (style[key] || '');
        var input = document.createElement('input');
        input.type = 'text';
        input.placeholder = placeholder || '';
        input.value = current;
        input.addEventListener('input', function () { applyStyle(target, key, input.value.trim()); });
        var wrap = field(label, input);
        if (hint) {
            var h = document.createElement('span');
            h.className = 'cza-hint';
            h.textContent = hint;
            wrap.appendChild(h);
        }
        return wrap;
    }

    function selectStyleRow(label, target, key, options) {
        var style = target.style || {};
        var current = style[key] || '';
        var wrap = field(label, selectInput(current, options, function (v) { applyStyle(target, key, v); }));
        return wrap;
    }

    function boxEditor(label, target, key) {
        var style = target.style || {};
        var box = Array.isArray(style[key]) ? style[key].slice() : ['', '', '', ''];
        var wrap = document.createElement('div');
        wrap.className = 'cza-field';
        var lab = document.createElement('label');
        lab.textContent = label;
        wrap.appendChild(lab);
        var grid = document.createElement('div');
        grid.className = 'cza-box-model';
        var inputs = [];
        ['Top', 'Right', 'Bottom', 'Left'].forEach(function (side, i) {
            var cell = document.createElement('div');
            cell.className = 'cza-box-model__cell';
            var s = document.createElement('span');
            s.textContent = side;
            var input = document.createElement('input');
            input.type = 'text';
            input.placeholder = '0';
            input.value = box[i] || '';
            input.addEventListener('input', function () {
                applyBox(target, key, inputs.map(function (inp) { return inp.value.trim(); }));
            });
            inputs.push(input);
            cell.appendChild(s); cell.appendChild(input);
            grid.appendChild(cell);
        });
        wrap.appendChild(grid);
        var link = document.createElement('label');
        link.className = 'cza-check';
        var cb = document.createElement('input');
        cb.type = 'checkbox';
        link.appendChild(cb);
        link.appendChild(document.createTextNode(' Link all sides'));
        cb.addEventListener('change', function () {
            if (!cb.checked) { return; }
            var v = inputs[0].value.trim();
            inputs.forEach(function (inp) { inp.value = v; inp._value = v; });
            applyBox(target, key, inputs.map(function () { return v; }));
        });
        wrap.appendChild(link);
        return wrap;
    }

    function presetChips(target) {
        var style = target.style || {};
        var wrap = document.createElement('div');
        wrap.className = 'cza-preset-chips';

        wrap.appendChild(chipRow('Align', [
            ['left', 'Left'], ['center', 'Center'], ['right', 'Right']
        ], style.ta || '', function (v) { applyStyle(target, 'ta', v); }));
        wrap.appendChild(chipRow('Text size', [
            ['14px', 'S'], ['18px', 'M'], ['24px', 'L'], ['36px', 'XL']
        ], style.fs || '', function (v) { applyStyle(target, 'fs', v); }));
        // Buttons do not follow Text size (content text only), so they get
        // their own control; the theme scales padding with this font size.
        wrap.appendChild(chipRow('Button size', [
            ['13px', 'S'], ['14.5px', 'M'], ['17px', 'L'], ['20px', 'XL']
        ], style.btn_fs || '', function (v) { applyStyle(target, 'btn_fs', v); }));
        wrap.appendChild(chipRow('Spacing', [
            ['12px', 'Compact'], ['24px', 'Normal'], ['40px', 'Roomy']
        ], Array.isArray(style.pad) ? style.pad[0] : '', function (v) { applyBox(target, 'pad', [v, v, v, v]); }));
        wrap.appendChild(chipRow('Radius', [
            ['0px', 'Square'], ['10px', 'Soft'], ['22px', 'Round']
        ], style.radius || '', function (v) { applyStyle(target, 'radius', v); }));
        return wrap;
    }

    function advancedPanel(target) {
        var details = document.createElement('details');
        details.className = 'cza-advanced';
        var summary = document.createElement('summary');
        summary.textContent = 'Advanced overrides';
        details.appendChild(summary);
        var body = document.createElement('div');
        body.className = 'cza-advanced__body';

        var group1 = document.createElement('div');
        group1.className = 'cza-fieldset';
        var h1 = document.createElement('h3');
        h1.className = 'cza-fieldset__title';
        h1.textContent = 'Colour';
        group1.appendChild(h1);
        group1.appendChild(colorRow('Text colour', target, 'color'));
        group1.appendChild(colorRow('Background', target, 'bg'));
        body.appendChild(group1);

        var group2 = document.createElement('div');
        group2.className = 'cza-fieldset';
        var h2 = document.createElement('h3');
        h2.className = 'cza-fieldset__title';
        h2.textContent = 'Typography';
        group2.appendChild(h2);
        group2.appendChild(lengthRow('Font size', target, 'fs', '18px', 'px / rem / em'));
        group2.appendChild(selectStyleRow('Weight', target, 'fw', [
            ['', 'Default'], ['400', 'Regular'], ['500', 'Medium'], ['600', 'Semibold'], ['700', 'Bold'], ['800', 'Extra bold']
        ]));
        group2.appendChild(lengthRow('Line height', target, 'lh', '1.4', 'Unitless or em'));
        group2.appendChild(lengthRow('Letter spacing', target, 'ls', '0.02em', 'px / em'));
        group2.appendChild(selectStyleRow('Transform', target, 'tt', [['', 'Default'], ['none', 'None'], ['uppercase', 'Uppercase']]));
        body.appendChild(group2);

        var group3 = document.createElement('div');
        group3.className = 'cza-fieldset';
        var h3 = document.createElement('h3');
        h3.className = 'cza-fieldset__title';
        h3.textContent = 'Spacing & size';
        group3.appendChild(h3);
        group3.appendChild(boxEditor('Padding', target, 'pad'));
        group3.appendChild(boxEditor('Margin', target, 'mar'));
        group3.appendChild(lengthRow('Gap', target, 'gap', '12px', 'Space between stacked items'));
        group3.appendChild(lengthRow('Max width', target, 'max', '720px', 'px / rem / % / vw'));
        group3.appendChild(lengthRow('Min height', target, 'min_h', '320px', 'px / rem / vh'));
        body.appendChild(group3);

        var group4 = document.createElement('div');
        group4.className = 'cza-fieldset';
        var h4 = document.createElement('h3');
        h4.className = 'cza-fieldset__title';
        h4.textContent = 'Decoration & hover';
        group4.appendChild(h4);
        group4.appendChild(selectStyleRow('Shadow', target, 'shadow', [
            ['', 'Default'], ['none', 'None'], ['sm', 'Small'], ['md', 'Medium'], ['lg', 'Large']
        ]));
        group4.appendChild(lengthRow('Opacity', target, 'opacity', '1', '0 – 1'));
        group4.appendChild(colorRow('Hover background', target, 'hover.bg'));
        group4.appendChild(colorRow('Hover text colour', target, 'hover.color'));
        group4.appendChild(lengthRow('Hover lift', target, 'hover.lift', '2px', 'px'));
        group4.appendChild(lengthRow('Hover scale', target, 'hover.scale', '1.02', '1 – 1.15'));
        body.appendChild(group4);

        var reset = document.createElement('button');
        reset.type = 'button';
        reset.className = 'cza-btn cza-btn--danger cza-btn--sm';
        reset.textContent = 'Reset all overrides';
        reset.addEventListener('click', function () { resetStyle(target); });
        body.appendChild(reset);

        details.appendChild(body);
        return details;
    }

    /* ── inspector rendering ─────────────────────────────────────────── */

    // Image field: path/URL text, file upload and the media-library picker.
    function imageField(widget, props) {
        var wrap = document.createElement('div');
        wrap.className = 'cza-field';
        var lab = document.createElement('label');
        lab.textContent = 'Image';
        wrap.appendChild(lab);
        wrap.appendChild(textInput(props.src, function (v) { props.src = v; }));

        var actions = document.createElement('div');
        actions.className = 'cza-row';

        var upload = document.createElement('input');
        upload.type = 'file'; upload.accept = 'image/png,image/jpeg,image/webp';
        upload.addEventListener('change', function () {
            if (!upload.files || !upload.files[0]) { return; }
            var body = new FormData(); body.append('image', upload.files[0]);
            fetch(uploadUrl, { method: 'POST', body: body, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                .then(function (res) {
                    if (!res.ok || !res.data.src) { showError((res.data && res.data.message) || 'Upload failed.'); return; }
                    mutate(function () { props.src = res.data.src; });
                })
                .catch(function () { showError('Upload failed.'); });
        });
        actions.appendChild(upload);

        var library = document.createElement('button');
        library.type = 'button';
        library.className = 'cza-btn cza-btn--ghost cza-btn--sm';
        library.textContent = 'Media library';
        library.addEventListener('click', function () {
            openMediaPicker(function (src) { mutate(function () { props.src = src; }); });
        });
        actions.appendChild(library);
        wrap.appendChild(actions);
        return wrap;
    }

    // The same upload / media-library affordances for any string field of any
    // object (a section's background image, for example).
    function imagePickerField(target, key) {
        var holder = { value: target[key] || '' };
        var wrap = document.createElement('div');
        wrap.className = 'cza-row';
        wrap.appendChild(textInput(holder.value, function (v) {
            target[key] = v;
            holder.value = v;
            scheduleReload();
        }));

        var upload = document.createElement('input');
        upload.type = 'file'; upload.accept = 'image/png,image/jpeg,image/webp';
        upload.addEventListener('change', function () {
            if (!upload.files || !upload.files[0]) { return; }
            var body = new FormData(); body.append('image', upload.files[0]);
            fetch(uploadUrl, { method: 'POST', body: body, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                .then(function (res) {
                    if (!res.ok || !res.data.src) { showError((res.data && res.data.message) || 'Upload failed.'); return; }
                    mutate(function () { target[key] = res.data.src; });
                })
                .catch(function () { showError('Upload failed.'); });
        });
        wrap.appendChild(upload);

        var library = document.createElement('button');
        library.type = 'button';
        library.className = 'cza-btn cza-btn--ghost cza-btn--sm';
        library.textContent = 'Media';
        library.addEventListener('click', function () {
            openMediaPicker(function (src) { mutate(function () { target[key] = src; }); });
        });
        wrap.appendChild(library);

        var copy = document.createElement('button');
        copy.type = 'button';
        copy.className = 'cza-btn cza-btn--ghost cza-btn--sm';
        copy.textContent = 'Copy path';
        copy.addEventListener('click', function () {
            var value = String(target[key] || '');
            if (!value) { return; }
            if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
                toast('Clipboard access is unavailable. Copy the path from the field.', 'error');
                return;
            }
            navigator.clipboard.writeText(value).then(function () {
                toast('Image path copied.');
            }).catch(function () {
                toast('Could not copy the image path. Copy it from the field instead.', 'error');
            });
        });
        wrap.appendChild(copy);
        return wrap;
    }

    // Media library modal: lists uploaded images from the media endpoint.
    // The three outcomes are distinct and all visible: a loading state, an
    // explicit "empty" state, a populated grid, and an error state when the
    // request fails (no stuck "Loading…" anymore).
    function openMediaPicker(onPick) {
        var mediaUrl = root.getAttribute('data-media-url') || '';
        var backdrop = document.createElement('div');
        backdrop.className = 'cza-modal';
        var dialog = document.createElement('div');
        dialog.className = 'cza-modal__dialog';
        var head = document.createElement('div');
        head.className = 'cza-modal__head';
        var headTitle = document.createElement('strong');
        headTitle.textContent = 'Media library';
        head.appendChild(headTitle);
        var close = document.createElement('button');
        close.type = 'button'; close.className = 'cza-inspector-close'; close.textContent = '✕'; close.title = 'Close';
        head.appendChild(close);
        var body = document.createElement('div');
        body.className = 'cza-modal__body';
        var hint = document.createElement('p');
        hint.className = 'cza-hint';
        hint.textContent = 'Loading…';
        body.appendChild(hint);
        var grid = document.createElement('div');
        grid.className = 'cza-media';
        grid.hidden = true;
        body.appendChild(grid);
        dialog.appendChild(head);
        dialog.appendChild(body);
        backdrop.appendChild(dialog);
        document.body.appendChild(backdrop);

        function setBody(message, showGrid) {
            hint.textContent = message || '';
            hint.hidden = !message;
            grid.hidden = !showGrid;
        }

        function dismiss() { backdrop.remove(); }
        close.addEventListener('click', dismiss);
        backdrop.addEventListener('click', function (e) { if (e.target === backdrop) { dismiss(); } });

        fetch(mediaUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) { throw new Error('HTTP ' + r.status); }
                return r.json();
            })
            .then(function (data) {
                if (!backdrop.isConnected) { return; } // closed meanwhile
                var items = (data && Array.isArray(data.items)) ? data.items : null;
                if (items === null) { throw new Error('bad payload'); }
                if (!items.length) {
                    setBody('No images uploaded yet. Upload one from an image field first.', false);
                    return;
                }
                setBody('', true);
                items.forEach(function (item) {
                    var cell = document.createElement('div');
                    cell.className = 'cza-media__cell';
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'cza-media__item';
                    btn.title = item.name;
                    var img = document.createElement('img');
                    img.src = item.url; img.alt = item.name; img.loading = 'lazy';
                    var name = document.createElement('span');
                    name.textContent = item.name.length > 22 ? item.name.slice(0, 19) + '…' : item.name;
                    btn.appendChild(img); btn.appendChild(name);
                    btn.addEventListener('click', function () { onPick(item.src); dismiss(); });
                    var del = document.createElement('button');
                    del.type = 'button';
                    del.className = 'cza-media__del';
                    del.title = 'Delete this image';
                    del.textContent = '🗑';
                    del.addEventListener('click', function (e) {
                        e.stopPropagation();
                        confirmDeleteMedia(item, cell);
                    });
                    cell.appendChild(btn);
                    cell.appendChild(del);
                    grid.appendChild(cell);
                });
            })
            .catch(function () {
                if (!backdrop.isConnected) { return; }
                setBody('Could not load the media library. Check the admin session and retry.', false);
            });
    }

    function confirmDeleteMedia(item, cell) {
        var template = root.getAttribute('data-media-delete-url') || '';
        if (!template || !window.confirm('Delete “' + item.name + '”? Cloudzy Studio will check the current page, saved pages and sections, revisions, and branding first. References on other sites cannot be detected.')) {
            return;
        }
        var url = template.replace('__NAME__', encodeURIComponent(item.name));
        postJson(url, { confirmed: true }).then(function (res) {
            if (res.ok && res.data.success) {
                cell.remove();
                toast('Image deleted.');
            } else {
                toast((res.data && res.data.message) || 'Could not delete that image.', 'error');
            }
        }).catch(function () { toast('Could not delete that image.', 'error'); });
    }

    // Fields come from the server registry (Widgets.php): one definition
    // drives the sanitizer, this inspector and the theme renderer.
    function widgetFields(widget) {
        var props = widget.props || (widget.props = {});
        var def = widgetRegistry[widget.type] || { fields: [], variants: [], items: null };
        function bind(label, input) { inspectorFields.appendChild(field(label, input)); }

        if (def.variants && def.variants.length > 1) {
            bind('Preset', selectInput(props.variant || def.variants[0],
                def.variants.map(function (v) { return [v, v.charAt(0).toUpperCase() + v.slice(1).replace(/-/g, ' ')]; }),
                function (v) { mutate(function () { props.variant = v; }); }));
        }

        (def.fields || []).forEach(function (f) {
            if (f.type === 'select') {
                bind(f.label, selectInput(props[f.key], f.options, function (v) { mutate(function () { props[f.key] = v; }); }));
            } else if (f.type === 'textarea') {
                bind(f.label, textArea(props[f.key], function (v) { props[f.key] = v; }, f.rows || 3));
            } else if (f.type === 'html') {
                bind(f.label, textArea(props[f.key], function (v) { props[f.key] = v; }, 8));
            } else if (f.type === 'image') {
                inspectorFields.appendChild(imageField(widget, props));
            } else {
                bind(f.label, textInput(props[f.key], function (v) { props[f.key] = v; }));
            }
        });

        if (def.items) {
            if (!Array.isArray(props.items)) { props.items = []; }
            inspectorFields.appendChild(field('Items', renderItemsEditor(props.items, def.items.keys, function () { scheduleReload(); })));
        }
    }

    function renderInspector() {
        if (!inspector || !inspectorFields) { return; }
        inspectorFields.innerHTML = '';
        renderBreadcrumb();
        inspector.hidden = false;
        if (!selected) {
            inspectorTitle.textContent = 'Select something';
            inspectorHint.textContent = 'Click a section, column or widget on the canvas, or pick one in Layers.';
            root.querySelectorAll('[data-cz-inspector-tab]').forEach(function (btn) { btn.disabled = true; });
            return;
        }
        root.querySelectorAll('[data-cz-inspector-tab]').forEach(function (btn) { btn.disabled = false; });

        if (selected.kind === 'section') {
            var found = findSection(selected.sectionId);
            if (!found) { inspector.hidden = true; return; }
            var section = found.section;
            ensureColumns(section);
            inspectorTitle.textContent = 'Section ' + (found.index + 1);
            inspectorHint.textContent = inspectorTab === 'style' ? 'Presets first, then optional overrides.' : 'Layout, spacing, background and anchor.';
            if (inspectorTab === 'style') {
                inspectorFields.appendChild(presetChips(section));
                inspectorFields.appendChild(chipRow('Motion', motionOptions, section.motion || 'none', function (v) { mutate(function () { section.motion = v; }); }));
                inspectorFields.appendChild(chipRow('Decoration', decorOptions, section.decor || 'none', function (v) { mutate(function () { section.decor = v; }); }));
                inspectorFields.appendChild(advancedPanel(section));
                return;
            }
            inspectorFields.appendChild(field('Layout', selectInput(section.layout, [
                ['full', 'Full width'], ['half', 'Two columns'], ['thirds', 'Three columns'], ['quarters', 'Four columns'],
            ], function (v) {
                var nextCount = LAYOUT_COLUMNS[v];
                var mergedCount = nextCount < section.columns.length
                    ? mergedWidgetCount(section.columns, nextCount - 1)
                    : 0;
                if (mergedCount > MAX_WIDGETS_PER_COLUMN) {
                    structureError('Changing this layout would put ' + mergedCount + ' widgets in one column. Move or remove widgets first; the layout and draft are unchanged.');
                    renderInspector();
                    return;
                }
                mutate(function () {
                    section.layout = v;
                    ensureColumns(section);
                });
            })));
            inspectorFields.appendChild(field('Padding', selectInput(section.padding, [
                ['none', 'None'], ['sm', 'Small'], ['md', 'Medium'], ['lg', 'Large'], ['xl', 'Extra large'],
            ], function (v) { mutate(function () { section.padding = v; }); })));
            inspectorFields.appendChild(field('Background', selectInput(section.background, [
                ['default', 'Default'], ['tinted', 'Tinted'], ['dark', 'Dark'], ['primary', 'Primary'],
            ], function (v) { mutate(function () { section.background = v; }); })));
            inspectorFields.appendChild(field('Content width', selectInput(section.inner_width || 'theme', [
                ['theme', 'Theme default'], ['720', 'Narrow'], ['960', 'Reading'], ['1120', 'Wide'], ['1280', 'Extra wide'], ['full', 'Full width'],
            ], function (v) { mutate(function () { section.inner_width = v; }); })));
            inspectorFields.appendChild(field('Background image', imagePickerField(section, 'bg_image')));
            inspectorFields.appendChild(field('Image fit', selectInput(section.bg_fit || 'cover', [

                ['cover', 'Cover'], ['contain', 'Contain'],
            ], function (v) { mutate(function () { section.bg_fit = v; }); })));
            inspectorFields.appendChild(field('Image overlay', selectInput(section.overlay || 'none', [
                ['none', 'None'], ['light', 'Light'], ['medium', 'Medium'], ['dark', 'Dark'],
            ], function (v) { mutate(function () { section.overlay = v; }); })));
            inspectorFields.appendChild(field('Show on devices', selectInput(section.visibility || 'all', [
                ['all', 'All devices'], ['desktop', 'Desktop only'], ['tablet', 'Tablet only'], ['mobile', 'Mobile only'],
            ], function (v) { mutate(function () { section.visibility = v; }); })));
            var overlapCheck = document.createElement('label');
            overlapCheck.className = 'cza-check';
            var overlapBox = document.createElement('input');
            overlapBox.type = 'checkbox';
            overlapBox.checked = !!section.overlap;
            overlapBox.addEventListener('change', function () { mutate(function () { section.overlap = overlapBox.checked; }); });
            overlapCheck.appendChild(overlapBox);
            overlapCheck.appendChild(document.createTextNode(' Pull the next section up (overlap)'));
            inspectorFields.appendChild(overlapCheck);
            inspectorFields.appendChild(field('Anchor id', textInput(section.anchor, function (v) { section.anchor = v; })));
            inspectorFields.appendChild(field('CSS class', textInput(section.class, function (v) { section.class = v; })));
            return;
        }

        if (selected.kind === 'column') {
            var loc = findColumnLocation(selected.sectionId, selected.columnId);
            if (!loc) { inspector.hidden = true; return; }
            inspectorTitle.textContent = 'Column ' + (loc.c + 1);
            inspectorHint.textContent = inspectorTab === 'style' ? 'Optional column-level overrides.' : 'Drag the handle on the canvas to resize, or set the 12-column span below.';
            if (inspectorTab === 'style') {
                if (!loc.column.style || typeof loc.column.style !== 'object' || Array.isArray(loc.column.style)) { loc.column.style = {}; }
                inspectorFields.appendChild(advancedPanel(loc.column));
                return;
            }
            var spanInput = document.createElement('input');
            spanInput.type = 'range'; spanInput.min = '1'; spanInput.max = String(13 - loc.section.columns.length);
            spanInput.disabled = loc.section.columns.length === 1;
            spanInput.value = String(loc.column.width || 12);
            var spanVal = document.createElement('span');
            spanVal.textContent = ' ' + (loc.column.width || 12) + ' / 12';
            spanInput.addEventListener('input', function () {
                var before = snapshot();
                state.rebalance(loc.section.columns, loc.c, Number(spanInput.value));
                spanVal.textContent = ' ' + loc.column.width + ' / 12';
                renderOutline();
                markDirty();
                coalescedHistory('column-width:' + loc.section.id + ':' + loc.c, before);
                scheduleReload();
            });
            var spanWrap = document.createElement('div');
            spanWrap.appendChild(spanInput); spanWrap.appendChild(spanVal);
            inspectorFields.appendChild(field('Width', spanWrap));
            return;
        }

        if (selected.kind === 'widget') {
            var wl = findWidgetLocation(selected.widgetId);
            if (!wl) { inspector.hidden = true; return; }
            inspectorTitle.textContent = WIDGET_LABELS[wl.widget.type] || wl.widget.type;
            inspectorHint.textContent = inspectorTab === 'style' ? 'Presets first, then optional overrides.' : 'Edits apply to the draft; Save publishes them.';
            if (inspectorTab === 'style') {
                inspectorFields.appendChild(presetChips(wl.widget));
                inspectorFields.appendChild(chipRow('Motion', motionOptions, wl.widget.motion || 'none', function (v) { mutate(function () { wl.widget.motion = v; }); }));
                inspectorFields.appendChild(advancedPanel(wl.widget));
                return;
            }
            widgetFields(wl.widget);
            // Widget-level identity: anchor for deep links, classes for
            // custom CSS, and a device restriction.
            inspectorFields.appendChild(field('Anchor id', textInput(wl.widget.anchor || '', function (v) { wl.widget.anchor = v; })));
            inspectorFields.appendChild(field('CSS class', textInput(wl.widget.class || '', function (v) { wl.widget.class = v; })));
            inspectorFields.appendChild(field('Show on devices', selectInput(wl.widget.visibility || 'all', [
                ['all', 'All devices'], ['desktop', 'Desktop only'], ['tablet', 'Tablet only'], ['mobile', 'Mobile only'],
            ], function (v) { mutate(function () { wl.widget.visibility = v; }); })));
        }
    }

    /* ── canvas messaging ─────────────────────────────────────────────── */

    // After every canvas reload the iframe loses the parent-side state
    // (device width, preview mode, color scheme, current selection). The
    // canvas announces readiness; this re-sends everything so a reload never
    // flashes the desktop-width, edit-mode, light-scheme default state.
    function resendCanvasState() {
        postToCanvas({ type: 'device', device: currentDevice });
        postToCanvas({ type: 'preview', on: previewMode });
        postToCanvas({ type: 'scheme', scheme: previewScheme });
        if (canvasWrap) {
            canvasWrap.setAttribute('data-device', currentDevice);
            canvasWrap.setAttribute('data-preview-scheme', previewScheme);
        }
        if (selected) {
            postToCanvas({
                type: 'select',
                kind: selected.kind,
                id: selected.widgetId || selected.columnId || selected.sectionId || ''
            });
        }
    }

    function postToCanvas(message) {
        message.__czParent = true;
        if (canvasFrame && canvasFrame.contentWindow) {
            try { canvasFrame.contentWindow.postMessage(message, window.location.origin); } catch (e) { /* iframe not ready */ }
        }
    }

    function applyInlineEdit(widgetId, path, value) {
        var loc = findWidgetLocation(widgetId);
        if (!loc) { return; }
        var before = snapshot();
        if (!state.editText(loc.widget.props, path, value)) { return; }
        markDirty();
        coalescedHistory('inline:' + widgetId + ':' + path, before);
        renderOutline();
        scheduleDraftSync();
    }

    function duplicateWidget(widgetId) {
        var loc = findWidgetLocation(widgetId);
        if (!loc || !canAddWidgetTo(loc.column)) { return; }
        mutate(function () {
            var copy = JSON.parse(JSON.stringify(loc.widget));
            copy.id = uid('w');
            loc.column.widgets.splice(loc.w + 1, 0, copy);
            selected = { kind: 'widget', sectionId: loc.section.id, columnId: loc.section.id + '-c' + loc.c, widgetId: copy.id };
        });
    }

    function deleteWidget(widgetId) {
        var loc = findWidgetLocation(widgetId);
        if (!loc) { return; }
        mutate(function () {
            loc.column.widgets.splice(loc.w, 1);
            selected = { kind: 'column', sectionId: loc.section.id, columnId: loc.section.id + '-c' + loc.c };
        });
    }

    function moveWidget(from, to) {
        var src = findWidgetLocation(from.widgetId);
        if (!src) { return; }
        var dest = findColumnLocation(to.sectionId, to.columnId);
        if (!dest) { return; }
        // Reordering inside one column never increases its widget count. A
        // cross-column move must be rejected before removing from the source.
        if (src.column !== dest.column && !canAddWidgetTo(dest.column)) { return; }
        mutate(function () {
            var moved = src.column.widgets.splice(src.w, 1)[0];
            var index = typeof to.index === 'number' ? to.index : dest.column.widgets.length;
            if (src.s === dest.s && src.c === dest.c && src.w < index) { index--; }
            index = Math.max(0, Math.min(index, dest.column.widgets.length));
            dest.column.widgets.splice(index, 0, moved);
            selected = { kind: 'widget', sectionId: to.sectionId, columnId: to.columnId, widgetId: moved.id };
        });
    }

    function addPaletteWidget(widgetType, to) {
        if (!WIDGET_LABELS[widgetType]) { return; }
        var dest = to ? findColumnLocation(to.sectionId, to.columnId) : null;
        var createdSection = null;
        if (!dest) {
            if (!doc.sections.length) {
                createdSection = newSection();
                dest = { section: createdSection, column: createdSection.columns[0], s: 0, c: 0 };
            } else {
                var section = doc.sections[doc.sections.length - 1];
                ensureColumns(section);
                dest = { section: section, column: section.columns[0], s: doc.sections.length - 1, c: 0 };
            }
        }
        if (!canAddWidgetTo(dest.column)) { return; }
        var widget = newWidget(widgetType);
        mutate(function () {
            if (createdSection) { doc.sections.push(createdSection); }
            var index = to && typeof to.index === 'number' ? to.index : dest.column.widgets.length;
            dest.column.widgets.splice(Math.max(0, Math.min(index, dest.column.widgets.length)), 0, widget);
            selected = { kind: 'widget', sectionId: dest.section.id, columnId: dest.section.id + '-c' + dest.c, widgetId: widget.id };
        });
    }

    function canAddSection() {
        if (doc.sections.length < MAX_PAGE_SECTIONS) { return true; }
        structureError('A homepage can contain at most ' + MAX_PAGE_SECTIONS + ' sections. Remove a section before adding another; your draft is still here.');
        return false;
    }

    function addSection() {
        if (!canAddSection()) { return; }
        mutate(function () {
            var section = newSection();
            doc.sections.push(section);
            selected = { kind: 'section', sectionId: section.id };
        });
    }

    function addPaletteWidgetNewSection(widgetType) {
        if (!WIDGET_LABELS[widgetType] || !canAddSection()) { return; }
        var widget = newWidget(widgetType);
        mutate(function () {
            var section = newSection();
            section.columns[0].widgets.push(widget);
            doc.sections.push(section);
            selected = { kind: 'widget', sectionId: section.id, columnId: section.id + '-c0', widgetId: widget.id };
        });
    }

    function insertSectionPreset(key) {
        var preset = sectionPresets[key];
        if (!preset || !preset.section || !canAddSection()) { return; }
        mutate(function () {
            var section = JSON.parse(JSON.stringify(preset.section));
            section.id = uid('sec');
            (section.columns || []).forEach(function (col) {
                (col.widgets || []).forEach(function (widget) { widget.id = uid('w'); });
            });
            normalizeSectionWidgets(section);
            var index = doc.sections.length;
            if (selected && selected.sectionId) {
                var found = findSection(selected.sectionId);
                if (found) { index = found.index + 1; }
            }
            doc.sections.splice(index, 0, section);
            selected = { kind: 'section', sectionId: section.id };
        });
        toast('Section added.');
    }

    function moveSection(fromId, toId, before) {
        var from = findSection(fromId);
        var to = findSection(toId);
        if (!from || !to || fromId === toId) { return; }
        mutate(function () {
            var moved = doc.sections.splice(from.index, 1)[0];
            var targetIndex = doc.sections.findIndex(function (s) { return s.id === toId; });
            if (targetIndex < 0) { doc.sections.push(moved); return; }
            doc.sections.splice(before ? targetIndex : targetIndex + 1, 0, moved);
            selected = { kind: 'section', sectionId: moved.id };
        });
    }

    function duplicateSection(sectionId) {
        var found = findSection(sectionId);
        if (!found || !canAddSection()) { return; }
        if (found.section.columns.some(function (column) { return columnWidgetCount(column) > MAX_WIDGETS_PER_COLUMN; })) {
            structureError('This section already has a column over the widget limit. Fix that column before duplicating; your draft is still here.');
            return;
        }
        mutate(function () {
            var copy = JSON.parse(JSON.stringify(found.section));
            copy.id = uid('sec');
            copy.columns.forEach(function (col) {
                col.widgets.forEach(function (w) { w.id = uid('w'); });
            });
            doc.sections.splice(found.index + 1, 0, copy);
            selected = { kind: 'section', sectionId: copy.id };
        });
    }

    function deleteSection(sectionId) {
        var found = findSection(sectionId);
        if (!found) { return; }
        mutate(function () {
            doc.sections.splice(found.index, 1);
            selected = null;
        });
    }

    function resizeColumn(sectionId, spans) {
        var found = findSection(sectionId);
        if (!found || !state.validSpans(spans, found.section.columns.length)) { return; }
        mutate(function () {
            spans.forEach(function (span, i) {
                found.section.columns[i].width = span;
            });
        });
    }

    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin) { return; }
        // Only the canvas iframe may talk to the builder.
        if (!canvasFrame || event.source !== canvasFrame.contentWindow) { return; }
        var data = event.data || {};
        if (data.__czCanvas !== true || typeof data.type !== 'string') { return; }

        // Inbound canvas payloads are validated before they touch the
        // document: ids and kinds must be plain identifier-ish strings.
        function saneId(value) {
            return typeof value === 'string' && /^[A-Za-z0-9_-]{1,64}$/.test(value);
        }

        switch (data.type) {
            case 'ready':
                canvasReady = true;
                // The (re)loaded canvas starts from the server-rendered
                // defaults; re-apply everything the parent decided.
                resendCanvasState();
                break;
            case 'select':
                if (data.kind === 'section' && saneId(data.id)) {
                    selected = { kind: 'section', sectionId: data.id };
                } else if (data.kind === 'column' && saneId(data.id) && saneId(data.sectionId)) {
                    selected = { kind: 'column', sectionId: data.sectionId, columnId: data.id };
                } else if (data.kind === 'widget' && saneId(data.id)) {
                    var wl = findWidgetLocation(data.id);
                    selected = {
                        kind: 'widget',
                        sectionId: saneId(data.sectionId) ? data.sectionId : (wl ? wl.section.id : ''),
                        columnId: saneId(data.columnId) ? data.columnId : (wl ? wl.section.id + '-c' + wl.c : ''),
                        widgetId: data.id
                    };
                } else { break; }
                renderOutline();
                renderInspector();
                break;
            case 'inline-edit':
                if (saneId(data.widgetId) && typeof data.path === 'string' && data.path.length <= 40 && typeof data.value === 'string' && data.value.length <= 4000) {
                    applyInlineEdit(data.widgetId, data.path, data.value);
                }
                break;
            case 'widget-duplicate':
                if (saneId(data.widgetId)) { duplicateWidget(data.widgetId); }
                break;
            case 'widget-delete':
                if (saneId(data.widgetId)) { deleteWidget(data.widgetId); }
                break;
            case 'widget-drop':
                if (data.from && data.to) { moveWidget(data.from, data.to); }
                break;
            case 'palette-drop':
                if (typeof data.widgetType === 'string' && WIDGET_LABELS[data.widgetType] && data.to) {
                    addPaletteWidget(data.widgetType, data.to);
                }
                break;
            case 'palette-drop-new-section':
                if (typeof data.widgetType === 'string' && WIDGET_LABELS[data.widgetType]) {
                    addPaletteWidgetNewSection(data.widgetType);
                }
                break;
            case 'widget-drop-new-section':
                if (data.from && data.from.widgetId && canAddSection()) {
                    var loc = findWidgetLocation(data.from.widgetId);
                    if (loc) {
                        mutate(function () {
                            var moved = loc.column.widgets.splice(loc.w, 1)[0];
                            var section = newSection();
                            section.columns[0].widgets.push(moved);
                            doc.sections.push(section);
                            selected = { kind: 'widget', sectionId: section.id, columnId: section.id + '-c0', widgetId: moved.id };
                        });
                    }
                }
                break;
            case 'section-move':
                var f = findSection(data.sectionId);
                if (!f || (data.direction !== 'up' && data.direction !== 'down')) { break; }
                var swapWith = data.direction === 'up' ? f.index - 1 : f.index + 1;
                if (swapWith < 0 || swapWith >= doc.sections.length) { break; }
                mutate(function () {
                    var tmp = doc.sections[f.index];
                    doc.sections[f.index] = doc.sections[swapWith];
                    doc.sections[swapWith] = tmp;
                });
                break;
            case 'section-duplicate':
                if (saneId(data.sectionId)) { duplicateSection(data.sectionId); }
                break;
            case 'section-delete':
                if (saneId(data.sectionId)) { deleteSection(data.sectionId); }
                break;
            case 'section-drop':
                if (saneId(data.fromId) && saneId(data.toId)) { moveSection(data.fromId, data.toId, data.before); }
                break;
            case 'column-resize':
                if (saneId(data.sectionId) && Array.isArray(data.spans)) { resizeColumn(data.sectionId, data.spans); }
                break;
            case 'add-section':
                addSection();
                break;
        }
    });

    /* ── canvas draft sync ─────────────────────────────────────────────── */

    function postJson(url, payload) {
        return fetch(url, {
            method: 'POST',
            body: JSON.stringify(payload),
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        }).then(function (response) {
            return response.text().then(function (text) {
                var data;
                try { data = JSON.parse(text); } catch (e) { data = null; }
                if (!record(data) || (response.ok && (data.success === false
                    || (Object.hasOwn(data, 'document') && !validDocument(data.document))))) {
                    return { ok: false, status: response.status, data: { message: 'Invalid server response.' } };
                }
                if (!data.message && !response.ok) { data.message = 'Server answered HTTP ' + response.status + '.'; }
                return { ok: response.ok, status: response.status, data: data };
            });
        });
    }

    function validPreviewUrl(url) {
        if (typeof url !== 'string' || !url.trim()) { return false; }
        try { return new URL(url, window.location.href).origin === window.location.origin; }
        catch (e) { return false; }
    }

    function syncDraft() {
        var payload = { document: doc };
        if (draftToken) { payload.token = draftToken; }
        return postJson(draftUrl, payload).then(function (res) {
            if (res.ok && validToken(res.data.token) && validPreviewUrl(res.data.url)) {
                draftToken = res.data.token;
                return res.data.url;
            }
            showError((res.data && res.data.message) || 'Could not update the preview draft.');
            return null;
        }).catch(function () { return null; });
    }

    function reloadCanvas() {
        if (!canvasFrame || !draftUrl) { return; }
        if (reloadTimer) { clearTimeout(reloadTimer); }
        reloadTimer = setTimeout(function () {
            syncDraft().then(function (url) {
                if (!url) { return; }
                // Preview tokens are reused for the editing session; a query
                // stamp makes each reload fetch the updated session document.
                var freshUrl = window.CZPageBuilderState && window.CZPageBuilderState.cacheBustUrl
                    ? window.CZPageBuilderState.cacheBustUrl(url, Date.now())
                    : url + (url.indexOf('?') === -1 ? '?' : '&') + '_cz_reload=' + Date.now();
                canvasFrame.src = freshUrl;
            });
        }, 250);
    }

    function scheduleReload() {
        if (reloadTimer) { clearTimeout(reloadTimer); }
        reloadTimer = setTimeout(reloadCanvas, 450);
    }

    // Style edits are applied live in the iframe, so only the stored draft
    // needs refreshing (no canvas reload, no scroll jump).
    function scheduleDraftSync() {
        if (draftTimer) { clearTimeout(draftTimer); }
        draftTimer = setTimeout(function () { syncDraft(); }, 1500);
    }

    /* ── toolbar / palette / device / preview ─────────────────────────── */

    root.querySelectorAll('[data-cz-panel]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var name = btn.getAttribute('data-cz-panel');
            root.querySelectorAll('[data-cz-panel]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
            root.querySelectorAll('[data-cz-panel-view]').forEach(function (view) {
                view.classList.toggle('is-active', view.getAttribute('data-cz-panel-view') === name);
            });
        });
    });

    root.querySelectorAll('[data-cz-add-section]').forEach(function (btn) {
        // The toolbar "Add section" button (not the in-canvas strip).
        if (btn.hasAttribute('data-cz-add-section-btn')) { return; }
        btn.addEventListener('click', addSection);
    });

    function addWidgetNearSelection(type) {
        if (!WIDGET_LABELS[type]) { return; }
        var createdSection = null;
        if (!doc.sections || doc.sections.length === 0) { createdSection = newSection(); }
        var sectionCount = doc.sections ? doc.sections.length : 0;
        var sIndex = createdSection ? 0 : (selected && typeof selected.sectionId === 'string'
            ? (findSection(selected.sectionId) || { index: sectionCount - 1 }).index
            : sectionCount - 1);
        var section = createdSection || doc.sections[sIndex];
        ensureColumns(section);
        var cIndex = selected && typeof selected.columnId === 'string'
            ? colIndexFromId(selected.columnId, section)
            : 0;
        if (!section.columns[cIndex]) { cIndex = 0; }
        if (!canAddWidgetTo(section.columns[cIndex])) { return; }
        var widget = newWidget(type);
        mutate(function () {
            if (createdSection) { doc.sections.push(createdSection); }
            section.columns[cIndex].widgets.push(widget);
            selected = { kind: 'widget', sectionId: section.id, columnId: section.id + '-c' + cIndex, widgetId: widget.id };
        });
    }

    /* ── Pointer-based palette drag into the canvas ─────────────────────
       Native HTML5 drag from a palette item into the canvas iframe is not
       reliable in Chromium (the drag source resolves to the text node and
       the custom dataTransfer payload is not readable at the iframe's drop),
       so the palette drives the drop with pointer events instead. The canvas
       is same-origin, so the drop target is resolved directly. */
    var paletteDrag = null;
    var suppressPaletteClick = false;

    function paletteDropIndex(col, localY) {
        var widgets = col.querySelectorAll(':scope > [data-cz-widget-id]');
        for (var i = 0; i < widgets.length; i++) {
            var rect = widgets[i].getBoundingClientRect();
            if (localY < rect.top + rect.height / 2) { return i; }
        }
        return widgets.length;
    }

    function addWidgetAt(type, sectionId, columnId, index) {
        var loc = findColumnLocation(sectionId, columnId);
        if (!loc || !WIDGET_LABELS[type] || !canAddWidgetTo(loc.column)) { return; }
        var widget = newWidget(type);
        mutate(function () {
            var at = Math.max(0, Math.min(typeof index === 'number' ? index : loc.column.widgets.length, loc.column.widgets.length));
            loc.column.widgets.splice(at, 0, widget);
            selected = { kind: 'widget', sectionId: sectionId, columnId: columnId, widgetId: widget.id };
        });
    }

    function dropPaletteAt(type, x, y) {
        if (!canvasFrame) { return; }
        var rect = canvasFrame.getBoundingClientRect();
        if (x < rect.left || x > rect.right || y < rect.top || y > rect.bottom) { return; }
        var frameDoc = canvasFrame.contentDocument;
        if (!frameDoc) { return; }
        var el = frameDoc.elementFromPoint(x - rect.left, y - rect.top);
        if (!el) { return; }
        var col = el.closest('[data-cz-col-id]');
        if (col) {
            var section = col.closest('[data-cz-section-id]');
            if (!section) { return; }
            addWidgetAt(type, section.getAttribute('data-cz-section-id'), col.getAttribute('data-cz-col-id'), paletteDropIndex(col, y - rect.top));
            return;
        }
        if (el.closest('[data-cz-add-section]')) { addPaletteWidgetNewSection(type); }
    }

    function beginPaletteDrag(event, type) {
        if (event.button !== 0) { return; }
        var startX = event.clientX;
        var startY = event.clientY;
        var state = { type: type, active: false, ghost: null, listeners: [] };
        paletteDrag = state;

        function move(x, y) {
            if (paletteDrag !== state) { return; }
            if (!state.active && Math.hypot(x - startX, y - startY) > 6) {
                state.active = true;
                state.ghost = document.createElement('div');
                state.ghost.className = 'cza-drag-ghost';
                state.ghost.textContent = WIDGET_LABELS[type] || type;
                document.body.appendChild(state.ghost);
                document.body.classList.add('cza-palette-dragging');
            }
            if (state.ghost) {
                state.ghost.style.left = (x + 12) + 'px';
                state.ghost.style.top = (y + 12) + 'px';
            }
        }

        function end(x, y) {
            if (paletteDrag !== state) { return; }
            paletteDrag = null;
            state.listeners.forEach(function (entry) { entry.doc.removeEventListener(entry.name, entry.handler, true); });
            if (state.ghost) { state.ghost.remove(); }
            document.body.classList.remove('cza-palette-dragging');
            if (!state.active) { return; }
            suppressPaletteClick = true;
            setTimeout(function () { suppressPaletteClick = false; }, 0);
            dropPaletteAt(type, x, y);
        }

        function listen(doc, offsetX, offsetY) {
            [['mousemove', move], ['mouseup', end]].forEach(function (pair) {
                var handler = function (e) { pair[1](e.clientX + offsetX, e.clientY + offsetY); };
                doc.addEventListener(pair[0], handler, true);
                state.listeners.push({ doc: doc, name: pair[0], handler: handler });
            });
        }

        listen(document, 0, 0);
        if (canvasFrame) {
            var frameRect = canvasFrame.getBoundingClientRect();
            var frameDoc = canvasFrame.contentDocument;
            if (frameDoc) { listen(frameDoc, frameRect.left, frameRect.top); }
        }
        event.preventDefault();
    }

    root.querySelectorAll('[data-cz-add-widget]').forEach(function (button) {
        var type = button.getAttribute('data-cz-add-widget');
        button.addEventListener('click', function () { if (!suppressPaletteClick) { addWidgetNearSelection(type); } });
        button.addEventListener('mousedown', function (event) { beginPaletteDrag(event, type); });
        // Palette items are role="button" divs (buttons cannot start a drag);
        // Enter/Space keep them keyboard-operable like a real button.
        button.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' && event.key !== ' ') { return; }
            event.preventDefault();
            addWidgetNearSelection(type);
        });

        // Palette drag into the canvas iframe. The canvas is a separate
        // document, where Chromium does not expose the custom dataTransfer
        // payload at drop time, so announce the drag over postMessage too.
        if (button.hasAttribute('draggable')) {
            button.addEventListener('dragstart', function (event) {
                event.dataTransfer.setData('application/x-cz-palette', type);
                event.dataTransfer.effectAllowed = 'copy';
                postToCanvas({ type: 'palette-drag', widgetType: type });
            });
            button.addEventListener('dragend', function () {
                postToCanvas({ type: 'palette-drag-end' });
            });
        }
    });

    root.querySelectorAll('[data-cz-section-preset]').forEach(function (button) {
        button.addEventListener('click', function () { insertSectionPreset(button.getAttribute('data-cz-section-preset')); });
    });

    // Full-page templates: Append adds their sections to the end of the
    // current page; Replace swaps the whole document (with confirmation and
    // an exact undo). Both operations regenerate every section and widget ID.
    function appendPageTemplate(key) {
        var template = pageTemplates[key];
        if (!template || !template.document) { return; }
        var nextDocument;
        try {
            nextDocument = window.CZPageTemplateOperations.append(doc, template.document, uid, MAX_PAGE_SECTIONS);
        } catch (error) {
            toast(error.message || 'Could not append the template.', 'error');
            return;
        }
        normalizeDocumentWidgets(nextDocument);
        flushCoalescedHistory();
        mutate(function () {
            doc = nextDocument;
            selected = null;
        });
        toast(template.label + ' sections appended.');
    }

    function replacePageTemplate(key) {
        var template = pageTemplates[key];
        if (!template || !template.document) { return; }
        var hasContent = doc.sections && doc.sections.length > 0;
        if (hasContent && !window.confirm('Replace the current homepage with “' + template.label + '”? You can undo this.')) { return; }
        var nextDocument;
        try {
            nextDocument = window.CZPageTemplateOperations.replace(doc, template.document, uid, MAX_PAGE_SECTIONS);
        } catch (error) {
            toast(error.message || 'Could not load the template.', 'error');
            return;
        }
        normalizeDocumentWidgets(nextDocument);
        flushCoalescedHistory();
        mutate(function () {
            doc = nextDocument;
            selected = null;
        });
        toast(template.label + ' template loaded.');
    }

    root.querySelectorAll('[data-cz-page-template]').forEach(function (button) {
        button.addEventListener('click', function () { replacePageTemplate(button.getAttribute('data-cz-page-template')); });
    });
    root.querySelectorAll('[data-cz-page-template-append]').forEach(function (button) {
        button.addEventListener('click', function (e) {
            e.stopPropagation();
            appendPageTemplate(button.getAttribute('data-cz-page-template-append'));
        });
    });

    // History popover: saved-page snapshots from the revisions endpoint.
    var historyPopover = root.querySelector('[data-cz-history]');
    var revisionPreview = root.querySelector('[data-cz-revision-preview]');
    var revisionPreviewFrame = revisionPreview && revisionPreview.querySelector('[data-cz-revision-preview-frame]');
    var revisionPreviewClose = revisionPreview && revisionPreview.querySelector('[data-cz-revision-preview-close]');
    var revisionPreviewReturnFocus = null;

    function closeRevisionPreview() {
        if (!revisionPreview) { return; }
        revisionPreview.hidden = true;
        if (revisionPreviewFrame) { revisionPreviewFrame.src = 'about:blank'; }
        if (revisionPreviewReturnFocus && typeof revisionPreviewReturnFocus.focus === 'function') {
            revisionPreviewReturnFocus.focus();
        }
        revisionPreviewReturnFocus = null;
    }

    if (revisionPreviewClose) { revisionPreviewClose.addEventListener('click', closeRevisionPreview); }
    if (revisionPreview) { revisionPreview.setAttribute('data-preview-scheme', previewScheme); }
    if (revisionPreview) {
        revisionPreview.addEventListener('click', function (event) {
            if (event.target === revisionPreview) { closeRevisionPreview(); }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !revisionPreview.hidden) { closeRevisionPreview(); }
        });
    }

    function openRevisionPreview(item, trigger) {
        if (!revisionPreview || !revisionPreviewFrame) { return; }
        var template = root.getAttribute('data-preview-revision-url') || '';
        if (!template) { toast('Revision preview is unavailable.', 'error'); return; }
        postJson(template.replace('__ID__', item.id), {}).then(function (res) {
            if (!res.ok || !validPreviewUrl(res.data.url)) {
                toast((res.data && res.data.message) || 'Could not preview that revision.', 'error');
                return;
            }
            revisionPreviewReturnFocus = trigger;
            revisionPreview.hidden = false;
            revisionPreviewFrame.setAttribute('data-preview-scheme', previewScheme);
            revisionPreviewFrame.src = res.data.url;
            if (revisionPreviewClose) { revisionPreviewClose.focus(); }
        }).catch(function () { toast('Could not preview that revision.', 'error'); });
    }

    // Revision previews render the same website template in read-only mode,
    // without page-canvas.js. Re-send the selected scheme as soon as those
    // frames load (and again whenever the read-only preview reports ready).
    function sendRevisionPreviewScheme() {
        if (!revisionPreview || revisionPreview.hidden || !revisionPreviewFrame || !revisionPreviewFrame.contentWindow) { return; }
        try {
            revisionPreviewFrame.contentWindow.postMessage(
                { __czParent: true, type: 'scheme', scheme: previewScheme },
                window.location.origin
            );
        } catch (e) { /* preview frame not ready */ }
    }
    var revisionPreviewMessageHandler = function (event) {
        if (!revisionPreviewFrame || event.origin !== window.location.origin) { return; }
        if (event.source !== revisionPreviewFrame.contentWindow) { return; }
        var data = event.data || {};
        if (data.__czPreview !== true || data.type !== 'ready') { return; }
        sendRevisionPreviewScheme();
    };
    window.addEventListener('message', revisionPreviewMessageHandler);
    if (revisionPreviewFrame) {
        revisionPreviewFrame.addEventListener('load', sendRevisionPreviewScheme);
    }

    function refreshHistory() {
        if (!historyPopover) { return; }
        var list = historyPopover.querySelector('[data-cz-history-list]');
        var revisionsUrl = root.getAttribute('data-revisions-url') || '';
        fetch(revisionsUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var items = data && Array.isArray(data.items) ? data.items.filter(record) : [];
                list.innerHTML = '';
                if (!items.length) {
                    list.innerHTML = '<p class="cza-hint">No saved revisions yet. Each Save keeps the previous page here.</p>';
                    return;
                }
                items.forEach(function (item) {
                    var row = document.createElement('div');
                    row.className = 'cza-history__row';
                    var meta = document.createElement('div');
                    meta.className = 'cza-history__meta';
                    var when = item.at ? new Date(item.at) : null;
                    meta.innerHTML = '<strong>' + escapeHtml(item.label) + '</strong><span>' + (when ? when.toLocaleString() : '') + '</span>';
                    var preview = document.createElement('button');
                    preview.type = 'button'; preview.className = 'cza-btn cza-btn--ghost cza-btn--sm'; preview.textContent = 'Preview';
                    preview.setAttribute('aria-label', 'Preview revision ' + (when ? when.toLocaleString() : item.label));
                    preview.disabled = root.getAttribute('data-theme-active') === '0';
                    if (preview.disabled) { preview.title = 'Activate the Cloudzy theme to preview revisions.'; }
                    preview.addEventListener('click', function () { openRevisionPreview(item, preview); });
                    var restore = document.createElement('button');
                    restore.type = 'button'; restore.className = 'cza-btn cza-btn--sm'; restore.textContent = 'Restore';
                    restore.addEventListener('click', function () {
                        var confirmRestore = function () {
                            return window.confirm('Discard unsaved editor changes and restore this revision? Your unpublished draft changes will be lost.');
                        };
                        var canRestore = window.CZPageBuilderState
                            ? window.CZPageBuilderState.confirmDirtyAction(isDirty(), confirmRestore)
                            : (!isDirty() || confirmRestore());
                        if (!canRestore) { return; }
                        postJson(root.getAttribute('data-restore-url').replace('__ID__', item.id), {}).then(function (res) {
                            if (!res.ok || !res.data.document) { toast('Could not restore that revision.', 'error'); return; }
                            doc = res.data.document;
                            savedJson = snapshot();
                            var previousJson = res.data.previousDocument
                                ? serializeDocument(res.data.previousDocument)
                                : savedJson;
                            var restoreHistory = window.CZPageBuilderState
                                ? window.CZPageBuilderState.revisionHistory(previousJson, savedJson)
                                : (previousJson === savedJson
                                    ? { entries: [savedJson], index: 0 }
                                    : { entries: [previousJson, savedJson], index: 1 });
                            history = restoreHistory.entries;
                            historyIndex = restoreHistory.index;
                            selected = null;
                            renderAll(); markDirty(); reloadCanvas();
                            toast('Revision restored.');
                            refreshHistory();
                        });
                    });
                    var del = document.createElement('button');
                    del.type = 'button'; del.className = 'cza-btn cza-btn--ghost cza-btn--sm'; del.textContent = '✕'; del.title = 'Delete revision';
                    del.setAttribute('aria-label', 'Delete revision ' + (when ? when.toLocaleString() : item.label));
                    del.addEventListener('click', function () {
                        if (!window.confirm('Delete this saved revision? This cannot be undone.')) { return; }
                        postJson(root.getAttribute('data-delete-revision-url').replace('__ID__', item.id), {}).then(function (res) {
                            if (!res.ok) { toast((res.data && res.data.message) || 'Could not delete that revision.', 'error'); return; }
                            refreshHistory();
                        }).catch(function () { toast('Could not delete that revision.', 'error'); });
                    });
                    row.appendChild(meta); row.appendChild(preview); row.appendChild(restore); row.appendChild(del);
                    list.appendChild(row);
                });
            })
            .catch(function () { list.innerHTML = '<p class="cza-hint">Could not load saved revisions.</p>'; });
    }
    if (historyPopover) {
        historyPopover.addEventListener('toggle', function () { if (historyPopover.open) { refreshHistory(); } });
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    var saveBtn = root.querySelector('[data-cz-save]');
    var saveInFlight = false;
    // A save snapshot marker: which document the in-flight save carries.
    // A late response from an older save must never clobber a document the
    // admin edited while the request was in the air (or a second save they
    // fired meanwhile) — that was the "canvas reverts my edit" race.
    var saveSeq = 0;
    function saveDocument() {
        if (!saveBtn || saveInFlight) { return; }
        flushCoalescedHistory();
        saveInFlight = true;
        saveBtn.disabled = true;
        var seq = ++saveSeq;
        var sentJson = snapshot();
        var sentDocument = JSON.parse(JSON.stringify(doc));
        showError(''); setStatus('Saving…');
        postJson(saveUrl, { document: sentDocument }).then(function (res) {
            saveInFlight = false;
            saveBtn.disabled = false;
            // A stale response (a newer save was fired meanwhile): its
            // "success" flash would lie and its document would revert edits.
            if (seq !== saveSeq) { return; }
            if (!res.ok || !res.data.document) {
                var msg = 'Could not save homepage.';
                if (res.data && res.data.message) { msg = res.data.message; }
                if (res.data && res.data.errors) {
                    var first = Object.values(res.data.errors)[0];
                    if (Array.isArray(first) && first[0]) { msg = first[0]; }
                }
                showError(msg); setStatus('Save failed.'); toast(msg, 'error');
                return;
            }
            // Record only the state this request actually published. If edits
            // happened while it was in flight, they remain dirty and are not
            // overwritten by the older server response.
            var reconciliation = window.CZPageBuilderState
                ? window.CZPageBuilderState.reconcileSave(doc, sentJson, res.data.document, serializeDocument)
                : (snapshot() === sentJson
                    ? { document: res.data.document || doc, savedJson: serializeDocument(res.data.document || doc) }
                    : { document: doc, savedJson: sentJson });
            doc = reconciliation.document;
            savedJson = reconciliation.savedJson;
            var banner = root.querySelector('[data-cz-seed-banner], [data-cz-repair-banner], [data-cz-library-draft-banner]');
            if (banner) { banner.remove(); }
            showError('');
            markDirty();
            renderAll();
            toast('Homepage saved.');
        }).catch(function () {
            saveInFlight = false;
            saveBtn.disabled = false;
            if (seq !== saveSeq) { return; }
            showError('Could not save homepage.'); setStatus('Save failed.'); toast('Could not save homepage.', 'error');
        });
    }
    if (saveBtn) { saveBtn.addEventListener('click', saveDocument); }

    var resetBtn = root.querySelector('[data-cz-reset]');
    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            var confirmMsg = resetBtn.getAttribute('data-cz-confirm');
            if (confirmMsg && !window.confirm(confirmMsg)) { return; }
            postJson(resetUrl, {}).then(function (res) {
                if (!res.ok || !res.data.document) { showError('Could not reset homepage.'); return; }
                doc = res.data.document;
                savedJson = snapshot();
                selected = null;
                history = [snapshot()]; historyIndex = 0;
                renderAll(); markDirty(); reloadCanvas();
                setStatus('Using PNLCS homepage sections.'); showError('');
                toast('Reset to PNLCS homepage sections.');
            });
        });
    }

    var seedBtn = root.querySelector('[data-cz-seed]');
    if (seedBtn) {
        seedBtn.addEventListener('click', function () {
            postJson(seedUrl, {}).then(function (res) {
                if (!res.ok || !res.data.document) { showError('Could not seed from PNLCS sections.'); return; }
                mutate(function () { doc = res.data.document; selected = null; });
                setStatus('Draft seeded — Save to publish.'); showError('');
                toast('Seeded from PNLCS homepage sections.');
            });
        });
    }

    var undoBtn = root.querySelector('[data-cz-undo]');
    var redoBtn = root.querySelector('[data-cz-redo]');
    if (undoBtn) { undoBtn.addEventListener('click', undo); }
    if (redoBtn) { redoBtn.addEventListener('click', redo); }

    var inspectorClose = root.querySelector('[data-cz-inspector-close]');
    if (inspectorClose) { inspectorClose.addEventListener('click', clearSelection); }
    root.querySelectorAll('[data-cz-inspector-tab]').forEach(function (btn) {
        btn.addEventListener('click', function () { setInspectorTab(btn.getAttribute('data-cz-inspector-tab')); });
    });

    function deleteSelection() {
        if (!selected) { return; }
        if (selected.kind === 'widget' && selected.widgetId) { deleteWidget(selected.widgetId); }
        else if (selected.kind === 'section' && selected.sectionId) { deleteSection(selected.sectionId); }
    }

    function duplicateSelection() {
        if (!selected) { return; }
        if (selected.kind === 'widget' && selected.widgetId) { duplicateWidget(selected.widgetId); }
        else if (selected.kind === 'section' && selected.sectionId) { duplicateSection(selected.sectionId); }
    }

    document.addEventListener('keydown', function (event) {
        var tag = (event.target && event.target.tagName) || '';
        var typing = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (event.target && event.target.isContentEditable);
        var mod = event.ctrlKey || event.metaKey;
        if (mod && event.key.toLowerCase() === 's') {
            event.preventDefault(); saveDocument(); return;
        }
        if (typing) { return; }
        if (mod && event.key.toLowerCase() === 'z') {
            event.preventDefault();
            if (event.shiftKey) { redo(); } else { undo(); }
        } else if (mod && event.key.toLowerCase() === 'y') {
            event.preventDefault(); redo();
        } else if (mod && event.key.toLowerCase() === 'd') {
            event.preventDefault(); duplicateSelection();
        } else if (event.key === 'Delete' || event.key === 'Backspace') {
            if (selected) { event.preventDefault(); deleteSelection(); }
        } else if (event.key === 'Escape') {
            clearSelection();
        }
    });

    var deviceButtons = root.querySelectorAll('[data-cz-device-toggle] [data-cz-device]');
    function setDevice(device) {
        if (device !== 'desktop' && device !== 'tablet' && device !== 'mobile') { return; }
        currentDevice = device;
        deviceButtons.forEach(function (b) {
            var active = b.getAttribute('data-cz-device') === device;
            b.classList.toggle('is-active', active);
            b.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        if (canvasWrap) { canvasWrap.setAttribute('data-device', device); }
        postToCanvas({ type: 'device', device: device });
    }
    deviceButtons.forEach(function (btn) {
        btn.addEventListener('click', function () { setDevice(btn.getAttribute('data-cz-device')); });
    });

    if (previewScheme === 'dark') { root.classList.add('is-dark-preview'); }
    var schemeButtons = root.querySelectorAll('[data-cz-scheme-toggle] [data-scheme]');
    function setPreviewScheme(scheme, opts) {
        if (scheme !== 'light' && scheme !== 'dark') { return; }
        previewScheme = scheme;
        if (!(opts && opts.restore)) { persistPreviewScheme(scheme); }
        schemeButtons.forEach(function (b) {
            var active = b.getAttribute('data-scheme') === scheme;
            b.classList.toggle('is-active', active);
            b.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        root.classList.toggle('is-dark-preview', scheme === 'dark');
        if (canvasWrap) { canvasWrap.setAttribute('data-preview-scheme', scheme); }
        if (revisionPreview) { revisionPreview.setAttribute('data-preview-scheme', scheme); }
        if (!(opts && opts.restore)) { postToCanvas({ type: 'scheme', scheme: scheme }); }
        // Revision previews render read-only outside the main canvas and do
        // not run page-canvas.js; forward the scheme to the open preview too.
        if (!(opts && opts.restore)) { sendRevisionPreviewScheme(); }
    }
    schemeButtons.forEach(function (btn) {
        btn.addEventListener('click', function () { setPreviewScheme(btn.getAttribute('data-scheme')); });
    });
    // Restore only the toolbar/stored preference at boot; postToCanvas is not
    // ready before the canvas announces ready. Never marks the document dirty.
    setPreviewScheme(previewScheme, { restore: true });

    root.querySelectorAll('[data-cz-preview-toggle] [data-cz-view]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var view = btn.getAttribute('data-cz-view');
            previewMode = view === 'preview';
            root.querySelectorAll('[data-cz-preview-toggle] [data-cz-view]').forEach(function (b) {
                var active = b === btn;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            root.classList.toggle('is-preview', previewMode);
            postToCanvas({ type: 'preview', on: previewMode });
        });
    });

    window.addEventListener('beforeunload', function (event) {
        if (isDirty()) { event.preventDefault(); event.returnValue = ''; }
    });

    /* ── boot ──────────────────────────────────────────────────────────── */

    function renderAll() {
        renderOutline();
        renderInspector();
        updateUndoButtons();
    }

    renderAll();
    markDirty();
    setInspectorTab('content');

    // Create the first draft and load the canvas.
    if (canvasFrame && draftUrl) {
        syncDraft().then(function (url) {
            if (url) { canvasFrame.src = url; }
        });
    }

    // Autosave the draft every 60s if there are unsaved structural changes
    // (drafts are session preview state, not the published page).
    setInterval(function () {
        if (isDirty() && draftToken) { syncDraft(); }
    }, 60000);
})();
