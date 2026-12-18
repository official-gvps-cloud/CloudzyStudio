(function () {
    'use strict';

    var root = document.getElementById('cza-page-builder');
    var tour = root && root.querySelector('[data-cz-tour]');
    if (!tour) { return; }

    var key = 'cloudzy-studio.website-tour.v1';
    var steps = [
        { target: '[data-cz-device-toggle]', title: 'Check every screen size', description: 'Switch between desktop, tablet and mobile canvas widths. Narrow canvases can scroll horizontally.' },
        { target: '[data-cz-preview-toggle]', title: 'Edit or preview', description: 'Edit mode lets you select and change content. Preview mode shows the page without editing controls.' },
        { target: '[data-cz-panel="templates"]', title: 'Start with a template', description: 'Replace the page with a starter or append its sections. Both actions can be undone.' },
        { target: '[data-cz-canvas-wrap]', title: 'Edit on the canvas', description: 'Select content on the page, or use the inspector and Layers panel to make focused changes.' },
        { target: '[data-cz-save]', title: 'Save when ready', description: 'Changes remain a draft until you save the homepage.' }
    ];

    var stepLabel = tour.querySelector('[data-cz-tour-step]');
    var title = tour.querySelector('[data-cz-tour-title]');
    var description = tour.querySelector('[data-cz-tour-description]');
    var nextButton = tour.querySelector('[data-cz-tour-next]');
    var skipButton = tour.querySelector('[data-cz-tour-skip]');
    var spotlight = tour.querySelector('[data-cz-tour-spotlight]');
    var connector = tour.querySelector('[data-cz-tour-connector]');
    var connectorPath = tour.querySelector('[data-cz-tour-connector-path]');
    var card = tour.querySelector('[data-cz-tour-card]');
    var index = 0;
    var highlighted = null;
    var originalDescribedBy = null;
    var returnFocus = document.activeElement;

    function setConnectorHidden(hidden) {
        if (!connector) { return; }
        if (hidden) { connector.setAttribute('hidden', ''); }
        else { connector.removeAttribute('hidden'); }
    }

    function markSeen() {
        try { window.localStorage.setItem(key, '1'); } catch (error) { /* storage may be disabled */ }
    }

    function clearHighlight() {
        if (highlighted) {
            highlighted.classList.remove('cza-tour-target');
            if (originalDescribedBy !== null) { highlighted.setAttribute('aria-describedby', originalDescribedBy); }
            else { highlighted.removeAttribute('aria-describedby'); }
        }
        highlighted = null;
        originalDescribedBy = null;
        if (spotlight) { spotlight.hidden = true; }
        setConnectorHidden(true);
    }

    function positionSpotlight() {
        if (!spotlight || !highlighted || typeof highlighted.getBoundingClientRect !== 'function') { return; }
        var rect = highlighted.getBoundingClientRect();
        if (!rect.width || !rect.height) { spotlight.hidden = true; setConnectorHidden(true); return; }
        var left = Math.max(4, rect.left - 6);
        var top = Math.max(4, rect.top - 6);
        var right = Math.min(window.innerWidth - 4, rect.right + 6);
        var bottom = Math.min(window.innerHeight - 4, rect.bottom + 6);
        if (right <= left || bottom <= top) { spotlight.hidden = true; return; }
        spotlight.style.left = left + 'px';
        spotlight.style.top = top + 'px';
        spotlight.style.width = (right - left) + 'px';
        spotlight.style.height = (bottom - top) + 'px';
        spotlight.hidden = false;
        positionConnector(rect);
    }

    function positionConnector(targetRect) {
        if (!connector || !connectorPath || !card || typeof card.getBoundingClientRect !== 'function') { return; }
        var cardRect = card.getBoundingClientRect();
        if (!cardRect.width || !cardRect.height) { setConnectorHidden(true); return; }
        var cardX = cardRect.left + cardRect.width / 2;
        var cardY = cardRect.top + cardRect.height / 2;
        var endX = targetRect.left + targetRect.width / 2;
        var endY = targetRect.top + targetRect.height / 2;
        var startX = Math.max(cardRect.left + 16, Math.min(endX, cardRect.right - 16));
        var startY = Math.max(cardRect.top + 16, Math.min(endY, cardRect.bottom - 16));
        var dx = endX - cardX;
        var dy = endY - cardY;
        if (Math.abs(dx) > Math.abs(dy)) {
            startX = dx > 0 ? cardRect.right : cardRect.left;
            startY = Math.max(cardRect.top + 16, Math.min(endY, cardRect.bottom - 16));
        } else {
            startY = dy > 0 ? cardRect.bottom : cardRect.top;
            startX = Math.max(cardRect.left + 16, Math.min(endX, cardRect.right - 16));
        }
        if (Math.hypot(endX - startX, endY - startY) < 24) { setConnectorHidden(true); return; }
        connectorPath.setAttribute('d', 'M ' + startX + ' ' + startY + ' L ' + endX + ' ' + endY);
        setConnectorHidden(false);
    }

    function close() {
        clearHighlight();
        tour.hidden = true;
        markSeen();
        if (returnFocus && typeof returnFocus.focus === 'function') { returnFocus.focus(); }
    }

    function showStep() {
        clearHighlight();
        while (index < steps.length) {
            var step = steps[index];
            var target = root.querySelector(step.target);
            if (target) {
                highlighted = target;
                originalDescribedBy = highlighted.getAttribute('aria-describedby');
                var describedBy = [originalDescribedBy, 'cza-tour-title', 'cza-tour-description'].filter(Boolean).join(' ');
                highlighted.setAttribute('aria-describedby', describedBy);
                highlighted.classList.add('cza-tour-target');
                if (typeof highlighted.scrollIntoView === 'function') {
                    highlighted.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'auto' });
                }
                if (typeof highlighted.getBoundingClientRect !== 'function') {
                    clearHighlight();
                    index += 1;
                    continue;
                }
                var targetRect = highlighted.getBoundingClientRect();
                if (!targetRect.width || !targetRect.height) {
                    clearHighlight();
                    index += 1;
                    continue;
                }
                stepLabel.textContent = 'Step ' + (index + 1) + ' of ' + steps.length;
                title.textContent = step.title;
                description.textContent = step.description;
                nextButton.textContent = index === steps.length - 1 ? 'Finish' : 'Next';
                positionSpotlight();
                return;
            }
            index += 1;
        }
        close();
    }

    function advance() {
        if (index >= steps.length - 1) { close(); return; }
        index += 1;
        showStep();
    }

    function repositionSpotlight() {
        if (tour.hidden || !highlighted) { return; }
        positionSpotlight();
    }

    window.addEventListener('resize', repositionSpotlight);
    window.addEventListener('scroll', repositionSpotlight, true);

    nextButton.addEventListener('click', advance);
    skipButton.addEventListener('click', close);
    tour.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        }
    });

    var alreadySeen = false;
    try { alreadySeen = window.localStorage.getItem(key) === '1'; } catch (error) { alreadySeen = false; }
    if (!alreadySeen) {
        tour.hidden = false;
        showStep();
        skipButton.focus();
    }
}());
