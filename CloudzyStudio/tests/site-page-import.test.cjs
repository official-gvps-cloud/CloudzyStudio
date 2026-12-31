const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');

const addonRoot = join(__dirname, '..');
const read = (file) => readFileSync(join(addonRoot, file), 'utf8');

test('the pages editor offers Import PNLCS default as an unsaved draft', () => {
    const routes = read('routes.php');
    const controller = read('Http/Controllers/SitePageController.php');
    const editor = read('resources/views/admin/site-page-editor.blade.php');
    const list = read('resources/views/admin/pages.blade.php');
    const script = read('assets/js/site-pages.js');
    const seeder = read('Support/SitePageSeeds.php');

    // Route + endpoint inside the guarded group, named for the editor.
    assert.match(routes, /Route::post\('import', \[SitePageController::class, 'import'\]\)->name\('import'\)/);
    assert.match(controller, /public function import\(string \$key\)/);
    assert.match(controller, /SitePageSeeds::import\(\$key\)/);
    // Import answers a payload, never saves: no save/reset/history call in it.
    const importMethod = controller.match(/public function import\(string \$key\)([\s\S]*?)\n    \/\*\*/);
    assert.ok(importMethod, 'import method found');
    assert.doesNotMatch(importMethod[1], /SitePages::save|SitePages::reset|pushHistory/);

    // Legal keys route through the widened key pattern (digits allowed,
    // matching SitePages::legalEntries()'s /^[a-z0-9-]{1,40}$/ validation).
    assert.match(routes, /'key' => '\(\?:legal\/\)\?\[a-z0-9-\]\+'/);

    // Editor: toolbar button, URL attribute, and the JS flow it drives.
    assert.match(editor, /data-sp-import-url="\{\{ route\('cloudzy\.admin\.pages\.import'/);
    assert.match(editor, /<button type="button"[^>]*data-sp-import/);
    assert.match(editor, /Import PNLCS default/);
    assert.match(list, /\?import=1/);
    assert.match(script, /import: root\.getAttribute\('data-sp-import-url'\)/);
    assert.match(script, /function importDefault\(ask\)/);
    assert.match(script, /querySelector\('\[data-sp-import\]'\)/);
    assert.match(script, /state\.document = \(payload\.document && Array\.isArray\(payload\.document\.sections\)\)/);
    // The draft is dirty and re-rendered; nothing posts to the save endpoint.
    assert.match(script, /markDirty\(\);\s*\n\s*renderAll\(\);/);
    const importFn = script.match(/function importDefault\(ask\) \{[\s\S]*?\n        \}/);
    assert.ok(importFn, 'importDefault function found');
    assert.doesNotMatch(importFn[0], /urls\.save/);
    // Overwriting a non-empty draft asks first; ?import=1 only acts on an
    // untouched draft.
    assert.match(script, /Replace the current draft with the shipped PNLCS content/);
    assert.match(script, /params\.get\('import'\) === '1' && sections\(\)\.length === 0/);

    // The seeder converts, never stores, and the html allowlist carries it.
    assert.match(seeder, /public static function import\(string \$key\): \?array/);
    assert.match(seeder, /documentFromCoreHtml/);
    assert.doesNotMatch(seeder, /SitePages::save|AddonSetting::setSetting|DB::/);
    const htmlTest = readFileSync(join(addonRoot, 'tests', 'PageTest.php'), 'utf8');
    assert.match(htmlTest, /test_html_widget_keeps_allowlisted_tables_and_strips_the_rest/);
});
