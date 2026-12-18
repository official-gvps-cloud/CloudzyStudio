const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const repoRoot = path.resolve(__dirname, '..', '..', '..', '..');
const themeRoot = path.join(repoRoot, 'themes', 'cloudzy');
const welcomeSource = fs.readFileSync(path.join(themeRoot, 'views', 'welcome.blade.php'), 'utf8');
const heroGlobeSource = fs.readFileSync(path.join(themeRoot, 'assets', 'js', 'hero-globe.js'), 'utf8');
const websiteCssSource = fs.readFileSync(path.join(themeRoot, 'assets', 'css', 'website.css'), 'utf8');
const faqViewSource = fs.readFileSync(path.join(themeRoot, 'views', 'sections', 'faq.blade.php'), 'utf8');
const sectionScriptsSource = fs.readFileSync(path.join(themeRoot, 'views', 'sections', 'styles.blade.php'), 'utf8');

test('theme welcome restores the homepage hero globe for PNLCS sections', () => {
    assert.match(
        welcomeSource,
        /@if\(\$czPage === null\)[\s\S]*?cdn\.jsdelivr\.net\/npm\/three@0\.160\.0\/build\/three\.min\.js[\s\S]*?\/js\/hero-globe\.js\?v=1\.2\.8/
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

test('Cloudzy FAQ keeps its plus/minus toggle and hides the core chevron', () => {
    assert.match(faqViewSource, /aria-expanded="false" aria-controls=/);
    assert.doesNotMatch(faqViewSource, /ri-arrow-down-s-line|x-data=|x-show=/);
    assert.match(websiteCssSource, /\.faq__question\s*>\s*i\s*\{\s*display:\s*none\s*!important;\s*\}/);
    assert.match(websiteCssSource, /\.faq__question::after\s*\{\s*content:\s*"\+";/);
    assert.match(websiteCssSource, /\.faq__item\.open \.faq__question::after\s*\{\s*content:\s*"−";/);
    assert.match(sectionScriptsSource, /question\.setAttribute\('aria-expanded', isOpen \? 'true' : 'false'\)/);
});
