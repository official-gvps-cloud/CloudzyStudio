<?php

use Modules\Addons\CloudzyStudio\Support\Head;
use Modules\Addons\CloudzyStudio\Support\Takeover;

add_hook('ClientAreaHeadOutput', 10, function (array $params): ?string {
    $html = Head::client();

    return $html !== '' ? $html : null;
});

/*
 * Admin chrome contrast fix. PNLCS core paints the admin top bar and footer
 * from --theme-nav-bg / --theme-footer-bg with hardcoded white text; Cloudzy's
 * light client-nav tokens would make those bars white-on-white. This scoped
 * style re-points the two chrome variables at the dark nav-island surface on
 * admin requests only. Head::adminChromeCss() returns '' unless Cloudzy is
 * the active theme.
 */
add_hook('AdminAreaHeadOutput', 10, function (array $params): ?string {
    $html = Head::adminChromeCss();

    return $html !== '' ? $html : null;
});

/*
 * When Cloudzy is the active theme and this addon is loaded (hooks.php only
 * loads for active addons), Studio owns PNLCS's Appearance editor.
 *
 * The authoritative block is the StudioOwnsAppearance middleware, which
 * redirects the 17 core Appearance routes from the addon's service provider
 * (no core file edited). This footer script only fixes the two hard-coded
 * Appearance links in the admin chrome, which PNLCS offers no hook for: it
 * points them at Cloudzy Studio and relabels them. If the script never runs,
 * the middleware still owns the routes.
 */
add_hook('AdminAreaFooterOutput', 10, function (array $params): ?string {
    if (! Takeover::active()) {
        return null;
    }

    $studioUrl = e(route('cloudzy.admin.overview'));

    return <<<HTML
<script>
(function () {
  'use strict';
  var studioUrl = '{$studioUrl}';
  var links = document.querySelectorAll('a[href*="/admin/settings/appearance"]');
  for (var i = 0; i < links.length; i++) {
    var link = links[i];
    if (link.getAttribute('data-cz-appearance-link') === '1') { continue; }
    link.setAttribute('data-cz-appearance-link', '1');
    link.setAttribute('href', studioUrl);
    // The sidebar entry carries an icon element; the navbar entry is text only.
    var icon = link.querySelector('i');
    var label = link.textContent.replace(/\\s+/g, ' ').trim();
    if (icon) {
      icon.insertAdjacentText('afterend', ' Cloudzy Studio');
    } else {
      link.textContent = 'Cloudzy Studio';
    }
    link.setAttribute('title', 'Cloudzy Studio (was: ' + label + ')');
  }

  /* Responsive admin nav: core toggles the panel (.navbar-collapse.open) via
     the hamburger, but top-level items (Clients/Billing/Setup/Admin/...) only
     prevent default and never expand their submenus on touch/click. Add
     delegated expand/collapse for <=1274px across the WHOLE bar (the collapsed
     panel and the right-side Setup/Admin cluster), plus outside-click and
     Escape to close. Hover (>=1275px) is handled by core CSS and is left
     untouched. */
  var navBar = document.querySelector('.navigation.clearfix');
  if (navBar) {
    function closeAllNavDropdowns(except) {
      navBar.querySelectorAll('li.has-dropdown.open').forEach(function (li) {
        if (li === except) { return; }
        li.classList.remove('open');
        var a = li.querySelector(':scope > a');
        if (a) { a.setAttribute('aria-expanded', 'false'); }
      });
    }

    navBar.addEventListener('click', function (event) {
      var trigger = event.target.closest('.has-dropdown > a');
      if (!trigger) { return; }
      // Only intercept when the horizontal desktop menu is not in effect.
      if (window.matchMedia('(min-width: 1275px)').matches) { return; }
      event.preventDefault();
      var item = trigger.parentElement;
      var wasOpen = item.classList.contains('open');
      closeAllNavDropdowns(item);
      item.classList.toggle('open', !wasOpen);
      trigger.setAttribute('aria-expanded', wasOpen ? 'false' : 'true');
    });

    document.addEventListener('click', function (event) {
      if (!event.target.closest('.navigation.clearfix')) {
        closeAllNavDropdowns(null);
      }
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') { closeAllNavDropdowns(null); }
    });
  }
})();
</script>
HTML;
});
