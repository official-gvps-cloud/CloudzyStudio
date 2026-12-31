const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const addonRoot = path.resolve(__dirname, '..');
const css = fs.readFileSync(path.join(addonRoot, 'assets', 'css', 'admin.css'), 'utf8');
const view = fs.readFileSync(path.join(addonRoot, 'resources', 'views', 'admin', 'website.blade.php'), 'utf8');

test('tour spotlight dims around the target without blocking page controls', () => {
    assert.match(css, /\.cza-tour:not\(\[hidden\]\)\s*\{[^}]*pointer-events:\s*none/s);
    assert.match(css, /\.cza-tour__spotlight:not\(\[hidden\]\)\s*\{[^}]*pointer-events:\s*none/s);
    assert.match(css, /\.cza-tour__connector:not\(\[hidden\]\)\s*\{[^}]*display:\s*block/s);
    assert.match(css, /\.cza-tour__connector:not\(\[hidden\]\)\s*\{[^}]*pointer-events:\s*none/s);
    assert.match(css, /\.cza-tour__connector path\s*\{[^}]*stroke:/s);
    assert.match(css, /\.cza-tour__card\s*\{[^}]*pointer-events:\s*auto/s);
    assert.match(css, /box-shadow:[^;]*100vmax/s);
    assert.match(view, /data-cz-tour-spotlight/);
    assert.match(view, /aria-modal="false"/);
});
