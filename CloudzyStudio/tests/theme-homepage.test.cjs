const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const repoRoot = path.resolve(__dirname, '..', '..', '..', '..');
const themeRoot = path.join(repoRoot, 'themes', 'cloudzy');
const welcomeSource = fs.readFileSync(path.join(themeRoot, 'views', 'welcome.blade.php'), 'utf8');
const heroGlobeSource = fs.readFileSync(path.join(themeRoot, 'assets', 'js', 'hero-globe.js'), 'utf8');
const websiteCssSource = fs.readFileSync(path.join(themeRoot, 'assets', 'css', 'website.css'), 'utf8');
const themeCssSource = fs.readFileSync(path.join(themeRoot, 'assets', 'css', 'theme.css'), 'utf8');
const faqViewSource = fs.readFileSync(path.join(themeRoot, 'views', 'sections', 'faq.blade.php'), 'utf8');
const sectionScriptsSource = fs.readFileSync(path.join(themeRoot, 'views', 'sections', 'styles.blade.php'), 'utf8');

test('theme welcome restores the homepage hero globe for PNLCS sections', () => {
    assert.match(
        welcomeSource,
        /@if\(\$czPage === null\)[\s\S]*?cdn\.jsdelivr\.net\/npm\/three@0\.160\.0\/build\/three\.min\.js[\s\S]*?\/js\/hero-globe\.js\?v=[^"]+"/
    );
    const globeVersion = welcomeSource.match(/\/js\/hero-globe\.js\?v=([^"]+)"/)[1];
    assert.ok(welcomeSource.includes(`/css/theme.css?v=${globeVersion}"`));
});

test('legacy Appearance hashes only navigate to a different Studio screen', () => {
    const layout = fs.readFileSync(path.join(__dirname, '../resources/views/admin/layout.blade.php'), 'utf8');
    assert.doesNotMatch(layout, /session\('(success|error)'\)/);
    const script = layout.match(/<script>([\s\S]*?)<\/script>/)[1]
        .replace(/\{\{ route\('cloudzy\.admin\.(\w+)'\) \}\}/g, 'https://example.test/admin/cloudzy/$1');
    const redirects = [];
    for (const hash of ['#themes', '#constructor', '#unknown', '#builder']) {
        const location = new URL('https://example.test/admin/cloudzy/theme/?tab=1' + hash);
        location.replace = url => redirects.push(url);
        vm.runInNewContext(script, { window: { location }, URL });
    }
    assert.deepEqual(redirects, ['https://example.test/admin/cloudzy/website']);
});

test('Appearance links retain the sidebar icon and get one Studio label', () => {
    const hooks = fs.readFileSync(path.join(__dirname, '../hooks.php'), 'utf8');
    const script = hooks.match(/<script>([\s\S]*?)<\/script>/)[1];
    const icon = {};
    const links = [icon, null].map(child => ({
        textContent: 'Appearance',
        getAttribute() {},
        setAttribute() {},
        querySelector: () => child,
        prepend(node) { this.icon = node; },
    }));
    vm.runInNewContext(script, { document: { querySelectorAll: () => links, querySelector: () => null } });
    assert.equal(links[0].icon, icon);
    for (const link of links) assert.equal(link.textContent.trim(), 'Cloudzy Studio');
});

test('theme keeps the Linode OS source select at a 1px footprint despite form-control sizing', () => {
    const rule = themeCssSource.match(/\.cz-client \.linode-os-original\s*\{([^}]*)\}/);
    assert.ok(rule, 'missing .cz-client .linode-os-original safeguard');
    for (const declaration of [
        'position: absolute !important',
        'width: 1px !important',
        'height: 1px !important',
        'padding: 0 !important',
        'margin: -1px !important',
        'overflow: hidden !important',
        'clip: rect(0 0 0 0) !important',
        'clip-path: inset(50%) !important',
        'white-space: nowrap !important',
        'border: 0 !important',
    ]) {
        assert.ok(rule[1].includes(declaration), `missing ${declaration}`);
    }
});

test('theme overrides PNLCS legacy !important light colours on client pages', () => {
    assert.match(themeCssSource, /\.cz-client \.page-header\s*\{[^}]*border-bottom-color:\s*var\(--cz-line\)\s*!important/);
    assert.match(themeCssSource, /\.cz-client \.page-header h1\s*\{[^}]*color:\s*var\(--cz-heading\)\s*!important/);
    assert.match(themeCssSource, /\.cz-client \.form-label\s*\{[^}]*color:\s*var\(--cz-ink\)\s*!important/);
    assert.match(themeCssSource, /\.cz-client #summaryTotal\s*\{[^}]*color:\s*var\(--cz-primary\)\s*!important/);
    assert.match(themeCssSource, /\.cz-client \.btn-primary\s*\{[^}]*background:\s*var\(--cz-primary\)\s*!important/);
    assert.match(
        themeCssSource,
        /html\[data-theme="dark"\] \.cz-context__link:hover,\s*html\[data-theme="dark"\] \.cz-context__link\.is-active,\s*html\[data-theme="dark"\] \.cz-context__note a\s*\{[^}]*color:\s*var\(--cz-link\)/
    );
});

test('hero globe boots from heroCanvas and animates with Three.js', () => {
    assert.match(heroGlobeSource, /getElementById\('heroCanvas'\)/);
    assert.match(heroGlobeSource, /typeof window\.THREE === 'undefined'/);
    assert.match(heroGlobeSource, /new window\.THREE\.WebGLRenderer\(\{ canvas: canvas, alpha: true, antialias: true \}\)/);
    assert.match(heroGlobeSource, /requestAnimationFrame\(animate\)/);
    assert.match(heroGlobeSource, /renderer\.render\(scene, camera\)/);
});

test('footer link groups sit in a row instead of collapsing into one column', () => {
    assert.match(websiteCssSource, /\.footer__grid\s*\{[^}]*grid-template-columns:\s*minmax\(240px,\s*1\.5fr\)\s+repeat\(3,\s*minmax\(0,\s*1\.1fr\)\)/);
    assert.doesNotMatch(websiteCssSource, /\.footer__grid\s*\{[^}]*repeat\(auto-fit/);
    assert.match(websiteCssSource, /\.footer__links\s*\{\s*display:\s*grid;/);
    const footerSource = fs.readFileSync(path.join(themeRoot, 'views', 'sections', 'footer.blade.php'), 'utf8');
    assert.equal((footerSource.match(/class="footer__links"/g) || []).length, 3);
});

test('website CSS uses readable accent tokens and dark-specific fixes for the freeform canvas', () => {
    assert.match(websiteCssSource, /--czw-primary-deep:\s*var\(--theme-link-color,\s*var\(--theme-primary-dark,\s*#154284\)\);/);
    assert.match(websiteCssSource, /html\[data-theme="dark"\] \.czw-docker-app__mark/);
    assert.match(websiteCssSource, /html\[data-theme="dark"\] \.czw-form-feedback--success/);
    assert.match(websiteCssSource, /html\[data-theme="dark"\] \.czw-form-feedback--error/);
    assert.match(websiteCssSource, /\.czw-page-domain input::placeholder/);
    assert.match(websiteCssSource, /\.czw-page-domain__tld option/);
    assert.match(websiteCssSource, /\.czw-page-form select option/);
    assert.match(websiteCssSource, /\.czw-page-domain input\s*\{[^}]*background:\s*var\(--theme-input-bg/s);
    assert.match(websiteCssSource, /\.czw-page-domain__tld\s*\{[^}]*background:\s*var\(--theme-input-bg/s);
});

test('Cloudzy FAQ uses native disclosures and exposes answers in the editor', () => {
    const widget = fs.readFileSync(path.join(themeRoot, 'views', 'page', 'widget.blade.php'), 'utf8');
    for (const view of [faqViewSource, widget]) {
        assert.match(view, /<details class="faq__item"[^>]*\$czEdit[^>]* open [^>]*>[\s\S]*?<summary class="faq__question"[\s\S]*?class="faq__answer"[\s\S]*?<\/details>/);
    }
    assert.doesNotMatch(faqViewSource, /ri-arrow-down-s-line|x-data=|x-show=/);
    assert.match(websiteCssSource, /\.faq__question\s*>\s*i\s*\{\s*display:\s*none\s*!important;\s*\}/);
    assert.match(websiteCssSource, /\.faq__question::after\s*\{\s*content:\s*"\+";/);
    assert.match(websiteCssSource, /\.faq__item\[open\]\s*(?:>\s*)?\.faq__question::after\s*\{\s*content:\s*"−";/);
    assert.doesNotMatch(sectionScriptsSource, /question\.setAttribute\('aria-expanded'/);
});
