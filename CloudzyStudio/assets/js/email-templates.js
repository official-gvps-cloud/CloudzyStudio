/*
 * Cloudzy Studio — Emails screen behaviour.
 *
 * The textarea named `message` is the single source of truth: every block
 * edit re-serialises the blocks into it, switching back to Blocks re-parses
 * it, and the preview posts the form as-is. Without JavaScript the textarea
 * stays visible and posts normally.
 *
 * Markdown subset (mirrors Support\EmailBlocks):
 *   ## Heading        heading
 *   plain text        paragraph (blank line separates paragraphs)
 *   [Label](url)     button, alone on a line
 *   ---                divider, alone on a line
 * Markers must start at column 0; a leading space keeps a line plain text.
 *
 * Merge-field chips insert into the last-focused field (block text, button
 * label/URL, subject or the source textarea); with no focused field they
 * append to the last paragraph block, or to the source textarea in Source
 * mode. The preview button posts the unsaved draft to the preview route and
 * renders the returned document in the sandboxed iframe via srcdoc; the
 * iframe's sandbox="" is never touched. The History panel lists saved
 * snapshots and restores one through the server.
 *
 * No framework, no fetch of anything but the preview and history routes, no
 * writes except the History restore the operator confirms.
 */
(function () {
    'use strict';

    var configEl = document.getElementById('cz-mail-config');
    if (!configEl) { return; }

    var config;
    try {
        config = JSON.parse(configEl.textContent || '{}') || {};
    } catch (e) {
        config = {};
    }

    var root = document.querySelector('.cza-mail');
    if (!root) { return; }

    var form = root.querySelector('[data-cz-mail-form]');
    var message = root.querySelector('[data-cz-mail-message]');
    var subject = root.querySelector('[data-cz-mail-subject]');
    var frame = root.querySelector('[data-cz-mail-frame]');
    var search = root.querySelector('[data-cz-mail-search]');
    var chips = root.querySelector('[data-cz-mail-chips]');
    var unresolvedNote = root.querySelector('[data-cz-mail-unresolved]');
    var previewButton = root.querySelector('[data-cz-mail-preview]');
    var blocksEl = root.querySelector('[data-cz-mail-blocks]');
    var blockControls = root.querySelector('[data-cz-mail-block-controls]');
    var sourceWrap = root.querySelector('[data-cz-mail-source]');
    var modeButtons = root.querySelectorAll('[data-cz-mail-mode]');
    var historyButton = root.querySelector('[data-cz-mail-history]');
    var historyPanel = root.querySelector('[data-cz-mail-history-panel]');
    var historyList = root.querySelector('[data-cz-mail-history-list]');
    var historyStatus = root.querySelector('[data-cz-mail-history-status]');
    var closeHistoryButton = root.querySelector('[data-cz-mail-close-history]');
    var historyCountEl = root.querySelector('[data-cz-mail-history-count]');
    var typeSelect = form ? form.querySelector('#cz-mail-type') : null;

    var blocks = [];
    var mode = 'blocks';
    var lastFocused = null;

    /* ── markdown block helpers (mirror Support\EmailBlocks) ─────────── */

    var BLOCK_LABELS = {
        heading: 'Heading',
        paragraph: 'Paragraph',
        button: 'Button',
        divider: 'Divider'
    };

    function trim(value) {
        return String(value == null ? '' : value).replace(/^\s+|\s+$/g, '');
    }

    function oneLine(value) {
        return trim(String(value == null ? '' : value).replace(/[\r\n]+/g, ' '));
    }

    function parseMarker(line) {
        // Markers must start at column 0; a leading space or tab is the
        // escape hatch that keeps the line as paragraph text.
        if (line === '' || line.charAt(0) === ' ' || line.charAt(0) === '\t') { return null; }
        var trimmed = line.replace(/[ \t]+$/, '');

        if (trimmed === '---') { return { type: 'divider' }; }

        var heading = /^##(?:\s+(.*))?$/.exec(trimmed);
        if (heading) { return { type: 'heading', text: trim(heading[1] || '') }; }

        var button = /^\[([^\]]*)\]\((.*)\)$/.exec(trimmed);
        if (button) { return { type: 'button', label: trim(button[1]), url: trim(button[2]) }; }

        return null;
    }

    function parseBlocks(markdown) {
        var text = String(markdown == null ? '' : markdown).replace(/\r\n?/g, '\n');
        var lines = text.split('\n');
        var out = [];
        var paragraph = [];

        function flush() {
            if (!paragraph.length) { return; }
            out.push({ type: 'paragraph', text: paragraph.join('\n') });
            paragraph = [];
        }

        for (var i = 0; i < lines.length; i++) {
            var line = lines[i];
            if (/^\s*$/.test(line)) {
                flush();
                continue;
            }
            var marker = parseMarker(line);
            if (marker) {
                flush();
                out.push(marker);
                continue;
            }
            paragraph.push(line);
        }
        flush();

        return out;
    }

    function serializeBlocks(list) {
        var out = [];
        (list || []).forEach(function (block) {
            if (!block || typeof block !== 'object') { return; }
            if (block.type === 'heading') {
                var text = oneLine(block.text);
                out.push(text === '' ? '##' : '## ' + text);
            } else if (block.type === 'button') {
                out.push('[' + oneLine(block.label) + '](' + oneLine(block.url) + ')');
            } else if (block.type === 'divider') {
                out.push('---');
            } else if (block.type === 'paragraph') {
                var paragraph = String(block.text == null ? '' : block.text).replace(/\r\n?/g, '\n');
                if (trim(paragraph) === '') { return; }
                out.push(paragraph);
            }
        });

        return out.join('\n\n');
    }

    /* ── URL safety hint (server enforces the same rule) ─────────────── */

    function isSafeUrl(url) {
        url = trim(url);
        if (url === '' || url.indexOf('\\') !== -1 || /[\x00-\x20\x7F]/.test(url)) { return false; }
        if (/^\{[A-Za-z_][A-Za-z0-9_]*\}$/.test(url)) { return true; }
        var lower = url.toLowerCase();
        if (lower.indexOf('https://') === 0 && url.length > 8) { return true; }
        if (lower.indexOf('http://') === 0 && url.length > 7) { return true; }
        if (lower.indexOf('mailto:') === 0 && url.length > 7) { return true; }
        return url.charAt(0) === '/' && url.indexOf('//') !== 0;
    }

    /* ── block builder ───────────────────────────────────────────────── */

    function closestMatch(target, selector) {
        if (!target || typeof target.closest !== 'function') { return null; }
        try {
            return target.closest(selector);
        } catch (e) {
            return null;
        }
    }

    function fieldNode(tag, attrs, value) {
        var el = document.createElement(tag);
        if (tag === 'textarea') { el.rows = 3; }
        Object.keys(attrs || {}).forEach(function (key) {
            if (key === 'className') { el.className = attrs[key]; }
            else if (key === 'text') { el.textContent = attrs[key]; }
            else { el.setAttribute(key, attrs[key]); }
        });
        if (value !== undefined) { el.value = value; }
        return el;
    }

    function actionButton(action, label, ariaLabel, index, disabled) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'cza-mail__block-btn';
        button.setAttribute('data-cz-mail-block-action', action);
        button.setAttribute('data-index', String(index));
        button.setAttribute('aria-label', ariaLabel);
        button.title = ariaLabel;
        button.textContent = label;
        button.disabled = !!disabled;
        return button;
    }

    function updateUrlHints() {
        if (!blocksEl) { return; }
        var inputs = blocksEl.querySelectorAll('[data-cz-mail-block-field="url"]');
        inputs.forEach(function (input) {
            var index = parseInt(input.getAttribute('data-index'), 10);
            var hint = input.parentNode ? input.parentNode.querySelector('[data-cz-mail-url-hint]') : null;
            if (!hint) { return; }
            var block = blocks[index];
            var url = block ? String(block.url || '') : '';
            var empty = trim(url) === '';
            hint.hidden = empty || isSafeUrl(url);
        });
    }

    function renderBlocks() {
        if (!blocksEl) { return; }
        if (lastFocused && lastFocused !== subject && lastFocused !== message) { lastFocused = null; }
        blocksEl.textContent = '';

        if (!blocks.length) {
            var empty = document.createElement('p');
            empty.className = 'cza-mail__blocks-empty cza-hint';
            empty.textContent = 'No blocks yet. Add a heading, paragraph, button or divider below.';
            blocksEl.appendChild(empty);
            return;
        }

        blocks.forEach(function (block, index) {
            var wrapper = document.createElement('div');
            wrapper.className = 'cza-mail__block';
            wrapper.setAttribute('data-cz-mail-block', block.type);
            wrapper.setAttribute('data-index', String(index));

            var head = document.createElement('div');
            head.className = 'cza-mail__block-head';
            var type = document.createElement('span');
            type.className = 'cza-label cza-mail__block-type';
            type.textContent = BLOCK_LABELS[block.type] || block.type;
            head.appendChild(type);

            var actions = document.createElement('div');
            actions.className = 'cza-mail__block-actions';
            actions.appendChild(actionButton('up', '↑', 'Move up', index, index === 0));
            actions.appendChild(actionButton('down', '↓', 'Move down', index, index === blocks.length - 1));
            actions.appendChild(actionButton('duplicate', 'Duplicate', 'Duplicate block', index, false));
            actions.appendChild(actionButton('remove', 'Remove', 'Remove block', index, false));
            head.appendChild(actions);
            wrapper.appendChild(head);

            var body = document.createElement('div');
            body.className = 'cza-mail__block-body';

            if (block.type === 'heading') {
                body.appendChild(fieldNode('input', {
                    type: 'text',
                    'data-cz-mail-block-field': 'text',
                    'data-index': String(index),
                    placeholder: 'Heading text'
                }, String(block.text || '')));
            } else if (block.type === 'paragraph') {
                body.appendChild(fieldNode('textarea', {
                    'data-cz-mail-block-field': 'text',
                    'data-index': String(index),
                    placeholder: 'Paragraph text'
                }, String(block.text || '')));
            } else if (block.type === 'button') {
                body.appendChild(fieldNode('input', {
                    type: 'text',
                    'data-cz-mail-block-field': 'label',
                    'data-index': String(index),
                    placeholder: 'Button label'
                }, String(block.label || '')));
                body.appendChild(fieldNode('input', {
                    type: 'text',
                    'data-cz-mail-block-field': 'url',
                    'data-index': String(index),
                    placeholder: 'https://example.com or /path'
                }, String(block.url || '')));
                var hint = document.createElement('span');
                hint.className = 'cza-hint cza-mail__url-hint';
                hint.setAttribute('data-cz-mail-url-hint', '');
                hint.textContent = 'Use http://, https://, mailto: or a /path — this URL will not be linked.';
                hint.hidden = trim(block.url || '') === '' || isSafeUrl(block.url || '');
                body.appendChild(hint);
            } else if (block.type === 'divider') {
                var note = document.createElement('p');
                note.className = 'cza-hint cza-mail__block-note';
                note.textContent = 'A horizontal line across the email.';
                body.appendChild(note);
            }

            wrapper.appendChild(body);
            blocksEl.appendChild(wrapper);
        });
    }

    function blockField(index, name) {
        if (!blocksEl) { return null; }
        var fields = blocksEl.querySelectorAll('[data-cz-mail-block-field="' + name + '"]');
        for (var i = 0; i < fields.length; i++) {
            if (fields[i].getAttribute('data-index') === String(index)) { return fields[i]; }
        }
        return null;
    }

    function focusBlockField(index, name) {
        var field = name ? blockField(index, name) : null;
        if (field && typeof field.focus === 'function') { field.focus(); }
    }

    function syncFromBlocks() {
        if (!message) { return; }
        message.value = serializeBlocks(blocks);
        checkUnresolved();
    }

    function addBlock(type) {
        if (mode !== 'blocks') { setMode('blocks'); }
        var block;
        if (type === 'heading') { block = { type: 'heading', text: '' }; }
        else if (type === 'button') { block = { type: 'button', label: '', url: '' }; }
        else if (type === 'divider') { block = { type: 'divider' }; }
        else { block = { type: 'paragraph', text: '' }; }

        blocks.push(block);
        syncFromBlocks();
        renderBlocks();
        focusBlockField(blocks.length - 1, type === 'button' ? 'label' : (type === 'divider' ? null : 'text'));
    }

    function blockAction(action, index) {
        if (!blocks[index]) { return; }
        if (action === 'up' && index > 0) {
            var previous = blocks[index - 1];
            blocks[index - 1] = blocks[index];
            blocks[index] = previous;
        } else if (action === 'down' && index < blocks.length - 1) {
            var next = blocks[index + 1];
            blocks[index + 1] = blocks[index];
            blocks[index] = next;
        } else if (action === 'duplicate') {
            blocks.splice(index + 1, 0, JSON.parse(JSON.stringify(blocks[index])));
        } else if (action === 'remove') {
            blocks.splice(index, 1);
        } else {
            return;
        }
        syncFromBlocks();
        renderBlocks();
    }

    function setMode(next) {
        mode = next === 'source' ? 'source' : 'blocks';
        // The visible fields change with the mode, so a field remembered from
        // the other mode must not receive the next chip insertion.
        lastFocused = null;
        if (message) {
            if (mode === 'blocks') {
                blocks = parseBlocks(message.value);
                renderBlocks();
            } else {
                message.value = serializeBlocks(blocks);
            }
        }
        modeButtons.forEach(function (button) {
            var active = button.getAttribute('data-cz-mail-mode') === mode;
            if (button.classList) {
                if (active) { button.classList.add('is-active'); } else { button.classList.remove('is-active'); }
            }
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        if (blocksEl) { blocksEl.hidden = mode !== 'blocks'; }
        if (blockControls) { blockControls.hidden = mode !== 'blocks'; }
        if (sourceWrap) { sourceWrap.hidden = mode !== 'source'; }
        checkUnresolved();
    }

    /* ── merge-field chips: insert into the focused field ────────────── */

    function insertAtCursor(el, token) {
        if (!el) { return; }
        var value = String(el.value == null ? '' : el.value);
        var start = typeof el.selectionStart === 'number' ? el.selectionStart : value.length;
        var end = typeof el.selectionEnd === 'number' ? el.selectionEnd : start;
        if (start > value.length) { start = value.length; }
        if (end > value.length) { end = value.length; }
        if (end < start) { end = start; }

        el.value = value.slice(0, start) + token + value.slice(end);
        if (typeof el.setSelectionRange === 'function') {
            try { el.setSelectionRange(start + token.length, start + token.length); } catch (e) {}
        }
        if (typeof el.focus === 'function') { el.focus(); }
    }

    function insertToken(token) {
        if (!token) { return; }
        var target = lastFocused;

        if (target === subject) {
            insertAtCursor(subject, token);
            checkUnresolved();
            return;
        }
        if (target === message) {
            insertAtCursor(message, token);
            checkUnresolved();
            return;
        }
        if (mode === 'blocks' && target && typeof target.getAttribute === 'function'
            && target.getAttribute('data-cz-mail-block-field') !== null) {
            var index = parseInt(target.getAttribute('data-index'), 10);
            var field = target.getAttribute('data-cz-mail-block-field');
            if (blocks[index]) {
                insertAtCursor(target, token);
                blocks[index][field] = target.value;
                if (field === 'url') { updateUrlHints(); }
                syncFromBlocks();
                return;
            }
        }

        if (mode === 'source' && message) {
            // No focused field in Source mode: append at the end.
            message.value = String(message.value == null ? '' : message.value) + token;
            if (typeof message.setSelectionRange === 'function') {
                try { message.setSelectionRange(message.value.length, message.value.length); } catch (e) {}
            }
            checkUnresolved();
            return;
        }
        for (var i = blocks.length - 1; i >= 0; i--) {
            if (blocks[i].type === 'paragraph') {
                blocks[i].text = String(blocks[i].text || '') + token;
                syncFromBlocks();
                renderBlocks();
                return;
            }
        }
        blocks.push({ type: 'paragraph', text: token });
        syncFromBlocks();
        renderBlocks();
    }

    /* Keep the merge-field chips in step with the selected template type. */
    function renderFieldChips() {
        if (!chips || !config.fields) { return; }
        var type = typeSelect ? typeSelect.value : 'general';
        var forType = config.fields[type] || {};
        chips.textContent = '';
        Object.keys(forType).forEach(function (field) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'cza-mail__chip';
            button.setAttribute('data-insert', '{' + field + '}');
            button.title = forType[field] || field;
            button.textContent = '{' + field + '}';
            chips.appendChild(button);
        });
    }

    if (typeSelect) {
        typeSelect.addEventListener('change', function () {
            renderFieldChips();
            checkUnresolved();
        });
    }

    /* ── unresolved merge fields (client-side mirror of the engine) ──── */

    function knownFields() {
        if (!config.fields) { return []; }
        var forType = typeSelect && config.fields[typeSelect.value] ? config.fields[typeSelect.value] : {};
        return Object.keys(forType);
    }

    function checkUnresolved() {
        if (!unresolvedNote) { return; }
        var known = knownFields();
        var text = ((subject ? subject.value : '') + '\n' + (message ? message.value : ''));
        var found = text.match(/\{[A-Za-z_][A-Za-z0-9_]*\}/g) || [];
        var unknown = found.filter(function (token) {
            return known.indexOf(token.slice(1, -1)) === -1;
        }).filter(function (token, index, all) {
            return all.indexOf(token) === index;
        });

        if (unknown.length === 0) {
            unresolvedNote.hidden = true;
            unresolvedNote.textContent = '';
            return;
        }
        unresolvedNote.hidden = false;
        unresolvedNote.textContent = 'No data exists for ' + unknown.join(', ') +
            ' in a ' + (typeSelect ? typeSelect.value : 'general') +
            ' email — a recipient would see the braces, or PNLCS keeps the built-in wording.';
    }

    /* ── delegated events ───────────────────────────────────────────── */

    root.addEventListener('click', function (event) {
        var target = event.target;

        var chip = closestMatch(target, '.cza-mail__chip');
        if (chip) {
            if (event.preventDefault) { event.preventDefault(); }
            insertToken(chip.getAttribute('data-insert') || '');
            return;
        }
        var add = closestMatch(target, '[data-cz-mail-add]');
        if (add) {
            if (event.preventDefault) { event.preventDefault(); }
            addBlock(add.getAttribute('data-cz-mail-add'));
            return;
        }
        var modeButton = closestMatch(target, '[data-cz-mail-mode]');
        if (modeButton) {
            if (event.preventDefault) { event.preventDefault(); }
            setMode(modeButton.getAttribute('data-cz-mail-mode'));
            return;
        }
        var action = closestMatch(target, '[data-cz-mail-block-action]');
        if (action) {
            if (event.preventDefault) { event.preventDefault(); }
            if (action.disabled) { return; }
            blockAction(action.getAttribute('data-cz-mail-block-action'), parseInt(action.getAttribute('data-index'), 10));
            return;
        }
    });

    root.addEventListener('input', function (event) {
        var target = event.target;
        if (!target) { return; }
        if (target === subject || target === message) {
            checkUnresolved();
            return;
        }
        if (typeof target.getAttribute !== 'function') { return; }
        var field = target.getAttribute('data-cz-mail-block-field');
        if (field === null) { return; }
        var index = parseInt(target.getAttribute('data-index'), 10);
        if (!blocks[index]) { return; }
        blocks[index][field] = target.value;
        if (field === 'url') { updateUrlHints(); }
        syncFromBlocks();
    });

    root.addEventListener('focusin', function (event) {
        var target = event.target;
        if (!target) { return; }
        if (target === subject || target === message
            || (typeof target.getAttribute === 'function'
                && target.getAttribute('data-cz-mail-block-field') !== null)) {
            lastFocused = target;
        }
    });

    root.addEventListener('keydown', function (event) {
        if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
            var target = event.target;
            if (target === message
                || (target && typeof target.getAttribute === 'function'
                    && target.getAttribute('data-cz-mail-block-field') !== null)) {
                if (event.preventDefault) { event.preventDefault(); }
                refreshPreview();
            }
        }
    });

    if (form) {
        form.addEventListener('submit', function () {
            if (mode === 'blocks' && message) { message.value = serializeBlocks(blocks); }
        });
    }

    /* ── list filter ─────────────────────────────────────────────────── */

    if (search) {
        search.addEventListener('input', function () {
            var query = search.value.trim().toLowerCase();
            var rows = root.querySelectorAll('.cza-mail__row');
            var total = rows.length;
            var visible = 0;
            rows.forEach(function (row) {
                var haystack = (row.getAttribute('data-name') || '').toLowerCase();
                row.hidden = query !== '' && haystack.indexOf(query) === -1;
                if (!row.hidden) { visible++; }
            });
            root.querySelectorAll('.cza-mail__group').forEach(function (group) {
                var groupRows = group.querySelectorAll('.cza-mail__row');
                var groupVisible = false;
                groupRows.forEach(function (row) {
                    if (!row.hidden) { groupVisible = true; }
                });
                group.hidden = !groupVisible;
            });
            var countEl = root.querySelector('[data-cz-mail-count]');
            if (countEl) {
                countEl.textContent = query === '' || visible === total
                    ? total + (total === 1 ? ' template' : ' templates')
                    : visible + ' of ' + total + ' templates';
            }
        });
    }

    /* ── language selector submits without a button ──────────────────── */

    var langSelect = root.querySelector('[data-cz-mail-autosubmit]');
    if (langSelect) {
        langSelect.addEventListener('change', function () {
            if (langSelect.form) { langSelect.form.submit(); }
        });
    }

    /* ── draft preview ───────────────────────────────────────────────── */

    function setPreviewBusy(busy) {
        if (previewButton) {
            previewButton.disabled = busy;
            previewButton.textContent = busy ? 'Rendering…' : 'Update preview';
        }
    }

    function refreshPreview() {
        if (!frame || !config.previewDraftUrl || !form) { return; }
        if (mode === 'blocks' && message) { message.value = serializeBlocks(blocks); }
        var data = new FormData(form);
        data.set('_token', config.csrf || '');
        setPreviewBusy(true);

        fetch(config.previewDraftUrl, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            if (!response.ok) { throw new Error('HTTP ' + response.status); }
            return response.text();
        }).then(function (html) {
            // sandbox="" stays: no scripts in the preview document, ever.
            frame.setAttribute('srcdoc', html);
            setPreviewBusy(false);
        }).catch(function () {
            setPreviewBusy(false);
            if (unresolvedNote) {
                unresolvedNote.hidden = false;
                unresolvedNote.textContent = 'The preview could not be rendered — check your connection and try again.';
            }
        });
    }

    if (previewButton) {
        previewButton.addEventListener('click', refreshPreview);
    }

    /* ── history panel ─────────────────────────────────────────────── */

    function setHistoryCount(count) {
        if (!historyCountEl) { return; }
        historyCountEl.textContent = String(count);
        historyCountEl.hidden = count === 0;
    }

    function setHistoryStatus(text, isError) {
        if (!historyStatus) { return; }
        historyStatus.textContent = text || '';
        historyStatus.hidden = !text;
        if (historyStatus.classList) {
            if (isError) { historyStatus.classList.add('is-error'); }
            else { historyStatus.classList.remove('is-error'); }
        }
    }

    function loadHistory() {
        if (!historyList || !config.historyUrl) { return; }
        historyList.textContent = '';
        var loading = document.createElement('p');
        loading.className = 'cza-mail__history-empty cza-hint';
        loading.textContent = 'Loading…';
        historyList.appendChild(loading);
        setHistoryStatus('', false);

        fetch(config.historyUrl, {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (response) {
            if (!response.ok) { throw new Error('HTTP ' + response.status); }
            return response.json();
        }).then(function (data) {
            renderHistory((data && data.items) || []);
        }).catch(function () {
            renderHistory([]);
            setHistoryStatus('History could not be loaded.', true);
        });
    }

    function renderHistory(items) {
        if (!historyList) { return; }
        historyList.textContent = '';
        setHistoryCount(items.length);

        if (!items.length) {
            var empty = document.createElement('p');
            empty.className = 'cza-mail__history-empty cza-hint';
            empty.textContent = 'No snapshots yet. Every save that changes the subject or body stores the wording it replaces.';
            historyList.appendChild(empty);
            return;
        }

        items.forEach(function (item) {
            var row = document.createElement('div');
            row.className = 'cza-mail__history-row';

            var meta = document.createElement('div');
            meta.className = 'cza-mail__history-meta';

            var subjectEl = document.createElement('strong');
            subjectEl.className = 'cza-mail__history-subject';
            subjectEl.textContent = item.subject || '(empty subject)';
            meta.appendChild(subjectEl);

            var timeEl = document.createElement('span');
            timeEl.className = 'cza-mail__history-time';
            timeEl.textContent = String(item.saved_at || '').replace('T', ' ').slice(0, 19);
            meta.appendChild(timeEl);

            if (item.excerpt) {
                var excerptEl = document.createElement('span');
                excerptEl.className = 'cza-mail__history-excerpt';
                excerptEl.textContent = item.excerpt;
                meta.appendChild(excerptEl);
            }

            var restore = document.createElement('button');
            restore.type = 'button';
            restore.className = 'cza-btn cza-btn--sm';
            restore.textContent = 'Restore';
            restore.setAttribute('data-cz-mail-history-restore', item.id);
            restore.addEventListener('click', function () { restoreSnapshot(item.id); });

            row.appendChild(meta);
            row.appendChild(restore);
            historyList.appendChild(row);
        });
    }

    function restoreSnapshot(id) {
        if (!config.restoreUrl || !id) { return; }
        if (typeof window.confirm === 'function'
            && !window.confirm('Restore this snapshot? The current wording is saved to History first, so this stays reversible.')) {
            return;
        }
        setHistoryStatus('Restoring…', false);

        fetch(config.restoreUrl.replace('ID', encodeURIComponent(id)), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': config.csrf || '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ confirm: true })
        }).then(function (response) {
            return response.json().then(function (data) {
                return { ok: response.ok, data: data || {} };
            }, function () {
                return { ok: response.ok, data: {} };
            });
        }).then(function (result) {
            if (!result.ok || !result.data.success) {
                setHistoryStatus((result.data && result.data.message) || 'The snapshot could not be restored.', true);
                if (result.data && result.data.items) { renderHistory(result.data.items); }
                return;
            }
            setHistoryStatus(result.data.message || 'Snapshot restored.', false);
            if (window.location && typeof window.location.reload === 'function') {
                window.location.reload();
            }
        }).catch(function () {
            setHistoryStatus('The snapshot could not be restored. Check your connection and try again.', true);
        });
    }

    if (historyButton) {
        historyButton.addEventListener('click', function () {
            if (historyPanel) { historyPanel.hidden = false; }
            loadHistory();
        });
    }
    if (closeHistoryButton) {
        closeHistoryButton.addEventListener('click', function () {
            if (historyPanel) { historyPanel.hidden = true; }
        });
    }
    if (historyPanel) {
        historyPanel.addEventListener('click', function (event) {
            if (event.target === historyPanel) { historyPanel.hidden = true; }
        });
    }
    if (document.addEventListener) {
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && historyPanel && !historyPanel.hidden) {
                historyPanel.hidden = true;
            }
        });
    }

    /* ── reset asks before it flips the custom flag back ─────────────── */

    var resetForm = root.querySelector('[data-cz-mail-reset]');
    if (resetForm) {
        resetForm.addEventListener('submit', function (event) {
            if (!window.confirm('Use the built-in design again? Your wording stays stored but is no longer sent.')) {
                event.preventDefault();
            }
        });
    }

    /* ── start in Blocks mode, parsed from the posted/saved textarea ─── */

    renderFieldChips();
    if (message) {
        blocks = parseBlocks(message.value);
        setMode('blocks');
    }
    checkUnresolved();
})();
