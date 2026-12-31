<?php

use Modules\Addons\CloudzyStudio\Support\Checklist;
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
 * (no core file edited). This footer script only fixes the hard-coded
 * Appearance links that PNLCS offers no hook for, which the middleware
 * cannot tell apart server-side:
 *
 *  - the two admin chrome links (navbar + sidebar) are pointed at Cloudzy
 *    Studio and relabelled;
 *  - the dashboard setup checklist's "Upload your logo" step is pointed at
 *    the Brand screen, where the logo now lives — otherwise the guided step
 *    lands on the Style Builder and the checklist can never be finished.
 *    The tick itself is never touched: core computes it from the real
 *    custom_logo_path setting, which Studio's Brand screen writes.
 * If the script never runs, the middleware still owns the routes.
 */
add_hook('AdminAreaFooterOutput', 10, function (array $params): ?string {
    if (! Takeover::active()) {
        return null;
    }

    $studioUrl = e(route('cloudzy.admin.overview'));

    // The checklist step's Studio screen comes from the one Checklist map;
    // if the map ever drops the step, the plain link still has somewhere
    // sensible to go (the Style Builder, as the middleware sends it today).
    $checklistStep = Checklist::targetForStep(Checklist::APPEARANCE_STEP) ?? 'cloudzy.admin.overview';
    $checklistUrl  = e(route($checklistStep).Checklist::fragmentForStep(Checklist::APPEARANCE_STEP));

    return <<<HTML
<script>
(function () {
  'use strict';
  var studioUrl = '{$studioUrl}';
  var checklistUrl = '{$checklistUrl}';

  /* Dashboard setup checklist: its "Upload your logo" step links at the
     Appearance editor (core DashboardController::setupChecklist). Under the
     takeover that plain link lands on the Style Builder, but the logo it
     asks for lives on Studio's Brand screen, so the guided step could never
     be finished and the counter read "4 of 5 done". The card is found by
     its setup-guide link - markup that does not depend on the admin's
     language - and the step link is retargeted (with the #site-logo anchor)
     without touching its label or its state title. Only the href changes;
     the tick stays core's own check on the real custom_logo_path setting. */
  var guideLink = document.querySelector('a[href*="docs.pnlcs.com/getting-started/setup-checklist"]');
  if (guideLink) {
    var checklistCard = guideLink.closest('.card');
    if (checklistCard) {
      var steps = checklistCard.querySelectorAll('a[href*="/admin/settings/appearance"]');
      for (var s = 0; s < steps.length; s++) {
        var stepLink = steps[s];
        if (stepLink.getAttribute('data-cz-appearance-link') === '1') { continue; }
        // Marked so the generic loop below leaves the label alone.
        stepLink.setAttribute('data-cz-appearance-link', '1');
        stepLink.setAttribute('data-cz-checklist-link', '1');
        stepLink.setAttribute('href', checklistUrl);
        var state = stepLink.getAttribute('title');
        stepLink.setAttribute('title', (state ? state + ' — ' : '') + 'opens Cloudzy Studio, Brand screen (the logo lives there)');
      }
    }
  }

  var links = document.querySelectorAll('a[href*="/admin/settings/appearance"]');
  for (var i = 0; i < links.length; i++) {
    var link = links[i];
    if (link.getAttribute('data-cz-appearance-link') === '1') { continue; }
    link.setAttribute('data-cz-appearance-link', '1');
    link.setAttribute('href', studioUrl);
    // The sidebar entry carries an icon element; the navbar entry is text only.
    var icon = link.querySelector('i');
    var label = link.textContent.replace(/\\s+/g, ' ').trim();
    link.textContent = icon ? ' Cloudzy Studio' : 'Cloudzy Studio';
    if (icon) { link.prepend(icon); }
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
