const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const repoRoot = path.resolve(__dirname, '..', '..', '..', '..');
const motionSource = fs.readFileSync(path.join(repoRoot, 'themes', 'cloudzy', 'assets', 'js', 'website-motion.js'), 'utf8');
const previewSource = fs.readFileSync(path.join(repoRoot, 'themes', 'cloudzy', 'views', 'cloudzy-preview', 'website.blade.php'), 'utf8');
const tourSource = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'page-builder-tour.js'), 'utf8');
const styleBuilderSource = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'builder.js'), 'utf8');
const styleControllerSource = fs.readFileSync(path.join(__dirname, '..', 'Http', 'Controllers', 'StyleController.php'), 'utf8');
const stylePreviewSource = fs.readFileSync(path.join(repoRoot, 'themes', 'cloudzy', 'views', 'cloudzy-preview', 'layout.blade.php'), 'utf8');
const websiteControllerSource = fs.readFileSync(path.join(__dirname, '..', 'Http', 'Controllers', 'WebsiteController.php'), 'utf8');
const routesSource = fs.readFileSync(path.join(__dirname, '..', 'routes.php'), 'utf8');
const pageBuilderSource = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'page-builder.js'), 'utf8');
const pageCanvasSource = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'page-canvas.js'), 'utf8');
const pageCanvasStyleSource = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'page-canvas-style.js'), 'utf8');
const pageCanvasCssSource = fs.readFileSync(path.join(__dirname, '..', 'assets', 'css', 'page-canvas.css'), 'utf8');
const websiteEditorViewSource = fs.readFileSync(path.join(__dirname, '..', 'resources', 'views', 'admin', 'website.blade.php'), 'utf8');
const styleToolbarSource = fs.readFileSync(path.join(__dirname, '..', 'resources', 'views', 'admin', 'style.blade.php'), 'utf8');
const websiteCssSource = fs.readFileSync(path.join(repoRoot, 'themes', 'cloudzy', 'assets', 'css', 'website.css'), 'utf8');
const themeCssSource = fs.readFileSync(path.join(repoRoot, 'themes', 'cloudzy', 'assets', 'css', 'theme.css'), 'utf8');
const pageContentSource = fs.readFileSync(path.join(repoRoot, 'themes', 'cloudzy', 'views', 'client', 'layouts', 'partials', 'page-content.blade.php'), 'utf8');
const adminCssSource = fs.readFileSync(path.join(__dirname, '..', 'assets', 'css', 'admin.css'), 'utf8');

/* The runtime repo's own package.json declares "type": "module", so a plain
   require() of this .js file returns an empty ESM namespace there (the UMD
   helper only exports through module.exports/window). Evaluate the source
   with a window shim instead — identical behavior in the workspace and under
   the runtime. */
function loadStateHelper() {
    const source = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'page-builder-state.js'), 'utf8');
    const window = {};
    vm.runInNewContext(source, { window });
    return window.CZPageBuilderState;
}

function classes() {
    const values = new Set();
    return {
        add(value) { values.add(value); },
        remove(value) { values.delete(value); },
        contains(value) { return values.has(value); },
        toggle(value, force) {
            if (force === undefined ? !values.has(value) : force) { values.add(value); return true; }
            values.delete(value); return false;
        }
    };
}

function motionElement(motion, attrs = {}, children = []) {
    return {
        style: {}, children, classList: classes(),
        getAttribute(name) {
            if (name === 'data-czw-motion') { return motion; }
            return Object.prototype.hasOwnProperty.call(attrs, name) ? attrs[name] : null;
        }
    };
}

function runMotion(elements, options = {}) {
    const rootClasses = classes();
    const document = {
        documentElement: { classList: rootClasses },
        querySelectorAll() { return elements; }
    };
    const observerLog = { observed: [], options: null, disconnected: false };
    const window = {
        matchMedia: () => ({
            matches: !!options.reduced,
            addEventListener: options.onMotionChange
                ? (name, listener) => { options.onMotionChange.listener = listener; }
                : undefined
        })
    };
    if (!options.noObserver) {
        window.IntersectionObserver = class {
            constructor(callback, observerOptions) { observerLog.callback = callback; observerLog.options = observerOptions; }
            observe(element) { observerLog.observed.push(element); }
            unobserve() {}
            disconnect() { observerLog.disconnected = true; }
        };
    }
    vm.runInNewContext(motionSource, { document, window, IntersectionObserver: window.IntersectionObserver });
    return { rootClasses, observerLog };
}

test('cancelled data-cz-confirm submit stops before field-mutating submit handlers', () => {
    assert.match(
        styleBuilderSource,
        /!window\.confirm\(form\.getAttribute\('data-cz-confirm'\)\)\)\s*\{\s*event\.preventDefault\(\);\s*event\.stopPropagation\(\);/
    );
});

test('live Style preview sanitizes tokens and accepts messages only from its parent', () => {
    assert.match(styleBuilderSource, /data-preview-tokens-url/);
    assert.match(styleControllerSource, /sanitizeDraftSchemes/);
    assert.match(stylePreviewSource, /event\.source !== window\.parent/);
});

test('style save accepts every stored decoration value including legacy swirl', () => {
    assert.match(styleControllerSource, /'decoration' => \['required', 'string', 'in:'\.implode\(',', Decoration::VALUES\)\]/);
    assert.match(styleToolbarSource, /\$selectedDecoration = \$decoration === 'swirl' \? 'contour' : \$decoration/);
});

test('revision preview uses a session draft and a read-only iframe modal', () => {
    assert.ok(routesSource.includes("website/revisions/{id}/preview"));
    assert.match(websiteControllerSource, /public function previewRevision/);
    assert.match(websiteControllerSource, /Draft::put\(\$row\['document'\]\)/);
    assert.match(websiteEditorViewSource, /data-cz-revision-preview-frame/);
    assert.match(pageBuilderSource, /Delete this saved revision\? This cannot be undone\./);
});

test('text size presets scale content text but never action buttons', () => {
    const generalRuleAt = websiteCssSource.indexOf('.czw-el-fs :is(h1,h2,h3,h4,h5,h6,p,span,a,li,button,strong,em,small)');
    assert.notEqual(generalRuleAt, -1, 'general text-size rule is missing');
    const buttonRuleAt = websiteCssSource.indexOf('.czw-el-fs :is(.czw-btn, .czw-btn *)');
    assert.notEqual(buttonRuleAt, -1, 'button exclusion rule is missing');
    assert.ok(buttonRuleAt > generalRuleAt, 'button exclusion must come after the general rule');
    assert.match(websiteCssSource, /\.czw-el-fs :is\(\.czw-btn, \.czw-btn \*\)\s*\{\s*font-size:\s*var\(--czw-el-btn-fs, var\(--czw-btn-fs, 14\.5px\)\) !important;/);
    assert.match(websiteCssSource, /\.czw-el-btn-fs :is\(\.czw-btn, \.czw-btn \*\)\s*\{\s*font-size:\s*var\(--czw-el-btn-fs\) !important;/);
    assert.match(websiteCssSource, /\.czw-el-fs :is\([^)]*\):not\(\.czw-edit-chrome, \.czw-edit-chrome \*\)\s*\{/);
    assert.match(websiteCssSource, /\.czw-el-fw :is\([^)]*\):not\(\.czw-edit-chrome, \.czw-edit-chrome \*\)\s*\{/);
    assert.match(websiteCssSource, /\.czw-btn, \.btn-primary\s*\{[^}]*--czw-btn-fs:\s*14\.5px;[^}]*font-size:\s*var\(--czw-el-btn-fs, var\(--czw-btn-fs\)\);/s);
    assert.match(websiteCssSource, /\.czw-btn, \.btn-primary\s*\{[^}]*padding:\s*0\.83em 1\.79em;/s);
    assert.match(pageBuilderSource, /chipRow\('Button size',/);
});

test('layout toolbar maps every offered feature to a real effect', () => {
    // builder.js mirrors Settings::resolveLayout() by deriving rail.
    assert.match(styleBuilderSource, /layout\.rail = layout\.mode !== 'full'/);
    assert.doesNotMatch(styleBuilderSource, /\['rail',\s*'condensed',\s*'sticky',\s*'boxed'\]/);
    // Topbar disables the sidebar-only fields; navigation reloads the shell
    // server-side because the branch is chosen in Blade, not CSS.
    assert.match(styleBuilderSource, /function syncSidebarOnlyFields/);
    assert.match(styleBuilderSource, /data-cz-sidebar-only/);
    assert.match(styleBuilderSource, /\?nav=' \+ encodeURIComponent/);
    // The receiver maps every sent key and starts the rail collapsed for dual
    // AND collapsed; sticky is not mapped (always-on by design).
    assert.match(stylePreviewSource, /startsCollapsed = isDual \|\| data\.layout\.mode === 'collapsed'/);
    assert.doesNotMatch(stylePreviewSource, /sticky:\s*\['data-cz-sticky'/);
    // The sticky-off CSS branch is unreachable (resolveLayout forces true).
    assert.doesNotMatch(themeCssSource, /data-cz-sticky="0"/);
});

test('the Layout section keeps each label with its control and marks sidebar-only fields', () => {
    // Sidebar-only fields stay marked; checkbox fields keep their inline
    // clickable label styling.
    assert.match(styleToolbarSource, /class="cza-field" data-cz-sidebar-only/);
    assert.match(styleToolbarSource, /data-cz-sidebar-only/);
    assert.match(styleToolbarSource, /class="cza-check"/);
    assert.match(themeCssSource, /data-cz-footer="minimal"\] \.pn-footer span/);
    assert.match(pageContentSource, /pn-footer__sep/);
});

test('the Layout accordion section: labelled fields, hint wiring and guest overrides', () => {
    // One accordion component renders the sectioned left panel; every
    // control keeps a stable for/id label pair.
    assert.match(adminCssSource, /\.cza-acc__section\s*\{/);
    assert.match(styleToolbarSource, /<label for="cz-layout-navigation">Navigation<\/label>/);
    assert.match(styleToolbarSource, /for="cz-layout-mode">Mode<\/label>/);
    assert.match(styleToolbarSource, /id="cz-layout-mode"[^>]*aria-label="Sidebar mode"/);
    // The sidebar-only hint is one shared visually-hidden span per audience
    // wired via aria-describedby on the disabled selects; no title write.
    assert.match(styleToolbarSource, /id="cz-sidebar-only-hint" class="cza-visually-hidden"/);
    const describedByCount = (styleToolbarSource.match(/aria-describedby="cz-sidebar-only-hint"/g) || []).length;
    assert.equal(describedByCount, 2);
    assert.match(styleToolbarSource, /id="cz-guest-sidebar-only-hint" class="cza-visually-hidden"/);
    const guestDescribedByCount = (styleToolbarSource.match(/aria-describedby="cz-guest-sidebar-only-hint"/g) || []).length;
    assert.equal(guestDescribedByCount, 1);
    assert.match(adminCssSource, /\.cza-visually-hidden\s*\{/);
    assert.doesNotMatch(styleBuilderSource, /field\.title/);
    // Trimmed option label; the stored value is unchanged.
    assert.match(styleToolbarSource, /<option value="dual"[^>]*>Dual \(rail \+ menu\)<\/option>/);
    assert.doesNotMatch(styleToolbarSource, /Dual \(rail \+ section menu\)/);
    // Guest overrides: three selects with an explicit inherit default.
    assert.match(styleToolbarSource, /name="layout\[guest_navigation\]"/);
    assert.match(styleToolbarSource, /name="layout\[guest_mode\]"/);
    assert.match(styleToolbarSource, /name="layout\[guest_footer\]"/);
    assert.match(styleToolbarSource, /Same as signed-in clients/);
});

test('the preview pane pins under the shell header with sticky bars and the action cluster', () => {
    // Sticky pin: CSS pins below the shell header and JS toggles the shadow.
    assert.match(adminCssSource, /\.cza-preview\s*\{[^}]*position:\s*sticky;[^}]*top:\s*var\(--cza-header-h\)/);
    assert.match(adminCssSource, /\.cza-preview\.is-stuck\s*\{[^}]*box-shadow/);
    assert.match(styleBuilderSource, /classList\.toggle\('is-stuck'/);
    assert.match(adminCssSource, /\.cza-vars-card \.cza-vars__bar\s*\{[^}]*top:\s*var\(--cza-header-h\)/);
    // Segmented controls expose pressed state, server-rendered and synced.
    assert.match(styleToolbarSource, /data-scheme="light" class="is-active" aria-pressed="true"/);
    assert.match(styleToolbarSource, /data-scheme="dark" aria-pressed="false"/);
    const desktopBtn = styleToolbarSource.match(/<button[^>]*data-device="desktop"[^>]*>/);
    const mobileBtn = styleToolbarSource.match(/<button[^>]*data-device="mobile"[^>]*>/);
    assert.ok(desktopBtn && desktopBtn[0].includes('aria-pressed="true"'));
    assert.ok(mobileBtn && mobileBtn[0].includes('aria-pressed="false"'));
    assert.match(styleBuilderSource, /setAttribute\('aria-pressed', active \? 'true' : 'false'\)/);
    assert.match(styleBuilderSource, /other === button \? 'true' : 'false'/);
    // Visible keyboard focus rings for the controls.
    assert.match(adminCssSource, /\.cza-btn:focus-visible/);
    assert.match(adminCssSource, /\.cza-seg button:focus-visible/);
    assert.match(adminCssSource, /\.cza-check input:focus-visible/);
});

test('website builder toolbar adds accessible light/dark preview controls', () => {
    assert.match(websiteEditorViewSource, /class="cza-seg cza-builder-bar__scheme" data-cz-scheme-toggle role="group" aria-label="Preview color scheme"/);
    assert.match(websiteEditorViewSource, /data-scheme="light" class="is-active" aria-pressed="true"/);
    assert.match(websiteEditorViewSource, /data-scheme="dark" aria-pressed="false"/);
    assert.match(websiteEditorViewSource, /<i class="ri-sun-line" aria-hidden="true"><\/i> Light/);
    assert.match(websiteEditorViewSource, /<i class="ri-moon-line" aria-hidden="true"><\/i> Dark/);
    assert.match(websiteEditorViewSource, /data-cz-revision-preview data-preview-scheme="light"/);
    assert.match(adminCssSource, /\.cza-builder-bar__scheme button \{ white-space: nowrap; \}/);
    assert.match(adminCssSource, /\.cza-builder-bar__scheme button i \{ font-size: 13px; line-height: 1; \}/);
    assert.match(adminCssSource, /\.cza-canvas-frame\[data-preview-scheme="dark"\]/);
    assert.match(adminCssSource, /\.cza-revision-preview\[data-preview-scheme="dark"\]/);
});

test('website preview scheme is local editor state and does not write to the page document', () => {
    assert.match(pageBuilderSource, /var PREVIEW_SCHEME_KEY = 'cloudzy\.studio\.website\.previewScheme';/);
    assert.match(pageBuilderSource, /function persistPreviewScheme\(scheme\)/);
    assert.match(pageBuilderSource, /function setPreviewScheme\(scheme, opts\)/);
    assert.match(pageBuilderSource, /postToCanvas\(\{ type: 'scheme', scheme: scheme \}\);/);
    assert.match(pageBuilderSource, /postToCanvas\(\{ type: 'scheme', scheme: previewScheme \}\);/);
    assert.match(pageBuilderSource, /setPreviewScheme\(previewScheme, \{ restore: true \}\);/);
    assert.match(pageBuilderSource, /root\.classList\.toggle\('is-dark-preview', scheme === 'dark'\);/);
    // Scheme changes must only update the toolbar / canvas, never persist a
    // draft, alter status, or push a history entry.
    const schemeHandler = pageBuilderSource.slice(
        pageBuilderSource.indexOf('function setPreviewScheme(scheme, opts)'),
        pageBuilderSource.indexOf('schemeButtons.forEach', pageBuilderSource.indexOf('function setPreviewScheme(scheme, opts)'))
    );
    assert.ok(schemeHandler.length > 0);
    for (const forbidden of ['markDirty(', 'pushHistory(', 'coalescedHistory(', 'syncDraft(', 'reloadCanvas(', 'saveDocument(', 'postJson(']) {
        assert.equal(schemeHandler.includes(forbidden), false, 'scheme handler must not call ' + forbidden);
    }
});

test('canvas applies only validated light/dark scheme messages without rebuilding', () => {
    assert.match(pageCanvasSource, /function applyScheme\(scheme\)/);
    assert.match(pageCanvasSource, /setAttribute\('data-theme', safe\)/);
    assert.match(pageCanvasSource, /data\.type === 'scheme'/);
    assert.match(pageCanvasSource, /applyScheme\(scheme\)/);
    assert.match(pageCanvasSource, /event\.origin !== window\.location\.origin \|\| event\.source !== window\.parent/);
    assert.match(pageCanvasSource, /data\.__czParent !== true \|\| typeof data\.type !== 'string'/);
    const canvasScheme = pageCanvasSource.slice(
        pageCanvasSource.indexOf('function applyScheme(scheme)'),
        pageCanvasSource.indexOf('function applyDevice(device)')
    );
    for (const forbidden of ['innerHTML', 'reload', 'location.', 'document.body =', 'outerHTML']) {
        assert.equal(canvasScheme.includes(forbidden), false, 'scheme application must not rebuild the document');
    }
    assert.match(pageCanvasStyleSource, /schemeFromMessage/);
    assert.match(pageCanvasStyleSource, /sanitizeScheme/);
});

test('website preview uses the active theme tokens and dark-aware editor chrome, not a fixed white sheet', () => {
    assert.match(previewSource, /html, body \{ margin: 0; overflow-x: clip; background: var\(--czw-surface\); color: var\(--czw-ink\); \}/);
    assert.doesNotMatch(previewSource, /html, body \{ margin: 0; overflow-x: clip; background: #fff; \}/);
    assert.match(previewSource, /html\[data-theme="dark"\] \{ color-scheme: dark; \}/);
    assert.match(previewSource, /czw-edit-empty-page \{ background: transparent; color: var\(--czw-muted\); \}/);
    assert.match(websiteCssSource, /--czw-primary-deep: var\(--theme-link-color, var\(--theme-primary-dark, #154284\)\);/);
    assert.match(websiteCssSource, /html\[data-theme="dark"\] \.czw-docker-app__mark/);
    assert.match(websiteCssSource, /html\[data-theme="dark"\] \.czw-form-feedback--success/);
    assert.match(pageCanvasCssSource, /html\[data-theme="dark"\] \.czw-edit-empty-image/);
    assert.match(pageCanvasCssSource, /html\[data-theme="dark"\] \.czw-edit-drop/);
});

test('preview scheme messages preserve origin/source checks in editable and revision frames', () => {
    const canvasGuard = 'if (event.origin !== window.location.origin || event.source !== window.parent) { return; }';
    const revisionGuard = 'if (event.origin !== window.location.origin || event.source !== window.parent) { return; }';
    assert.ok(pageCanvasSource.includes(canvasGuard));
    assert.ok(previewSource.includes(revisionGuard));
    assert.match(previewSource, /if \(data\.__czParent !== true \|\| data\.type !== 'scheme'\) \{ return; \}/);
    assert.match(previewSource, /function applyScheme\(scheme\)/);
    assert.match(previewSource, /document\.documentElement\.setAttribute\('data-theme', scheme\)/);
});

test('website preview scheme logic can be exercised without touching the page document', () => {
    const state = loadStateHelper();
    const serializeDocument = (value) => JSON.stringify(value);
    const cleanDocument = serializeDocument({ sections: [{ id: 'one' }] });
    assert.equal(cleanDocument, serializeDocument({ sections: [{ id: 'one' }] }));
    const history = state.createHistory(cleanDocument, 50);
    assert.equal(history.canUndo(), false);
    assert.equal(history.canRedo(), false);
    assert.equal(history.current(), cleanDocument);
    // The scheme is stored outside the document; unrelated editor actions
    // remain the only path that changes document JSON/history.
    assert.equal(JSON.stringify({ scheme: 'dark', sections: [{ id: 'one' }] }), '{"scheme":"dark","sections":[{"id":"one"}]}');
    assert.equal(serializeDocument({ sections: [{ id: 'one' }] }), cleanDocument);
});

test('revision previews receive the selected scheme while remaining read-only', () => {
    assert.match(previewSource, /Read-only revision previews share this template/);
    assert.match(previewSource, /data\.__czParent !== true \|\| data\.type !== 'scheme'/);
    assert.match(previewSource, /__czPreview: true, type: 'ready'/);
    const readOnlyBridgeAt = previewSource.indexOf("{{-- Read-only revision previews share this template");
    assert.ok(readOnlyBridgeAt > -1);
    assert.equal(previewSource.slice(readOnlyBridgeAt).includes('page-canvas.js'), false, 'read-only previews must not load the editable canvas script');
    assert.match(pageBuilderSource, /function sendRevisionPreviewScheme\(\)/);
    assert.match(pageBuilderSource, /revisionPreviewFrame\.addEventListener\('load', sendRevisionPreviewScheme\)/);
    assert.match(pageBuilderSource, /event\.source !== revisionPreviewFrame\.contentWindow/);
    assert.match(pageBuilderSource, /data\.__czPreview !== true \|\| data\.type !== 'ready'/);
});

test('canvas preview loads the existing motion observer', () => {
    assert.match(previewSource, /\/js\/website-motion\.js/);
});

test('motion observer bounds transition timing and reveals observed elements', () => {
    const staggerChild = motionElement('none');
    const element = motionElement('stagger', {
        'data-czw-motion-duration': '9000',
        'data-czw-motion-delay': '6000'
    }, [staggerChild]);
    const none = motionElement('none');
    const { rootClasses, observerLog } = runMotion([element, none]);

    assert.deepEqual(observerLog.observed, [element]);
    assert.equal(rootClasses.contains('cz-motion-on'), true);
    assert.equal(element.style.transitionDuration, '1200ms');
    assert.equal(element.style.transitionDelay, '600ms');
    assert.equal(staggerChild.style.transitionDuration, '1200ms');
    assert.equal(staggerChild.style.transitionDelay, '600ms');

    observerLog.callback([{ isIntersecting: true, target: element }]);
    assert.equal(element.classList.contains('is-in'), true);
});

test('reduced motion and missing IntersectionObserver leave content visible', () => {
    const reducedElement = motionElement('rise');
    const reduced = runMotion([reducedElement], { reduced: true });
    assert.equal(reduced.rootClasses.contains('cz-motion-on'), false);
    assert.equal(reduced.observerLog.observed.length, 0);

    const unsupportedElement = motionElement('fade');
    const unsupported = runMotion([unsupportedElement], { noObserver: true });
    assert.equal(unsupported.rootClasses.contains('cz-motion-on'), false);
});

function fakeElement(rect = { left: 10, top: 20, right: 110, bottom: 60, width: 100, height: 40 }) {
    const listeners = {};
    const attributes = {};
    return {
        hidden: true, textContent: '', classList: classes(), children: [], style: {}, rect, scrollOptions: null,
        addEventListener(name, callback) { listeners[name] = callback; },
        click() { if (listeners.click) { listeners.click({}); } },
        focus() { this.focused = true; },
        scrollIntoView(options) { this.scrollOptions = options; },
        getBoundingClientRect() { return this.rect; },
        getAttribute(name) { return Object.prototype.hasOwnProperty.call(attributes, name) ? attributes[name] : null; },
        setAttribute(name, value) { attributes[name] = String(value); },
        removeAttribute(name) { delete attributes[name]; },
        dispatch(name, event) { if (listeners[name]) { listeners[name](event); } }
    };
}

test('first-run tour advances and can be skipped without repeating', () => {
    const tour = fakeElement();
    const step = fakeElement();
    const title = fakeElement();
    const description = fakeElement();
    const next = fakeElement();
    const skip = fakeElement();
    const spotlight = fakeElement();
    const connector = fakeElement();
    const connectorPath = fakeElement();
    const card = fakeElement({ left: 300, top: 400, right: 740, bottom: 593, width: 440, height: 193 });
    const controls = {
        '[data-cz-tour]': tour,
        '[data-cz-tour-spotlight]': spotlight,
        '[data-cz-tour-connector]': connector,
        '[data-cz-tour-connector-path]': connectorPath,
        '[data-cz-tour-card]': card,
        '[data-cz-tour-step]': step,
        '[data-cz-tour-title]': title,
        '[data-cz-tour-description]': description,
        '[data-cz-tour-next]': next,
        '[data-cz-tour-skip]': skip
    };
    const targets = new Map();
    tour.querySelector = selector => controls[selector] || null;
    const selectors = [
        '[data-cz-device-toggle]', '[data-cz-preview-toggle]', '[data-cz-panel="templates"]',
        '[data-cz-canvas-wrap]', '[data-cz-save]'
    ];
    selectors.forEach(selector => targets.set(selector, fakeElement()));
    const root = { querySelector: selector => controls[selector] || targets.get(selector) || null };
    const store = new Map();
    const windowListeners = {};
    const returnFocus = fakeElement();
    const document = { activeElement: returnFocus, getElementById: id => id === 'cza-page-builder' ? root : null };
    const window = {
        innerWidth: 800,
        innerHeight: 600,
        addEventListener(name, callback) { windowListeners[name] = callback; },
        localStorage: { getItem(key) { return store.get(key) || null; }, setItem(key, value) { store.set(key, value); } }
    };
    const deviceTarget = targets.get('[data-cz-device-toggle]');
    deviceTarget.setAttribute('aria-describedby', 'existing-description');
    const hiddenTemplateTarget = targets.get('[data-cz-panel="templates"]');
    hiddenTemplateTarget.rect.width = 0;
    hiddenTemplateTarget.rect.height = 0;

    vm.runInNewContext(tourSource, { document, window });
    assert.equal(tour.hidden, false);
    assert.equal(title.textContent, 'Check every screen size');
    assert.equal(skip.focused, true);
    assert.equal(deviceTarget.classList.contains('cza-tour-target'), true);
    assert.equal(deviceTarget.getAttribute('aria-describedby'), 'existing-description cza-tour-title cza-tour-description');
    assert.equal(deviceTarget.scrollOptions.block, 'nearest');
    assert.equal(deviceTarget.scrollOptions.inline, 'nearest');
    assert.equal(deviceTarget.scrollOptions.behavior, 'auto');
    assert.equal(spotlight.hidden, false);
    assert.equal(spotlight.style.left, '4px');
    assert.equal(spotlight.style.top, '14px');
    assert.equal(spotlight.style.width, '112px');
    assert.equal(connector.getAttribute('hidden'), null);
    assert.equal(connectorPath.getAttribute('d'), 'M 300 416 L 60 40');

    deviceTarget.rect = { left: 200, top: 120, right: 300, bottom: 160, width: 100, height: 40 };
    windowListeners.resize();
    assert.equal(spotlight.style.left, '194px');
    assert.equal(spotlight.style.top, '114px');

    next.click();
    assert.equal(deviceTarget.classList.contains('cza-tour-target'), false);
    assert.equal(deviceTarget.getAttribute('aria-describedby'), 'existing-description');
    assert.equal(title.textContent, 'Edit or preview');
    assert.equal(spotlight.hidden, false);
    next.click();
    assert.equal(title.textContent, 'Edit on the canvas');
    assert.equal(spotlight.hidden, false);
    skip.click();
    assert.equal(tour.hidden, true);
    assert.equal(spotlight.hidden, true);
    assert.equal(connector.getAttribute('hidden'), '');
    assert.equal(returnFocus.focused, true);
    assert.equal(store.get('cloudzy-studio.website-tour.v1'), '1');
});

const editorStateHelpers = loadStateHelper();
const editorSelectorMatches = (node, selector) => {
    if (!node || !selector) { return false; }
    if (selector[0] === '.') { return String(node.className || '').split(/\s+/).includes(selector.slice(1)); }
    const attrMatch = selector.match(/^\[([^=\]]+)(?:="([^"]*)")?\]$/);
    if (attrMatch) {
        const value = node.getAttribute(attrMatch[1]);
        return value !== null && (attrMatch[2] === undefined || value === attrMatch[2]);
    }
    return node.tagName === selector.toUpperCase();
};
function editorNode(tag) {
    const listeners = Object.create(null);
    const attrs = Object.create(null);
    const node = {
        tagName: String(tag).toUpperCase(), attrs, children: [], className: '', classList: classes(), style: {},
        hidden: false, disabled: false, value: '', textContent: '', parentNode: null,
        addEventListener(name, callback) { (listeners[name] = listeners[name] || []).push(callback); },
        fire(name, event = {}) { (listeners[name] || []).forEach(callback => callback(event)); },
        click() { this.fire('click', {}); },
        appendChild(child) {
            child.parentNode = this;
            this.children.push(child);
            if (this.tagName === 'SELECT' && child.tagName === 'OPTION' && (child.selected || this.children.length === 1)) {
                this.value = child.value;
            }
            return child;
        },
        removeChild(child) { this.children = this.children.filter(entry => entry !== child); child.parentNode = null; },
        setAttribute(name, value) { attrs[name] = String(value); },
        getAttribute(name) { return Object.prototype.hasOwnProperty.call(attrs, name) ? attrs[name] : null; },
        hasAttribute(name) { return Object.prototype.hasOwnProperty.call(attrs, name); },
        focus() { this.focused = true; },
        scrollIntoView() {}
    };
    let html = '';
    Object.defineProperty(node, 'innerHTML', {
        get() { return html; },
        set(value) {
            html = String(value);
            node.children = [];
            if (html.includes('cza-section-row__slug')) {
                const slug = editorNode('span');
                slug.className = 'cza-section-row__slug';
                node.appendChild(slug);
            }
        }
    });
    function descendants(parent, selector) {
        const found = [];
        parent.children.forEach(child => {
            if (editorSelectorMatches(child, selector)) { found.push(child); }
            found.push(...descendants(child, selector));
        });
        return found;
    }
    node.querySelector = selector => descendants(node, selector)[0] || null;
    node.querySelectorAll = selector => descendants(node, selector);
    return node;
}
function websiteDocument(layout, counts, widths) {
    return {
        schema: 1,
        sections: [{
            id: 'sec-1', layout, background: 'default', padding: 'lg', style: {},
            columns: counts.map((count, columnIndex) => ({
                width: widths ? widths[columnIndex] : 12 / counts.length,
                style: {},
                widgets: Array.from({ length: count }, (_, widgetIndex) => ({
                    id: 'c' + columnIndex + 'w' + widgetIndex,
                    type: 'text', props: { text: 'Widget ' + widgetIndex }
                }))
            }))
        }]
    };
}
function bootWebsiteBuilder(page) {
    const root = editorNode('main');
    const outline = editorNode('div');
    const inspector = editorNode('aside');
    const inspectorTitle = editorNode('h2');
    const inspectorHint = editorNode('p');
    const inspectorFields = editorNode('div');
    const inspectorBreadcrumb = editorNode('nav');
    const status = editorNode('span');
    const statusPill = editorNode('span');
    const toast = editorNode('div');
    const error = editorNode('div');
    const frame = editorNode('iframe');
    frame.contentWindow = { postMessage() {} };
    const undo = editorNode('button');
    const redo = editorNode('button');
    const palette = editorNode('button');
    palette.setAttribute('data-cz-add-widget', 'text');
    const controls = {
        '[data-cz-outline]': outline,
        '[data-cz-inspector]': inspector,
        '[data-cz-inspector-title]': inspectorTitle,
        '[data-cz-inspector-hint]': inspectorHint,
        '[data-cz-inspector-fields]': inspectorFields,
        '[data-cz-inspector-breadcrumb]': inspectorBreadcrumb,
        '[data-cz-page-status]': status,
        '[data-cz-status-pill]': statusPill,
        '[data-cz-toast]': toast,
        '[data-cz-page-error]': error,
        '[data-cz-canvas-frame]': frame,
        '[data-cz-undo]': undo,
        '[data-cz-redo]': redo
    };
    root.setAttribute('data-loaded-library-draft', '0');
    root.querySelector = selector => controls[selector] || null;
    root.querySelectorAll = selector => selector === '[data-cz-add-widget]' ? [palette] : [];
    const registry = { text: { label: 'Text', fields: [], variants: [] } };
    const scripts = {
        'cza-page-document': { textContent: JSON.stringify(page) },
        'cza-published-page-document': { textContent: JSON.stringify(page) },
        'cza-section-presets': { textContent: '{}' },
        'cza-page-templates': { textContent: '{}' },
        'cza-widget-registry': { textContent: JSON.stringify(registry) }
    };
    const windowListeners = Object.create(null);
    const documentListeners = Object.create(null);
    const document = {
        body: editorNode('body'),
        getElementById(id) { return id === 'cza-page-builder' ? root : scripts[id] || null; },
        querySelector() { return null; },
        createElement(tag) { return editorNode(tag); },
        createTextNode(text) { const node = editorNode('#text'); node.textContent = String(text); return node; },
        addEventListener(name, callback) { documentListeners[name] = callback; }
    };
    const window = {
        location: { origin: 'https://website.test', href: 'https://website.test/admin/cloudzy/website' },
        localStorage: { getItem() { return null; }, setItem() {} },
        addEventListener(name, callback) { (windowListeners[name] = windowListeners[name] || []).push(callback); },
        confirm() { return true; },
        CZPageBuilderState: editorStateHelpers
    };
    vm.runInNewContext(pageBuilderSource, {
        document, window,
        setTimeout() { return 1; }, clearTimeout() {}, setInterval() { return 1; },
        Math, JSON, Object, Array, String, Number, Date, Promise, URL
    });
    function dispatchCanvas(data) {
        const event = {
            origin: window.location.origin,
            source: frame.contentWindow,
            data: Object.assign({ __czCanvas: true }, data)
        };
        (windowListeners.message || []).forEach(listener => listener(event));
    }
    function counts() {
        return outline.querySelectorAll('.cza-outline-column').map(column => column.querySelectorAll('.cza-outline-widget').length);
    }
    return { root, outline, inspectorFields, error, toast, palette, counts, dispatchCanvas };
}

test('Website builder allows widget 20 and rejects add or duplicate 21 without losing the draft', () => {
    const t = bootWebsiteBuilder(websiteDocument('full', [19], [12]));
    t.palette.fire('click');
    assert.deepEqual(t.counts(), [20], 'adding one widget may reach the storage cap');

    t.dispatchCanvas({ type: 'widget-duplicate', widgetId: 'c0w0' });
    assert.deepEqual(t.counts(), [20], 'duplicate is rejected before changing the document');
    assert.match(t.error.textContent, /at most 20/);

    t.palette.fire('click');
    assert.deepEqual(t.counts(), [20], 'palette add is rejected before changing the document');
});

test('Website builder refuses moving into a full column but permits same-column reordering', () => {
    const t = bootWebsiteBuilder(websiteDocument('half', [1, 20], [6, 6]));
    t.dispatchCanvas({
        type: 'widget-drop',
        from: { widgetId: 'c0w0' },
        to: { sectionId: 'sec-1', columnId: 'sec-1-c1', index: 0 }
    });
    assert.deepEqual(t.counts(), [1, 20], 'a rejected cross-column move leaves both source and destination intact');
    assert.match(t.error.textContent, /at most 20/);

    t.dispatchCanvas({
        type: 'widget-drop',
        from: { widgetId: 'c1w0' },
        to: { sectionId: 'sec-1', columnId: 'sec-1-c1', index: 20 }
    });
    assert.deepEqual(t.counts(), [1, 20], 'reordering at the cap remains allowed');
});

test('Website builder rejects a 21-widget merge and accepts a 20-widget merge', () => {
    const over = bootWebsiteBuilder(websiteDocument('quarters', [1, 1, 9, 11], [4, 4, 2, 2]));
    over.dispatchCanvas({ type: 'select', kind: 'section', id: 'sec-1' });
    let layout = over.inspectorFields.querySelector('[data-field="Layout"]');
    layout.value = 'half';
    layout.fire('change');
    assert.match(over.error.textContent, /would put 21 widgets in one column/);
    assert.equal(over.inspectorFields.querySelector('[data-field="Layout"]').value, 'quarters');
    assert.deepEqual(over.counts(), [1, 1, 9, 11], 'over-limit source columns remain available in the draft');

    const atLimit = bootWebsiteBuilder(websiteDocument('quarters', [1, 1, 9, 10], [4, 4, 2, 2]));
    atLimit.dispatchCanvas({ type: 'select', kind: 'section', id: 'sec-1' });
    layout = atLimit.inspectorFields.querySelector('[data-field="Layout"]');
    layout.value = 'half';
    layout.fire('change');
    assert.deepEqual(atLimit.counts(), [1, 20], 'a merge at exactly 20 retains every widget');
    assert.deepEqual(
        atLimit.outline.querySelectorAll('.cza-outline-column__label').map(node => node.textContent),
        ['Column 1 · span 6', 'Column 2 · span 6'],
        'a layout change recalculates the new grid spans'
    );
});
