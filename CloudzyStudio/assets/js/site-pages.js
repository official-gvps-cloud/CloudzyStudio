/*
 * Cloudzy Studio — Pages editor (individual public pages).
 *
 * Renders a structured section/column/widget editor from the state the
 * admin screen embeds as JSON, driven by the same widget registry the
 * Website builder uses (passed through Support/Widgets::forBuilder()).
 * Everything the admin types stays in a local model; structural changes
 * re-render; Save posts one JSON payload that Support/Page::sanitize
 * re-validates field by field on the server.
 *
 * Scope notes:
 *  - This editor deliberately does not reuse or load the Website builder
 *    scripts; the two screens stay independent.
 *  - Per-element style overrides (the builder's Advanced panel) are not
 *    offered here; Page::sanitize keeps any stored ones intact but this
 *    UI does not expose them.
 *  - Preview POSTs the unsaved payload to a no-store admin route, so no
 *    draft token or shareable preview URL exists.
 */
(function () {
    'use strict';

    function parseJsonScript(selector) {
        var node = document.querySelector(selector);
        if (!node) { return null; }
        try { return JSON.parse(node.textContent || 'null'); } catch (e) { return null; }
    }

    function init() {
        var root = document.querySelector('[data-sp-editor]');
        if (!root) { return; }

        var state = parseJsonScript('script[data-sp-state]') || { title: '', description: '', document: { sections: [] } };
        var registry = parseJsonScript('script[data-sp-registry]') || {};
        var defaults = parseJsonScript('script[data-sp-defaults]') || {};
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var urls = {
            save: root.getAttribute('data-sp-save-url') || '',
            reset: root.getAttribute('data-sp-reset-url') || '',
            preview: root.getAttribute('data-sp-preview-url') || '',
            import: root.getAttribute('data-sp-import-url') || '',
            revisions: root.getAttribute('data-sp-revisions-url') || '',
            restore: root.getAttribute('data-sp-restore-url') || '',
            remove: root.getAttribute('data-sp-delete-url') || '',
            public: root.getAttribute('data-sp-public-url') || ''
        };
        var statusEl = root.querySelector('[data-sp-status]');
        var sectionsEl = root.querySelector('[data-sp-sections]');
        var historyEl = root.querySelector('[data-sp-history]');
        var historyListEl = root.querySelector('[data-sp-history-list]');
        var dirty = false;
        // In-flight save tracking, mirroring the Website builder's
        // page-builder.js saveDocument: a disabled Save while the request is
        // in the air, a sequence guard so a late response from an older save
        // cannot clobber edits made meanwhile, and a serialized snapshot to
        // compare against so edits during flight keep the editor dirty.
        var saveInFlight = false;
        var saveSeq = 0;

        var LAYOUT_COLUMNS = { full: 1, half: 2, thirds: 3, quarters: 4 };
        var LAYOUT_SPANS = { full: [12], half: [6, 6], thirds: [4, 4, 4], quarters: [3, 3, 3, 3] };
        var MAX_SECTIONS = 40;
        var MAX_WIDGETS_PER_COLUMN = 20;
        var BACKGROUNDS = [['default', 'Theme default'], ['tinted', 'Tinted'], ['dark', 'Dark'], ['primary', 'Primary'], ['custom', 'Custom colour…']];
        var PADDINGS = [['none', 'None'], ['sm', 'Small'], ['md', 'Medium'], ['lg', 'Large'], ['xl', 'Extra large']];

        /* ── tiny DOM helpers ─────────────────────────────────────────── */

        function el(tag, attrs, children) {
            var node = document.createElement(tag);
            if (attrs) {
                Object.keys(attrs).forEach(function (key) {
                    var value = attrs[key];
                    if (value === null || value === undefined) { return; }
                    if (key === 'text') { node.textContent = value; }
                    else if (key === 'class') { node.className = value; }
                    else if (key.slice(0, 2) === 'on') { node.addEventListener(key.slice(2), value); }
                    else { node.setAttribute(key, value); }
                });
            }
            (children || []).forEach(function (child) { if (child) { node.appendChild(child); } });
            return node;
        }

        function field(labelText, control, hint) {
            var wrap = el('label', { class: 'czsp-field' }, [el('span', { text: labelText }), control]);
            if (hint) { wrap.appendChild(el('span', { class: 'czsp-field-hint', text: hint })); }
            return wrap;
        }

        function markDirty() {
            dirty = true;
            showStatus('', '');
        }

        function showStatus(message, kind) {
            if (!statusEl) { return; }
            if (!message) { statusEl.hidden = true; statusEl.textContent = ''; statusEl.className = 'czsp-status'; return; }
            statusEl.hidden = false;
            statusEl.className = 'czsp-status czsp-status--' + (kind || 'info');
            statusEl.textContent = message;
        }

        function humanize(key) {
            return String(key).replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
        }

        function autoId() {
            var bytes = new Uint8Array(6);
            (window.crypto || { getRandomValues: function (a) { for (var i = 0; i < a.length; i++) { a[i] = Math.floor(Math.random() * 256); } return a; } }).getRandomValues(bytes);
            return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
        }

        /* ── model ────────────────────────────────────────────────────── */

        function sections() {
            if (!Array.isArray(state.document.sections)) { state.document.sections = []; }
            return state.document.sections;
        }

        function columnWidgets(column) {
            return column && Array.isArray(column.widgets) ? column.widgets : [];
        }

        function mergedWidgetCount(columns, firstIndex) {
            return columns.slice(firstIndex).reduce(function (count, column) {
                return count + columnWidgets(column).length;
            }, 0);
        }

        function sectionColumns(section) {
            var count = LAYOUT_COLUMNS[section.layout] || 1;
            var spans = LAYOUT_SPANS[section.layout] || [12];
            if (!Array.isArray(section.columns)) { section.columns = []; }
            while (section.columns.length < count) {
                var nextIndex = section.columns.length;
                section.columns.push({ width: spans[nextIndex] || 12, widgets: [] });
            }
            if (section.columns.length > count) {
                var mergeCount = mergedWidgetCount(section.columns, count - 1);
                if (mergeCount > MAX_WIDGETS_PER_COLUMN) {
                    // Keep every column visible so an invalid imported draft is
                    // still recoverable; never merge content that the server
                    // would otherwise truncate to the 20-widget storage cap.
                    showStatus('This layout would put more than ' + MAX_WIDGETS_PER_COLUMN + ' widgets in one column. Change the layout or move widgets first; your draft is still here.', 'error');
                } else {
                    var overflow = section.columns.splice(count);
                    var last = section.columns[count - 1];
                    if (!last) {
                        last = { width: spans[count - 1] || 12, widgets: [] };
                        section.columns.push(last);
                    }
                    if (!Array.isArray(last.widgets)) { last.widgets = []; }
                    overflow.forEach(function (column) {
                        columnWidgets(column).forEach(function (widget) { last.widgets.push(widget); });
                    });
                }
            }
            section.columns.forEach(function (column, index) {
                if (!Array.isArray(column.widgets)) { column.widgets = []; }
                if (column.width === undefined || column.width === null || column.width === '') {
                    column.width = spans[index] || 1;
                }
            });
            return section.columns;
        }

        function canAddWidgetTo(column) {
            if (columnWidgets(column).length < MAX_WIDGETS_PER_COLUMN) { return true; }
            showStatus('A column can contain at most ' + MAX_WIDGETS_PER_COLUMN + ' widgets. Move or remove a widget before adding another; your draft is still here.', 'error');
            return false;
        }

        function canAddSection() {
            if (sections().length < MAX_SECTIONS) { return true; }
            showStatus('A page can contain at most ' + MAX_SECTIONS + ' sections. Remove a section before adding another; your draft is still here.', 'error');
            return false;
        }

        function setSectionLayout(section, nextLayout, control) {
            if (!Object.prototype.hasOwnProperty.call(LAYOUT_COLUMNS, nextLayout) || nextLayout === section.layout) { return; }
            var count = LAYOUT_COLUMNS[nextLayout];
            var columns = Array.isArray(section.columns) ? section.columns : [];
            if (count < columns.length) {
                var mergeCount = mergedWidgetCount(columns, count - 1);
                if (mergeCount > MAX_WIDGETS_PER_COLUMN) {
                    if (control) { control.value = section.layout; }
                    showStatus('Changing this layout would put ' + mergeCount + ' widgets in one column. Move or remove widgets first; the layout and draft are unchanged.', 'error');
                    return;
                }
            }

            section.layout = nextLayout;
            var normalizedColumns = sectionColumns(section);
            var spans = LAYOUT_SPANS[nextLayout];
            normalizedColumns.slice(0, count).forEach(function (column, index) {
                column.width = spans[index];
            });
            markDirty();
            renderAll();
        }

        function newSection() {
            var section = { layout: 'full', padding: 'lg', background: 'default', columns: [] };
            sectionColumns(section);
            return section;
        }

        function newWidget(type) {
            var props = {};
            var template = defaults[type];
            if (template && typeof template === 'object') {
                Object.keys(template).forEach(function (key) {
                    var value = template[key];
                    props[key] = (value && typeof value === 'object') ? JSON.parse(JSON.stringify(value)) : value;
                });
            }
            var widget = { id: 'w-' + autoId(), type: type, props: props };
            var def = registry[type];
            if (def && Array.isArray(def.fields)) {
                def.fields.forEach(function (f) {
                    if (props[f.key] === undefined) { props[f.key] = ''; }
                });
            }
            return widget;
        }

        /* ── rendering ────────────────────────────────────────────────── */

        function renderAll() {
            if (!sectionsEl) { return; }
            sectionsEl.textContent = '';
            var list = sections();
            if (list.length === 0) {
                sectionsEl.appendChild(el('p', { class: 'czsp-empty', text: 'No sections yet. Add a section, then add widgets to its columns. Use the arrows to order everything; Preview shows the public page before you save.' }));
                return;
            }
            list.forEach(function (section, index) {
                sectionsEl.appendChild(renderSection(section, index));
            });
        }

        function selectControl(options, value, attrs) {
            var select = el('select', attrs || {});
            options.forEach(function (option) {
                var opt = el('option', { value: option[0], text: option[1] });
                if (String(option[0]) === String(value)) { opt.selected = true; }
                select.appendChild(opt);
            });
            return select;
        }

        function renderSection(section, index) {
            var columns = sectionColumns(section);
            var wrap = el('div', { class: 'czsp-section', 'data-sp-section': '' });

            var bar = el('div', { class: 'czsp-section-bar' });
            bar.appendChild(el('span', { class: 'czsp-section-label', text: 'Section ' + (index + 1) }));
            var layout = selectControl([['full', 'Full width'], ['half', '2 columns'], ['thirds', '3 columns'], ['quarters', '4 columns']], section.layout);
            layout.setAttribute('data-sp-section-layout', '');
            layout.addEventListener('change', function () { setSectionLayout(section, layout.value, layout); });
            bar.appendChild(field('Layout', layout));

            var padding = selectControl(PADDINGS, section.padding || 'lg');
            padding.setAttribute('data-sp-section-padding', '');
            padding.addEventListener('change', function () { markDirty(); section.padding = padding.value; });
            bar.appendChild(field('Padding', padding));

            var backgroundValue = (section.background || 'default');
            var isCustom = backgroundValue.indexOf('#') === 0;
            var background = selectControl(BACKGROUNDS, isCustom ? 'custom' : backgroundValue);
            background.setAttribute('data-sp-section-background', '');
            var color = el('input', { type: 'color', value: isCustom ? backgroundValue : '#2062c4', 'aria-label': 'Custom section colour' });
            color.style.display = isCustom ? '' : 'none';
            color.addEventListener('input', function () { markDirty(); if (background.value === 'custom') { section.background = color.value; } });
            background.addEventListener('change', function () {
                markDirty();
                section.background = background.value === 'custom' ? color.value : background.value;
                color.style.display = background.value === 'custom' ? '' : 'none';
            });
            var bgField = field('Background', background);
            bgField.appendChild(color);
            bar.appendChild(bgField);

            var move = el('div', { class: 'czsp-section-actions' });
            move.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--ghost cza-btn--sm', text: '↑', title: 'Move up', 'aria-label': 'Move section up', onclick: function () { moveSection(index, -1); } }));
            move.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--ghost cza-btn--sm', text: '↓', title: 'Move down', 'aria-label': 'Move section down', onclick: function () { moveSection(index, 1); } }));
            move.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--ghost cza-btn--sm', text: '⧉', title: 'Duplicate section', 'aria-label': 'Duplicate section', onclick: function () { duplicateSection(index); } }));
            move.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--danger cza-btn--sm', text: '✕', title: 'Delete section', 'aria-label': 'Delete section', onclick: function () {
                if (window.confirm('Delete section ' + (index + 1) + ' and all of its widgets?')) { sections().splice(index, 1); markDirty(); renderAll(); }
            } }));
            bar.appendChild(move);
            wrap.appendChild(bar);

            var cols = el('div', { class: 'czsp-columns' });
            columns.forEach(function (column, colIndex) {
                cols.appendChild(renderColumn(section, index, column, colIndex, columns.length));
            });
            wrap.appendChild(cols);
            return wrap;
        }

        function renderColumn(section, sectionIndex, column, colIndex, columnCount) {
            var wrap = el('div', { class: 'czsp-column', 'data-sp-column': '' });
            wrap.appendChild(el('div', { class: 'czsp-column-label', text: 'Column ' + (colIndex + 1) + ' of ' + columnCount }));
            var list = el('div', { class: 'czsp-widgets' });
            column.widgets.forEach(function (widget, widgetIndex) {
                list.appendChild(renderWidget(widget, sectionIndex, colIndex, widgetIndex));
            });
            if (column.widgets.length === 0) {
                list.appendChild(el('p', { class: 'czsp-empty', text: 'No widgets in this column yet.' }));
            }
            wrap.appendChild(list);
            wrap.appendChild(el('button', {
                type: 'button', class: 'cza-btn cza-btn--ghost cza-btn--sm czsp-column-add', text: '+ Add widget here',
                onclick: function () { addWidgetTo(column); }
            }));
            return wrap;
        }

        function widgetHeader(widget, sectionIndex, colIndex, widgetIndex) {
            var def = registry[widget.type] || {};
            var header = el('div', { class: 'czsp-widget-bar' });
            header.appendChild(el('span', { class: 'czsp-widget-label', text: (def.icon ? '' : '') + (def.label || widget.type) }));
            header.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--ghost cza-btn--sm', text: '↑', title: 'Move widget up', onclick: function () { moveWidget(sectionIndex, colIndex, widgetIndex, -1); } }));
            header.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--ghost cza-btn--sm', text: '↓', title: 'Move widget down', onclick: function () { moveWidget(sectionIndex, colIndex, widgetIndex, 1); } }));
            header.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--ghost cza-btn--sm', text: '⧉', title: 'Duplicate widget', onclick: function () { duplicateWidget(sectionIndex, colIndex, widgetIndex); } }));
            header.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--danger cza-btn--sm', text: '✕', title: 'Delete widget', onclick: function () {
                if (window.confirm('Delete this ' + (def.label || widget.type) + ' widget?')) {
                    sections()[sectionIndex].columns[colIndex].widgets.splice(widgetIndex, 1);
                    markDirty(); renderAll();
                }
            } }));
            return header;
        }

        function renderWidget(widget, sectionIndex, colIndex, widgetIndex) {
            var def = registry[widget.type];
            var wrap = el('div', { class: 'czsp-widget', 'data-sp-widget': '', 'data-sp-type': widget.type, 'data-sp-id': widget.id || '' });
            if (!def) {
                wrap.appendChild(widgetHeader(widget, sectionIndex, colIndex, widgetIndex));
                wrap.appendChild(el('p', { class: 'czsp-empty', text: 'Unknown widget type; it will be dropped on save.' }));
                return wrap;
            }
            wrap.appendChild(widgetHeader(widget, sectionIndex, colIndex, widgetIndex));
            var body = el('div', { class: 'czsp-widget-body' });

            if (Array.isArray(def.variants) && def.variants.length > 0) {
                body.appendChild(field('Style variant', bindProp(widget, 'variant', selectControl(
                    def.variants.map(function (v) { return [v, humanize(v)]; }),
                    widget.props && widget.props.variant
                ))));
            }

            (def.fields || []).forEach(function (f) {
                body.appendChild(renderField(widget, f));
            });

            if (def.items && Array.isArray(def.items.keys)) {
                body.appendChild(renderItems(widget, def.items));
            }
            wrap.appendChild(body);
            return wrap;
        }

        function renderField(widget, f) {
            var value = widget.props && widget.props[f.key] !== undefined ? String(widget.props[f.key]) : '';
            var control;
            if (f.type === 'select') {
                control = selectControl(f.options || [], value || (f.default || ''));
            } else if (f.type === 'textarea' || f.type === 'html') {
                control = el('textarea', { rows: f.type === 'html' ? Math.max(8, f.rows || 8) : (f.rows || 4), maxlength: f.max || '' });
                control.value = value;
            } else {
                control = el('input', { type: 'text', maxlength: f.max || '' });
                control.value = value;
            }
            control.setAttribute('data-sp-prop', f.key);
            control.addEventListener('input', function () { markDirty(); if (!widget.props) { widget.props = {}; } widget.props[f.key] = control.value; });

            var hints = {
                url: 'Anchor (#), local path (/…) or https URL.',
                image: 'A stored Studio image path (branding/…) or an https URL.',
                html: 'Limited allowlist: p, headings, lists, tables, links, strong/em, code.'
            };
            return field(f.label || humanize(f.key), control, hints[f.type] || null);
        }

        function renderItems(widget, spec) {
            var wrap = el('div', { class: 'czsp-items' });
            wrap.appendChild(el('span', { class: 'czsp-items-title', text: 'Items' }));
            if (!Array.isArray(widget.props.items)) { widget.props.items = []; }
            var list = el('div', { class: 'czsp-items-list' });
            widget.props.items.forEach(function (item, itemIndex) {
                list.appendChild(renderItem(widget, item, itemIndex, spec));
            });
            if (widget.props.items.length === 0) {
                list.appendChild(el('p', { class: 'czsp-empty', text: 'No items yet.' }));
            }
            wrap.appendChild(list);
            wrap.appendChild(el('button', {
                type: 'button', class: 'cza-btn cza-btn--ghost cza-btn--sm', text: '+ Add item',
                onclick: function () {
                    if (widget.props.items.length >= spec.max) { showStatus('This widget keeps at most ' + spec.max + ' items.', 'error'); return; }
                    var blank = {};
                    spec.keys.forEach(function (key) { blank[key] = ''; });
                    widget.props.items.push(blank);
                    markDirty(); renderAll();
                }
            }));
            return wrap;
        }

        function renderItem(widget, item, itemIndex, spec) {
            var row = el('div', { class: 'czsp-item-row', 'data-sp-item': '' });
            var head = el('div', { class: 'czsp-item-row-head' });
            head.appendChild(el('span', { text: 'Item ' + (itemIndex + 1) }));
            head.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--danger cza-btn--sm', text: '✕', title: 'Remove item', onclick: function () {
                widget.props.items.splice(itemIndex, 1);
                markDirty(); renderAll();
            } }));
            row.appendChild(head);
            spec.keys.forEach(function (key) {
                var control = el('textarea', { rows: (key === 'answer' || key === 'desc' || key === 'body' || key === 'quote') ? 2 : 1 });
                control.value = item[key] !== undefined ? String(item[key]) : '';
                control.addEventListener('input', function () { markDirty(); item[key] = control.value; });
                row.appendChild(field(humanize(key), control));
            });
            return row;
        }

        /* ── model operations ─────────────────────────────────────────── */

        function bindProp(widget, key, control) {
            control.setAttribute('data-sp-prop', key);
            control.addEventListener('change', function () { markDirty(); if (!widget.props) { widget.props = {}; } widget.props[key] = control.value; });
            return control;
        }

        function moveSection(index, delta) {
            var list = sections();
            var target = index + delta;
            if (target < 0 || target >= list.length) { return; }
            var removed = list.splice(index, 1);
            list.splice(target, 0, removed[0]);
            markDirty(); renderAll();
        }

        function duplicateSection(index) {
            var list = sections();
            if (!canAddSection() || !list[index]) { return; }
            if (list[index].columns.some(function (column) { return columnWidgets(column).length > MAX_WIDGETS_PER_COLUMN; })) {
                showStatus('This section already has a column over the widget limit. Fix that column before duplicating; your draft is still here.', 'error');
                return;
            }
            var clone = JSON.parse(JSON.stringify(list[index]));
            clone.id = 'sec-' + autoId();
            clone.columns.forEach(function (column) {
                column.widgets.forEach(function (widget) { widget.id = 'w-' + autoId(); });
            });
            list.splice(index + 1, 0, clone);
            markDirty(); renderAll();
        }

        function moveWidget(sectionIndex, colIndex, widgetIndex, delta) {
            var widgets = sections()[sectionIndex].columns[colIndex].widgets;
            var target = widgetIndex + delta;
            if (target < 0 || target >= widgets.length) { return; }
            var removed = widgets.splice(widgetIndex, 1);
            widgets.splice(target, 0, removed[0]);
            markDirty(); renderAll();
        }

        function duplicateWidget(sectionIndex, colIndex, widgetIndex) {
            var section = sections()[sectionIndex];
            var column = section && section.columns ? section.columns[colIndex] : null;
            var widgets = columnWidgets(column);
            if (!widgets[widgetIndex] || !canAddWidgetTo(column)) { return; }
            var clone = JSON.parse(JSON.stringify(widgets[widgetIndex]));
            clone.id = 'w-' + autoId();
            widgets.splice(widgetIndex + 1, 0, clone);
            markDirty(); renderAll();
        }

        function addWidgetTo(column) {
            var type = (root.querySelector('[data-sp-add-widget-type]') || {}).value;
            if (!type || !registry[type]) { showStatus('Pick a widget type first.', 'error'); return; }
            if (!column) { showStatus('Choose a column before adding a widget.', 'error'); return; }
            if (!Array.isArray(column.widgets)) { column.widgets = []; }
            if (!canAddWidgetTo(column)) { return; }
            column.widgets.push(newWidget(type));
            markDirty(); renderAll();
        }

        function addSection() {
            if (!canAddSection()) { return; }
            sections().push(newSection());
            markDirty(); renderAll();
            var nodes = sectionsEl.querySelectorAll('.czsp-section');
            if (nodes.length) { nodes[nodes.length - 1].scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        }

        /* ── payload ──────────────────────────────────────────────────── */

        function generalValue(key) {
            var input = root.querySelector('[data-sp-general="' + key + '"]');
            return input ? input.value : '';
        }

        function payload() {
            return {
                title: generalValue('title'),
                description: generalValue('description'),
                document: { schema: 1, sections: JSON.parse(JSON.stringify(sections())) }
            };
        }

        /*
         * Canonical comparison form of the current draft: the posted payload
         * itself. Server sanitization is field-level, so the model (already
         * sanitized on load) and the returned payload agree field by field;
         * comparing JSON keeps edits-during-flight detectable.
         */
        function serializePayload(data) {
            return JSON.stringify(data);
        }

        /*
         * Adopt the server's sanitized payload into the local model. Section
         * objects are replaced wholesale; the general inputs stay as typed
         * (the server truncates to the same 160/300 caps the inputs enforce).
         */
        function adoptPayload(payload) {
            if (!payload || typeof payload !== 'object') { return; }
            if (payload.document && Array.isArray(payload.document.sections)) {
                state.document = JSON.parse(JSON.stringify(payload.document));
            } else if (!Array.isArray(state.document.sections)) {
                state.document = { schema: 1, sections: [] };
            }
        }

        /*
         * Publication pill + Reset button reflect the server's active state
         * (a save with zero sections keeps "PNLCS default is live" — the old
         * pill always said "Studio content live"). The Reset button is only
         * rendered server-side when the page is active, so it is created
         * here when the state flips on.
         */
        function publishState(active, resetUrl) {
            var pill = root.querySelector('[data-sp-pill]');
            if (pill) {
                pill.className = 'cza-pill' + (active ? ' cza-pill--ok' : '');
                pill.textContent = active
                    ? (pill.getAttribute('data-sp-pill-active') || 'Studio content live')
                    : (pill.getAttribute('data-sp-pill-inactive') || 'PNLCS default is live');
            }
            var resetBtn = root.querySelector('[data-sp-reset]');
            if (active && !resetBtn) {
                var actions = root.querySelector('.czsp-toolbar__actions');
                if (actions && urls.reset) {
                    resetBtn = el('button', { type: 'button', class: 'cza-btn cza-btn--danger cza-btn--sm' });
                    resetBtn.setAttribute('data-sp-reset', '');
                    resetBtn.textContent = 'Restore PNLCS default';
                    var saveBtnNode = actions.querySelector('[data-sp-save]');
                    if (saveBtnNode) { actions.insertBefore(resetBtn, saveBtnNode); } else { actions.appendChild(resetBtn); }
                    resetBtn.addEventListener('click', reset);
                }
            } else if (resetBtn) {
                resetBtn.disabled = !active;
                if (!active) { resetBtn.parentNode && resetBtn.parentNode.removeChild(resetBtn); }
            }
        }

        /* ── actions ──────────────────────────────────────────────────── */

        function postJson(url, body) {
            return fetch(url, {
                method: 'POST',
                body: JSON.stringify(body),
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            }).then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (data) {
                    return { ok: response.ok, data: data || {} };
                });
            });
        }

        function save() {
            if (saveInFlight) { return; }
            var saveBtn = root.querySelector('[data-sp-save]');
            saveInFlight = true;
            if (saveBtn) { saveBtn.disabled = true; }
            var seq = ++saveSeq;
            var sent = payload();
            var sentJson = serializePayload(sent);
            showStatus('Saving…', 'info');
            postJson(urls.save, sent).then(function (result) {
                saveInFlight = false;
                if (saveBtn) { saveBtn.disabled = false; }
                // A newer save was fired meanwhile: its status and payload
                // would lie about what the admin is looking at now.
                if (seq !== saveSeq) { return; }
                if (!result.ok || !result.data.success) {
                    showStatus((result.data && result.data.message) || 'The page could not be saved.', 'error');
                    return;
                }
                // Adopt the server's sanitized payload — sections may have
                // been dropped (unknown widgets, the 40/20 caps) — but only
                // when nothing was edited while the request was in the air;
                // edits during flight keep the editor dirty and their text.
                if (serializePayload(payload()) === sentJson) {
                    adoptPayload(result.data.payload);
                    dirty = false;
                    renderAll();
                }
                showStatus(result.data.message || 'Page saved.', 'success');
                publishState(result.data.active === true);
            }).catch(function () {
                saveInFlight = false;
                if (saveBtn) { saveBtn.disabled = false; }
                if (seq !== saveSeq) { return; }
                // Network failure: the draft stays in the editor and dirty,
                // "Saving…" does not stick.
                showStatus('The page could not be saved — the request failed. Your draft is still here; try again.', 'error');
            });
        }

        function preview() {
            var data = payload();
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = urls.preview;
            form.target = '_blank';
            form.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: '_token', value: csrf }));
            form.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: 'title', value: data.title }));
            form.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: 'description', value: data.description }));
            form.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: 'document', value: JSON.stringify(data.document) }));
            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        }

        function reset() {
            if (!window.confirm('Restore the shipped PNLCS page? Your Studio content is kept in History and can be restored from there.')) { return; }
            var resetBtn = root.querySelector('[data-sp-reset]');
            if (resetBtn) { resetBtn.disabled = true; }
            showStatus('Resetting…', 'info');
            postJson(urls.reset, { confirm: true }).then(function (result) {
                if (resetBtn) { resetBtn.disabled = false; }
                if (!result.ok || !result.data.success) {
                    showStatus((result.data && result.data.message) || 'The page could not be reset.', 'error');
                    return;
                }
                dirty = false;
                window.location.reload();
            }).catch(function () {
                if (resetBtn) { resetBtn.disabled = false; }
                showStatus('The page could not be reset — the request failed. Nothing was changed.', 'error');
            });
        }

        /*
         * Import the shipped PNLCS content as the new UNSAVED draft. The
         * server never saves anything here; the draft keeps the editor's
         * dirty state so leaving without saving warns, and Save posts it
         * through the normal path (which snapshots History as usual).
         */
        function importDefault(ask) {
            if (!urls.import) { return; }
            if (ask && !window.confirm('Replace the current draft with the shipped PNLCS content? Nothing is saved until you press Save page.')) { return; }
            showStatus('Importing the shipped content…', 'info');
            postJson(urls.import, {}).then(function (result) {
                if (!result.ok || !result.data.success) {
                    showStatus((result.data && result.data.message) || 'The shipped content could not be imported.', 'error');
                    return;
                }
                var payload = result.data.payload || {};
                state.title = typeof payload.title === 'string' ? payload.title : '';
                state.description = typeof payload.description === 'string' ? payload.description : '';
                state.document = (payload.document && Array.isArray(payload.document.sections))
                    ? JSON.parse(JSON.stringify(payload.document))
                    : { schema: 1, sections: [] };
                var titleInput = root.querySelector('[data-sp-general="title"]');
                if (titleInput) { titleInput.value = state.title; }
                var descriptionInput = root.querySelector('[data-sp-general="description"]');
                if (descriptionInput) { descriptionInput.value = state.description; }
                markDirty();
                renderAll();
                showStatus(result.data.message || 'Shipped content imported as an unsaved draft.', 'success');
                if (sectionsEl && sectionsEl.firstChild) { sectionsEl.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            }).catch(function () {
                showStatus('The shipped content could not be imported — the request failed. Your draft is unchanged.', 'error');
            });
        }

        /* ── history ──────────────────────────────────────────────────── */

        function loadHistory() {
            historyListEl.textContent = '';
            historyListEl.appendChild(el('p', { class: 'czsp-empty', text: 'Loading…' }));
            fetch(urls.revisions, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) { renderHistory((data && data.items) || []); })
                .catch(function () { renderHistory([]); });
        }

        function renderHistory(items) {
            historyListEl.textContent = '';
            if (!items.length) {
                historyListEl.appendChild(el('p', { class: 'czsp-empty', text: 'No snapshots yet. Every save, reset and restore creates one.' }));
                return;
            }
            items.forEach(function (item) {
                var row = el('div', { class: 'czsp-history-row' });
                row.appendChild(el('strong', { text: (item.label || 'Saved page') + (item.empty ? ' — PNLCS default' : '') }));
                row.appendChild(el('span', { class: 'czsp-history-date', text: String(item.at || '').replace('T', ' ').slice(0, 19) }));
                var actions = el('div', { class: 'czsp-history-actions' });
                actions.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--sm', text: 'Restore', onclick: function () { restoreRevision(item.id); } }));
                actions.appendChild(el('button', { type: 'button', class: 'cza-btn cza-btn--danger cza-btn--sm', text: 'Delete', onclick: function () {
                    if (!window.confirm('Delete this snapshot permanently?')) { return; }
                    postJson(urls.remove.replace('ID', item.id), {}).then(function (result) {
                        if (!result.ok || !result.data.success) { showStatus((result.data && result.data.message) || 'The snapshot could not be deleted.', 'error'); return; }
                        loadHistory();
                    }).catch(function () {
                        showStatus('The snapshot could not be deleted — the request failed. Nothing was changed.', 'error');
                    });
                } }));
                row.appendChild(actions);
                historyListEl.appendChild(row);
            });
        }

        function restoreRevision(id) {
            if (!window.confirm('Restore this snapshot as the live page? The current page is snapshotted first, so this stays reversible.')) { return; }
            postJson(urls.restore.replace('ID', id), { confirm: true }).then(function (result) {
                if (!result.ok || !result.data.success) {
                    showStatus((result.data && result.data.message) || 'The revision could not be restored.', 'error');
                    return;
                }
                dirty = false;
                window.location.reload();
            }).catch(function () {
                showStatus('The revision could not be restored — the request failed. Nothing was changed.', 'error');
            });
        }

        /* ── wiring ───────────────────────────────────────────────────── */

        var typeSelect = root.querySelector('[data-sp-add-widget-type]');
        if (typeSelect) {
            var categories = {};
            Object.keys(registry).forEach(function (type) {
                var category = (registry[type] && registry[type].category) || 'Content';
                (categories[category] = categories[category] || []).push(type);
            });
            Object.keys(categories).forEach(function (category) {
                var group = el('optgroup', { label: category });
                categories[category].forEach(function (type) {
                    group.appendChild(el('option', { value: type, text: (registry[type] && registry[type].label) || type }));
                });
                typeSelect.appendChild(group);
            });
        }

        var saveBtn = root.querySelector('[data-sp-save]');
        if (saveBtn) { saveBtn.addEventListener('click', function () { if (!saveBtn.disabled) { save(); } }); }
        var previewBtn = root.querySelector('[data-sp-preview]');
        if (previewBtn) { previewBtn.addEventListener('click', preview); }
        var resetBtn = root.querySelector('[data-sp-reset]');
        if (resetBtn) { resetBtn.addEventListener('click', reset); }
        var importBtn = root.querySelector('[data-sp-import]');
        if (importBtn) { importBtn.addEventListener('click', function () { importDefault(true); }); }
        var addSectionBtn = root.querySelector('[data-sp-add-section]');
        if (addSectionBtn) { addSectionBtn.addEventListener('click', addSection); }
        var addWidgetBtn = root.querySelector('[data-sp-add-widget]');
        if (addWidgetBtn) {
            addWidgetBtn.addEventListener('click', function () {
                var list = sections();
                if (list.length === 0) { list.push(newSection()); }
                var section = list[list.length - 1];
                var columns = sectionColumns(section);
                addWidgetTo(columns[columns.length - 1]);
                var nodes = sectionsEl.querySelectorAll('.czsp-widget');
                if (nodes.length) { nodes[nodes.length - 1].scrollIntoView({ behavior: 'smooth', block: 'center' }); }
            });
        }

        var openHistory = root.querySelector('[data-sp-open-history]');
        if (openHistory) { openHistory.addEventListener('click', function () { historyEl.hidden = false; loadHistory(); }); }
        var closeHistory = root.querySelector('[data-sp-close-history]');
        if (closeHistory) { closeHistory.addEventListener('click', function () { historyEl.hidden = true; }); }
        if (historyEl) {
            historyEl.addEventListener('click', function (event) {
                if (event.target === historyEl) { historyEl.hidden = true; }
            });
        }

        root.querySelectorAll('[data-sp-general]').forEach(function (input) {
            input.addEventListener('input', markDirty);
        });

        window.addEventListener('beforeunload', function (event) {
            if (!dirty) { return; }
            event.preventDefault();
            event.returnValue = 'You have unsaved changes on this page.';
            return event.returnValue;
        });

        renderAll();

        // The list card's "Import PNLCS default" opens the editor with this
        // flag. It only acts on an untouched draft: anything already on the
        // page (saved or typed) is left alone unless the toolbar button is
        // used, which asks first.
        try {
            var params = new URLSearchParams(window.location.search);
            if (params.get('import') === '1' && sections().length === 0) {
                importDefault(false);
            }
        } catch (e) { /* older browsers: the toolbar button still works */ }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
