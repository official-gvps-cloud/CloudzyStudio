const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const viewsDirectory = path.join(__dirname, '..', 'resources', 'views', 'admin');
const layoutSource = fs.readFileSync(path.join(viewsDirectory, 'layout.blade.php'), 'utf8');

// The shared layout owns the tab registry ($studioTabs) and applies the
// active state while looping it. `style` is the implicit default tab, so
// only its view relies on the layout's `$activeTab ??=` fallback; every
// other page must set the variable itself before the layout renders.
const tabs = {
    website: 'website.blade.php',
    pages: 'pages.blade.php',
    emails: 'emails.blade.php',
    brand: 'brand.blade.php',
    theme: 'theme.blade.php',
    library: 'library.blade.php'
};

test('the shared layout owns the tab registry with all Studio screens', () => {
    for (const tab of ['style', 'website', 'pages', 'brand', 'theme', 'library']) {
        assert.ok(
            layoutSource.includes(`'${tab}' =>`),
            `the shared layout must register the ${tab} tab in $studioTabs`
        );
    }
    // The emails tab is opt-in: it is assigned inside the permission guard
    // instead of the literal registry, and only appears for admins that may
    // manage core email templates.
    assert.match(
        layoutSource,
        /if \(auth\('admin'\)->user\(\)\?->hasPermission\('manage_email_templates'\)\) \{\s*\$studioTabs\['emails'\] = \['cloudzy\.admin\.emails', 'Email templates'\];\s*\}/,
        'the emails tab must stay gated behind the manage_email_templates permission'
    );
});

test('the layout marks the active tab inside the registry loop', () => {
    assert.match(layoutSource, /\$activeTab\s*\?\?=\s*['"]style['"]/,
        'the shared layout must default the active tab to style');
    assert.match(layoutSource, /@foreach\(\$studioTabs as \$key => \[\$target, \$label\]\)/,
        'the layout must render the tabs from the $studioTabs registry');
    assert.match(layoutSource, /@if\(\$activeTab === \$key\) class="is-active" aria-current="page" @endif/,
        'the layout must apply the active state (with aria-current) to the matching tab');
});

test('every Studio page marks its matching navigation tab active on initial render', () => {
    for (const [tab, view] of Object.entries(tabs)) {
        const viewSource = fs.readFileSync(path.join(viewsDirectory, view), 'utf8');
        assert.match(viewSource, new RegExp(`\\$activeTab\\s*=\\s*['"]${tab}['"]`),
            `${view} must set the active tab before the shared layout renders`);
    }
});
