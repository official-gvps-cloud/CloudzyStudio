const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');

const moduleSource = readFileSync(join(__dirname, '..', 'CloudzyStudioModule.php'), 'utf8');
const studioReadme = readFileSync(join(__dirname, '..', 'README.md'), 'utf8');
const theme = JSON.parse(readFileSync(join(__dirname, '..', '..', '..', '..', 'themes', 'cloudzy', 'theme.json'), 'utf8'));
const themeReadme = readFileSync(join(__dirname, '..', '..', '..', '..', 'themes', 'cloudzy', 'README.md'), 'utf8');

const parts = version => version.split('.').map(Number);
const compare = (a, b) => {
    const left = parts(a);
    const right = parts(b);
    for (let i = 0; i < Math.max(left.length, right.length); i++) {
        const diff = (left[i] || 0) - (right[i] || 0);
        if (diff !== 0) return diff;
    }
    return 0;
};

test('release versions guard the corrected baseline policy', () => {
    const constant = moduleSource.match(/public const VERSION = '([^']+)'/)[1];
    const method = moduleSource.match(/function getVersion\(\): string\s*\{\s*return '([^']+)'/)[1];
    const changelogTop = moduleSource.match(/'version' => '([^']+)'/)[1];

    assert.equal(constant, method);
    assert.equal(changelogTop, constant);

    // The dist archives baseline Studio 1.0.1 (cloudzy-studio-v1.0.1.zip)
    // and the theme 1.0.1 (cloudzy-theme-v1.0.1.zip); both source versions
    // must stay strictly above those archives. asset_version is the theme's
    // cache-busting counter and must keep moving forward: the 1.0.2 release
    // changed theme assets, so its floor is the shipped 1.3.4 plus one.
    assert.ok(compare(constant, '1.0.1') > 0, `Studio ${constant} must stay above the 1.0.1 dist baseline`);
    assert.ok(compare(theme.version, '1.0.1') > 0, `Theme ${theme.version} must stay above the 1.0.1 dist baseline`);
    assert.ok(compare(theme.asset_version, '1.3.4') > 0, `asset_version ${theme.asset_version} must stay above the shipped 1.3.4`);

    const studioHeader = studioReadme.match(/^Version ([^\s·]+)/m)[1];
    const themeHeader = themeReadme.match(/^Version ([^\s·]+)/m)[1];
    assert.equal(studioHeader, constant);
    assert.equal(themeHeader, theme.version);
});
