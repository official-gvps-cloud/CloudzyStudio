const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const addonRoot = path.join(__dirname, '..');
const pagePhp = fs.readFileSync(path.join(addonRoot, 'Support', 'Page.php'), 'utf8');
const sitePagesPhp = fs.readFileSync(path.join(addonRoot, 'Support', 'SitePages.php'), 'utf8');
const sitePagesJs = fs.readFileSync(path.join(addonRoot, 'assets', 'js', 'site-pages.js'), 'utf8');
const pageBuilderJs = fs.readFileSync(path.join(addonRoot, 'assets', 'js', 'page-builder.js'), 'utf8');
const sitePageController = fs.readFileSync(path.join(addonRoot, 'Http', 'Controllers', 'SitePageController.php'), 'utf8');
const websiteController = fs.readFileSync(path.join(addonRoot, 'Http', 'Controllers', 'WebsiteController.php'), 'utf8');

function phpLimit(source, pattern, label) {
    const match = source.match(pattern);
    assert.ok(match, `Could not find the PHP ${label} limit`);
    return Number(match[1]);
}

const maxSections = phpLimit(pagePhp, /public const MAX_SECTIONS\s*=\s*(\d+)\s*;/, 'section');
const maxWidgetsPerColumn = phpLimit(pagePhp, /public const MAX_WIDGETS_PER_COLUMN\s*=\s*(\d+)\s*;/, 'widget-per-column');
const maxSitePageRowBytes = phpLimit(
    sitePagesPhp,
    /public const MAX_ROW_BYTES\s*=\s*(\d+)\s*;/,
    'site-page row byte'
);

test('PHP, Website, and Pages editors share section and per-column widget caps', () => {
    assert.match(pagePhp, /count\(\$sections\)\s*>=\s*self::MAX_SECTIONS/);
    assert.match(pagePhp, /count\(\$widgets\)\s*>=\s*self::MAX_WIDGETS_PER_COLUMN/);

    const jsSectionLimit = Number(pageBuilderJs.match(/var MAX_PAGE_SECTIONS\s*=\s*(\d+)\s*;/)?.[1]);
    const websiteWidgetLimit = Number(pageBuilderJs.match(/var MAX_WIDGETS_PER_COLUMN\s*=\s*(\d+)\s*;/)?.[1]);
    const pagesSectionLimit = Number(sitePagesJs.match(/var MAX_SECTIONS\s*=\s*(\d+)\s*;/)?.[1]);
    const pagesWidgetLimit = Number(sitePagesJs.match(/var MAX_WIDGETS_PER_COLUMN\s*=\s*(\d+)\s*;/)?.[1]);
    assert.equal(jsSectionLimit, maxSections, 'page-builder.js section cap must match Page');
    assert.equal(pagesSectionLimit, maxSections, 'site-pages.js section cap must match Page');
    assert.equal(websiteWidgetLimit, maxWidgetsPerColumn, 'page-builder.js widget cap must match Page');
    assert.equal(pagesWidgetLimit, maxWidgetsPerColumn, 'site-pages.js widget cap must match Page');
    assert.match(pageBuilderJs, /doc\.sections\.length < MAX_PAGE_SECTIONS/);
    assert.match(pageBuilderJs, /page\.sections\.length <= MAX_PAGE_SECTIONS/);
    assert.match(pageBuilderJs, /function canAddWidgetTo\(column\)/);
    assert.match(pageBuilderJs, /src\.column !== dest\.column && !canAddWidgetTo\(dest\.column\)/);
    assert.match(pageBuilderJs, /if \(mergedWidgetCount\(section\.columns, count - 1\) > MAX_WIDGETS_PER_COLUMN\)/);
    assert.match(sitePagesJs, /function canAddWidgetTo\(column\)/);
    assert.match(sitePagesJs, /function setSectionLayout\(section, nextLayout, control\)/);
    assert.match(sitePagesJs, /normalizedColumns\.slice\(0, count\)\.forEach\(function \(column, index\) \{\s*column\.width = spans\[index\];/);
});

test('editor writes reject widget and overflow loss while stored-row sanitization stays unchanged', () => {
    assert.equal(maxSitePageRowBytes, 300000, 'SitePages::MAX_ROW_BYTES remains the authoritative row budget');
    assert.match(pagePhp, /public static function editorValidationError\(array \$raw\): \?string/);
    assert.match(sitePageController, /Page::editorValidationError\(/);
    assert.match(websiteController, /Page::editorValidationError\(/);
    assert.match(sitePageController, /document\.sections\.max/);
    assert.match(websiteController, /document\.sections\.max/);

    // Layout changes may merge only when the destination remains within the
    // same 20-widget cap. Over-limit content stays in the editor for repair.
    assert.match(sitePagesJs, /if \(mergeCount > MAX_WIDGETS_PER_COLUMN\)[\s\S]*?your draft is still here/);
    assert.match(pageBuilderJs, /mergedCount > MAX_WIDGETS_PER_COLUMN[\s\S]*?the layout and draft are unchanged/);

    // Both editors surface server-side storage failures and keep the current
    // model rather than adopting a truncated response after a rejected save.
    assert.match(sitePagesJs, /showStatus\(\(result\.data && result\.data\.message\) \|\| 'The page could not be saved\.'/);
    assert.match(pageBuilderJs, /showError\(msg\); setStatus\('Save failed\.'\); toast\(msg, 'error'\);/);
});
