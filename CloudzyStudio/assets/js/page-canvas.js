/*
 * Cloudzy Studio — Website canvas script (runs INSIDE the preview iframe).
 *
 * The parent page (page-builder.js) owns the document and all mutations.
 * This script only turns the iframe DOM into an editor surface:
 *   - click selects a section / column / widget and tells the parent;
 *   - dragging a widget or section inside the canvas tells the parent where
 *     it was dropped;
 *   - contenteditable fields report their new text to the parent;
 *   - the column resizers report the requested span split;
 *   - the parent can push live style overrides, a device width and a
 *     preview mode without reloading the frame.
 * The parent re-renders the canvas after every accepted structural change.
 */
(function () {
    'use strict';

    if (!document.querySelector('[data-cz-section-id]') && !document.querySelector('[data-cz-add-section]')) {
        return;
    }

    var previewMode = false;

    function post(message) {
        message.__czCanvas = true;
        window.parent.postMessage(message, window.location.origin);
    }

    function closestWidget(el) { return el.closest('[data-cz-widget-id]'); }
    function closestColumn(el) { return el.closest('[data-cz-col-id]'); }
    function closestSection(el) { return el.closest('[data-cz-section-id]'); }

    /* ── Selection ─────────────────────────────────────────────────────── */
    function clearSelection() {
        document.querySelectorAll('.czw-is-selected').forEach(function (el) {
            el.classList.remove('czw-is-selected');
        });
    }

    function select(kind, id) {
        clearSelection();
        var el = null;
        if (kind === 'section') { el = document.querySelector('[data-cz-section-id="' + cssEscape(id) + '"]'); }
        if (kind === 'column') { el = document.querySelector('[data-cz-col-id="' + cssEscape(id) + '"]'); }
        if (kind === 'widget') { el = document.querySelector('[data-cz-widget-id="' + cssEscape(id) + '"]'); }
        if (el) { el.classList.add('czw-is-selected'); }
    }

    function cssEscape(value) {
        if (window.CSS && CSS.escape) { return CSS.escape(String(value)); }
        return String(value).replace(/["\\]/g, '\\$&');
    }

    document.addEventListener('click', function (event) {
        if (previewMode) { return; }
        if (suppressNextClick) { suppressNextClick = false; event.preventDefault(); return; }
        if (event.target.closest('[data-cz-edit]')) {
            // Inline editing: select the widget, do not treat as a navigation click.
            event.preventDefault();
            var w = closestWidget(event.target);
            if (w) { postSelectWidget(w); }
            return;
        }
        var widget = closestWidget(event.target);
        if (widget) {
            event.preventDefault();
            postSelectWidget(widget);
            return;
        }
        var col = closestColumn(event.target);
        if (col) {
            event.preventDefault();
            var colSection = closestSection(col);
            post({
                type: 'select', kind: 'column', id: col.getAttribute('data-cz-col-id'),
                sectionId: colSection ? colSection.getAttribute('data-cz-section-id') : ''
            });
            return;
        }
        var section = closestSection(event.target);
        if (section) {
            event.preventDefault();
            post({ type: 'select', kind: 'section', id: section.getAttribute('data-cz-section-id') });
        }
    });

    function postSelectWidget(widget) {
        var section = closestSection(widget);
        var col = closestColumn(widget);
        post({
            type: 'select', kind: 'widget', id: widget.getAttribute('data-cz-widget-id'),
            sectionId: section ? section.getAttribute('data-cz-section-id') : '',
            columnId: col ? col.getAttribute('data-cz-col-id') : ''
        });
    }

    /* Links inside the canvas must never navigate away while editing. */
    document.addEventListener('click', function (event) {
        if (previewMode) { return; }
        var a = event.target.closest('a[href]');
        if (a) { event.preventDefault(); }
    }, true);

    /* ── Inline editing ────────────────────────────────────────────────── */
    document.querySelectorAll('[data-cz-edit]').forEach(function (el) {
        el.addEventListener('input', function () {
            if (previewMode) { return; }
            var widget = closestWidget(el);
            if (!widget) { return; }
            post({
                type: 'inline-edit',
                widgetId: widget.getAttribute('data-cz-widget-id'),
                path: el.getAttribute('data-cz-edit'),
                value: el.textContent
            });
        });
        el.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.shiftKey && el.tagName !== 'P' && el.tagName !== 'DIV') {
                event.preventDefault();
                el.blur();
            }
        });
    });

    /* ── Widget hover toolbar ─────────────────────────────────────────── */
    document.querySelectorAll('[data-cz-widget-id]').forEach(function (widget) {
        var bar = widget.querySelector(':scope > .czw-edit-widget-bar');
        if (!bar) { return; }
        var dup = bar.querySelector('[data-cz-widget-dup]');
        var del = bar.querySelector('[data-cz-widget-del]');
        var id = widget.getAttribute('data-cz-widget-id');
        if (dup) {
            dup.addEventListener('click', function (event) {
                event.stopPropagation(); event.preventDefault();
                post({ type: 'widget-duplicate', widgetId: id });
            });
        }
        if (del) {
            del.addEventListener('click', function (event) {
                event.stopPropagation(); event.preventDefault();
                post({ type: 'widget-delete', widgetId: id });
            });
        }
    });

    /* ── Drag & drop inside the canvas ─────────────────────────────────── */
    var dragPayload = null;
    // The palette lives in the parent document. Chromium does not expose its
    // custom dataTransfer payload here at drop time, so the parent announces
    // the palette drag over postMessage and this variable carries the type.
    var paletteDragType = '';

    function widgetPayload(widget) {
        var section = closestSection(widget);
        var col = closestColumn(widget);
        return {
            kind: 'widget',
            sectionId: section ? section.getAttribute('data-cz-section-id') : '',
            columnId: col ? col.getAttribute('data-cz-col-id') : '',
            widgetId: widget.getAttribute('data-cz-widget-id')
        };
    }

    // Widget reordering uses pointer events rather than native HTML5 drag:
    // the drag chrome inside the canvas (contenteditable fields, buttons)
    // makes the native drag unreliable, and the pointer path works for any
    // input source. Section reordering below still uses the native drag from
    // the section bar.
    var suppressNextClick = false;
    document.querySelectorAll('[data-cz-widget-id]').forEach(function (widget) {
        widget.addEventListener('mousedown', function (event) {
            if (previewMode || event.button !== 0) { return; }
            if (event.target.closest('[data-cz-edit], a, button, input, textarea, select')) { return; }
            var startX = event.clientX;
            var startY = event.clientY;
            var state = { active: false };

            function move(moveEvent) {
                if (!state.active && Math.hypot(moveEvent.clientX - startX, moveEvent.clientY - startY) > 6) {
                    state.active = true;
                    widget.classList.add('czw-is-dragging');
                    document.body.classList.add('czw-is-dragging');
                }
                if (!state.active) { return; }
                document.querySelectorAll('.czw-is-drop-target').forEach(function (el) { el.classList.remove('czw-is-drop-target'); });
                var under = document.elementFromPoint(moveEvent.clientX, moveEvent.clientY);
                var column = under && under.closest ? under.closest('[data-cz-col-id]') : null;
                if (column) { column.classList.add('czw-is-drop-target'); }
            }

            function up(upEvent) {
                document.removeEventListener('mousemove', move, true);
                document.removeEventListener('mouseup', up, true);
                widget.classList.remove('czw-is-dragging');
                document.body.classList.remove('czw-is-dragging');
                document.querySelectorAll('.czw-is-drop-target').forEach(function (el) { el.classList.remove('czw-is-drop-target'); });
                if (!state.active) { return; }
                suppressNextClick = true;
                setTimeout(function () { suppressNextClick = false; }, 0);
                var under = document.elementFromPoint(upEvent.clientX, upEvent.clientY);
                if (!under) { return; }
                var column = under.closest('[data-cz-col-id]');
                if (column) {
                    var section = column.closest('[data-cz-section-id]');
                    if (!section) { return; }
                    post({
                        type: 'widget-drop',
                        from: widgetPayload(widget),
                        to: {
                            sectionId: section.getAttribute('data-cz-section-id'),
                            columnId: column.getAttribute('data-cz-col-id'),
                            index: dropIndexInColumn(column, upEvent.clientY)
                        }
                    });
                    return;
                }
                if (under.closest('[data-cz-add-section]')) {
                    post({ type: 'widget-drop-new-section', from: widgetPayload(widget) });
                }
            }

            document.addEventListener('mousemove', move, true);
            document.addEventListener('mouseup', up, true);
        });
    });

    document.querySelectorAll('[data-cz-section-id]').forEach(function (section) {
        var bar = section.querySelector(':scope > .czw-edit-section-bar');
        if (!bar) { return; }
        bar.addEventListener('dragstart', function (event) {
            if (previewMode) { event.preventDefault(); return; }
            dragPayload = { kind: 'section', sectionId: section.getAttribute('data-cz-section-id') };
            event.dataTransfer.setData('application/x-cz-section', JSON.stringify(dragPayload));
            event.dataTransfer.effectAllowed = 'move';
            section.classList.add('czw-is-dragging');
            document.body.classList.add('czw-is-dragging');
        });
        bar.addEventListener('dragend', function () {
            section.classList.remove('czw-is-dragging');
            document.body.classList.remove('czw-is-dragging');
            dragPayload = null;
        });
        // The bar's buttons.
        bar.querySelectorAll('[data-cz-section-move]').forEach(function (btn) {
            btn.addEventListener('click', function (event) {
                event.stopPropagation();
                post({ type: 'section-move', sectionId: section.getAttribute('data-cz-section-id'), direction: btn.getAttribute('data-cz-section-move') });
            });
        });
        var dup = bar.querySelector('[data-cz-section-dup]');
        if (dup) { dup.addEventListener('click', function (event) { event.stopPropagation(); post({ type: 'section-duplicate', sectionId: section.getAttribute('data-cz-section-id') }); }); }
        var del = bar.querySelector('[data-cz-section-del]');
        if (del) { del.addEventListener('click', function (event) { event.stopPropagation(); post({ type: 'section-delete', sectionId: section.getAttribute('data-cz-section-id') }); }); }
    });

    /* Drop targets: every column, plus the "add section" strip. */
    function hasType(event, type) {
        try { return event.dataTransfer && Array.from(event.dataTransfer.types || []).indexOf(type) !== -1; }
        catch (e) { return false; }
    }

    function paletteType(event) {
        if (paletteDragType) { return paletteDragType; }
        try { return event.dataTransfer.getData('application/x-cz-palette'); } catch (e) { return ''; }
    }

    function isPaletteDrag(event) {
        return paletteDragType !== '' || hasType(event, 'application/x-cz-palette');
    }

    function dropIndexInColumn(col, clientY) {
        var targetIndex = col.querySelectorAll(':scope > [data-cz-widget-id]').length;
        var widgets = col.querySelectorAll(':scope > [data-cz-widget-id]');
        for (var i = 0; i < widgets.length; i++) {
            var rect = widgets[i].getBoundingClientRect();
            if (clientY < rect.top + rect.height / 2) { targetIndex = i; break; }
        }
        return targetIndex;
    }

    document.querySelectorAll('[data-cz-col-id]').forEach(function (col) {
        col.addEventListener('dragover', function (event) {
            if (previewMode) { return; }
            if (!dragPayload && !hasType(event, 'application/x-cz-widget') && !isPaletteDrag(event)) { return; }
            event.preventDefault();
            event.dataTransfer.dropEffect = isPaletteDrag(event) ? 'copy' : 'move';
            document.querySelectorAll('.czw-is-drop-target').forEach(function (el) { if (el !== col) { el.classList.remove('czw-is-drop-target'); } });
            col.classList.add('czw-is-drop-target');
        });
        col.addEventListener('dragleave', function (event) {
            if (!col.contains(event.relatedTarget)) { col.classList.remove('czw-is-drop-target'); }
        });
        col.addEventListener('drop', function (event) {
            event.preventDefault();
            col.classList.remove('czw-is-drop-target');

            var to = {
                sectionId: col.closest('[data-cz-section-id]').getAttribute('data-cz-section-id'),
                columnId: col.getAttribute('data-cz-col-id'),
                index: dropIndexInColumn(col, event.clientY)
            };

            var palette = paletteType(event);
            if (palette) {
                post({ type: 'palette-drop', widgetType: palette, to: to });
                return;
            }

            var raw = event.dataTransfer.getData('application/x-cz-widget');
            var payload = raw ? JSON.parse(raw) : dragPayload;
            if (!payload || payload.kind !== 'widget') { return; }
            post({ type: 'widget-drop', from: payload, to: to });
        });
    });

    /* Dropping a widget on the "add section" strip appends a new section. */
    var addStrip = document.querySelector('[data-cz-add-section]');
    if (addStrip) {
        addStrip.addEventListener('dragover', function (event) {
            if (previewMode) { return; }
            if (dragPayload && dragPayload.kind === 'widget') { event.preventDefault(); }
            else if (isPaletteDrag(event)) { event.preventDefault(); }
        });
        addStrip.addEventListener('drop', function (event) {
            event.preventDefault();
            var palette = paletteType(event);
            if (palette) {
                post({ type: 'palette-drop-new-section', widgetType: palette });
                return;
            }
            var raw = event.dataTransfer.getData('application/x-cz-widget');
            var payload = raw ? JSON.parse(raw) : dragPayload;
            if (payload && payload.kind === 'widget') {
                post({ type: 'widget-drop-new-section', from: payload });
            }
        });
        var addBtn = addStrip.querySelector('[data-cz-add-section-btn]');
        if (addBtn) {
            addBtn.addEventListener('click', function (event) {
                event.stopPropagation();
                post({ type: 'add-section' });
            });
        }
    }

    /* Section reordering: drag a section by its bar onto another section. */
    document.querySelectorAll('[data-cz-section-id]').forEach(function (section) {
        section.addEventListener('dragover', function (event) {
            var raw = event.dataTransfer && Array.from(event.dataTransfer.types || []).indexOf('application/x-cz-section') !== -1;
            if (!raw) { return; }
            event.preventDefault();
        });
        section.addEventListener('drop', function (event) {
            var raw = event.dataTransfer.getData('application/x-cz-section');
            if (!raw) { return; }
            event.preventDefault();
            event.stopPropagation();
            var payload = JSON.parse(raw);
            if (payload.kind !== 'section') { return; }
            var rect = section.getBoundingClientRect();
            var before = event.clientY < rect.top + rect.height / 2;
            post({ type: 'section-drop', fromId: payload.sectionId, toId: section.getAttribute('data-cz-section-id'), before: before });
        });
    });

    /* ── Column resizers ───────────────────────────────────────────────── */
    document.querySelectorAll('[data-cz-resize]').forEach(function (handle) {
        handle.addEventListener('mousedown', function (event) {
            if (previewMode) { return; }
            event.preventDefault();
            event.stopPropagation();
            var col = handle.closest('[data-cz-col-id]');
            var grid = col.closest('[data-cz-grid]');
            var cols = Array.from(grid.querySelectorAll(':scope > [data-cz-col-id]'));
            var index = cols.indexOf(col);
            if (index < 0 || index >= cols.length - 1) { return; }

            var startX = event.clientX;
            var a = parseInt(col.getAttribute('data-cz-col-span') || '6', 10);
            var b = parseInt(cols[index + 1].getAttribute('data-cz-col-span') || '6', 10);
            var total = a + b;
            var gridWidth = grid.getBoundingClientRect().width || 1;

            function onMove(moveEvent) {
                var delta = ((moveEvent.clientX - startX) / gridWidth) * 12;
                var nextA = Math.round(a + delta);
                nextA = Math.max(1, Math.min(total - 1, nextA));
                col.style.setProperty('--cz-span', String(nextA));
                cols[index + 1].style.setProperty('--cz-span', String(total - nextA));
                col.setAttribute('data-cz-col-span', String(nextA));
                cols[index + 1].setAttribute('data-cz-col-span', String(total - nextA));
            }
            function onUp() {
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup', onUp);
                var spans = cols.map(function (c) { return parseInt(c.getAttribute('data-cz-col-span') || '1', 10); });
                post({
                    type: 'column-resize',
                    sectionId: col.closest('[data-cz-section-id]').getAttribute('data-cz-section-id'),
                    spans: spans
                });
            }
            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onUp);
        });
    });

    /* ── Live style overrides pushed by the parent ─────────────────────── */
    function applyStyleMessage(data) {
        var policy = window.CZCanvasStylePolicy;
        var safe = policy && policy.sanitizeStyleMessage(data);
        if (!safe) { return; }
        var selector = safe.kind === 'section' ? '[data-cz-section-id="' : '[data-cz-widget-id="';
        var el = document.querySelector(selector + cssEscape(safe.id) + '"]');
        if (!el) { return; }
        Array.from(el.classList).forEach(function (cls) {
            if (cls.indexOf('czw-el-') === 0) { el.classList.remove(cls); }
        });
        safe.classes.forEach(function (cls) { el.classList.add(cls); });
        Array.from(el.style).forEach(function (prop) {
            if (prop.indexOf('--czw-el-') === 0) { el.style.removeProperty(prop); }
        });
        Object.keys(safe.vars).forEach(function (property) {
            el.style.setProperty(property, safe.vars[property]);
        });
    }

    /* ── Device width + preview mode + color scheme ──────────────────── */
    function applyScheme(scheme) {
        var policy = window.CZCanvasStylePolicy;
        var safe = policy && typeof policy.sanitizeScheme === 'function'
            ? policy.sanitizeScheme(scheme)
            : (scheme === 'light' || scheme === 'dark' ? scheme : null);
        if (!safe) { return; }
        document.documentElement.setAttribute('data-theme', safe);
    }

    function applyDevice(device) {
        var page = document.querySelector('[data-cz-canvas-page]');
        if (!page) { return; }
        page.style.maxWidth = device === 'tablet' ? '768px' : device === 'mobile' ? '390px' : '100%';
        page.style.marginInline = 'auto';
    }

    function applyPreview(on) {
        previewMode = !!on;
        document.body.classList.toggle('czw-preview-mode', previewMode);
        if (previewMode) { clearSelection(); }
        document.querySelectorAll('[data-cz-edit]').forEach(function (el) {
            el.setAttribute('contenteditable', previewMode ? 'false' : 'true');
        });
    }

    /* ── Messages from the parent ──────────────────────────────────────── */
    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin || event.source !== window.parent) { return; }
        var data = event.data || {};
        if (data.__czParent !== true || typeof data.type !== 'string') { return; }

        if (data.type === 'select') {
            if ((data.kind === 'section' || data.kind === 'column' || data.kind === 'widget')
                && typeof data.id === 'string' && /^[A-Za-z0-9_-]{1,40}$/.test(data.id)) {
                select(data.kind, data.id);
            }
        } else if (data.type === 'clear-selection') {
            clearSelection();
        } else if (data.type === 'style') {
            applyStyleMessage(data);
        } else if (data.type === 'device') {
            if (['desktop', 'tablet', 'mobile'].indexOf(data.device) !== -1) { applyDevice(data.device); }
        } else if (data.type === 'preview') {
            if (typeof data.on === 'boolean') { applyPreview(data.on); }
        } else if (data.type === 'scheme') {
            var policy = window.CZCanvasStylePolicy;
            var scheme = policy && typeof policy.schemeFromMessage === 'function'
                ? policy.schemeFromMessage(data)
                : (typeof data.scheme === 'string' ? data.scheme : null);
            applyScheme(scheme);
        } else if (data.type === 'palette-drag') {
            paletteDragType = typeof data.widgetType === 'string' ? data.widgetType : '';
        } else if (data.type === 'palette-drag-end') {
            paletteDragType = '';
        }
    });

    /* Tell the parent the canvas is ready. */
    post({ type: 'ready' });
})();
