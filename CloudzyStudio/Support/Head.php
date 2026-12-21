<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Services\ThemeManager;

/**
 * Prints the studio's resolved style into the head of every client page:
 * the generated + overridden tokens for the light scheme on :root and for
 * the dark scheme on html[data-theme="dark"], plus a webfont link when the
 * admin picked a non-default font.
 *
 * The theme layout owns every data-cloudzy-* attribute and the pre-paint
 * scripts; this hook only supplies values.
 */
final class Head
{
    /**
     * Pages that use PNLCS's own standalone views instead of the Cloudzy
     * client layout (sign-in, sign-up, password reset, two-factor,
     * invitation, verification, one-time sign-in). Their views print the
     * theme's CSS variables but not the theme stylesheet, so this hook is
     * what gives them Cloudzy's styling.
     */
    private const STANDALONE_ROUTES = [
        'client.login',
        'client.register',
        'client.password.request',
        'client.password.reset',
        'client.2fa.verify',
        'client.invite.show',
        'client.sso',
        'client.verification.verify',
    ];

    public static function client(): string
    {
        // Only speak when the Cloudzy theme is the active theme; other
        // themes keep their own styling untouched.
        if (! Takeover::active()) {
            return '';
        }

        $routeName = request()->route()?->getName();
        $view = Theme::viewModel($routeName);
        if ($view === null) {
            return '';
        }

        // The theme manifest's asset_version is authoritative; the release
        // version says nothing about whether an asset changed.
        $version = rawurlencode(Theme::assetVersion());
        $navIsland = self::navIslandCss($view['tokens']['dark'] ?? []);

        $html = '<style id="cloudzy-vars">'
            .':root{'.Style::css($view['tokens']['light']).$navIsland.'}'
            .'html[data-theme="dark"]{'.Style::css($view['tokens']['dark']).'}'
            .'</style>'."\n";

        // Core-rendered public/auth pages (welcome, login, legal) print the
        // theme stylesheet themselves without a version query and without
        // data-cz-styled on <html>. This runs pre-paint: mark the page as
        // Studio-driven so the theme's dark fallback block does not override
        // these tokens, and add the cache-busting version to any unversioned
        // same-origin theme asset URL core printed. The hook can fire before
        // those <link>/<script> tags are parsed, so we also rescan on
        // DOMContentLoaded and observe added nodes.
        $tagger = <<<'JS'
<script>(function(){
  try{
    var d=document.documentElement;
    if(d){d.setAttribute('data-cz-styled','1');d.setAttribute('data-cz-decoration',__CZ_DECORATION__);}
    var v=__CZ_ASSET_VERSION__;
    var bust=function(u){
      if(!u||u.indexOf('/themes/cloudzy/assets/')===-1||/[?&]v=/.test(u)){return u;}
      return u+(u.indexOf('?')===-1?'?v=':'&v=')+v;
    };
    var fixEl=function(el){
      try{
        if(!el||el.nodeType!==1){return;}
        if(el.tagName==='LINK'){
          var h=el.getAttribute('href'), nh=bust(h);
          if(nh&&nh!==h){el.setAttribute('href',nh);}
        }else if(el.tagName==='SCRIPT'){
          var s=el.getAttribute('src'), ns=bust(s);
          if(ns&&ns!==s){el.setAttribute('src',ns);}
        }
      }catch(e){}
    };
    var scan=function(root){
      try{
        var scope=(root&&root.querySelectorAll)?root:document;
        scope.querySelectorAll('link[href*="/themes/cloudzy/assets/"],script[src*="/themes/cloudzy/assets/"]').forEach(fixEl);
      }catch(e){}
    };
    scan(document);
    if(document.readyState==='loading'){
      document.addEventListener('DOMContentLoaded',function(){scan(document);});
    }
    try{
      var mo=new MutationObserver(function(muts){
        muts.forEach(function(m){
          m.addedNodes.forEach(function(n){
            if(n.nodeType!==1){return;}
            if(n.matches&&(n.matches('link[href*="/themes/cloudzy/assets/"]')||n.matches('script[src*="/themes/cloudzy/assets/"]'))){fixEl(n);}
            scan(n);
          });
        });
      });
      mo.observe(document.documentElement,{childList:true,subtree:true});
    }catch(e){}
  }catch(e){}
})();</script>
JS;
        $html .= str_replace(
            ['__CZ_ASSET_VERSION__', '__CZ_DECORATION__'],
            [json_encode($version), json_encode(Decoration::sanitize($view['decoration'] ?? 'default'))],
            $tagger
        )."\n";

        if ($view['fonts_link'] !== '') {
            $html .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'."\n";
            $html .= '<link rel="stylesheet" href="'.e($view['fonts_link']).'">'."\n";
        }

        // Standalone auth pages don't use the theme layout, so this is where
        // they get the theme stylesheet and its behaviour script.
        if (self::isStandalone($routeName)) {
            try {
                $assets = app(ThemeManager::class)->getAssetUrl();
            } catch (\Throwable) {
                $assets = null;
            }
            if (is_string($assets) && $assets !== '') {
                // The auth component rules in theme.css are scoped to
                // html[data-cz-auth="1"] so they can never affect the public
                // homepage (which also loads theme.css). Set the marker
                // synchronously in <head>, before the stylesheet/body paint.
                $html = '<script>document.documentElement.setAttribute("data-cz-auth","1");</script>'."\n".$html;
                $html .= '<link rel="stylesheet" href="'.e($assets.'/css/theme.css?v='.$version).'">'."\n";
                $html .= '<script src="'.e($assets.'/js/theme.js?v='.$version).'" defer></script>'."\n";
            }
        }

        return $html;
    }

    /**
     * The always-dark navigation island, derived from the generated DARK
     * palette and printed on :root so the sidebar/topbar stay a coherent
     * dark brand surface in BOTH light and dark mode. Values are already
     * validated token strings; the neutral fallbacks match theme.css.
     *
     * Also called by the Style Builder preview shell, which renders on an
     * admin route where the ClientAreaHeadOutput hook does not fire.
     *
     * @param  array<string, string>  $dark
     */
    public static function navIslandCss(array $dark): string
    {
        $get = static function (string $key, string $fallback) use ($dark): string {
            $value = $dark[$key] ?? '';

            return is_string($value) && $value !== '' ? $value : $fallback;
        };

        // primary-deep on a dark surface must be the bright brand accent, not
        // the darker primary_dark used for hover text on light backgrounds.
        $primary = $get('primary', '#4785e1');
        $surface = $get('sidebar_bg', '#14181f');

        // The raw brand primary is tuned for light surfaces and is too dim as
        // active/hover TEXT on the constant dark nav island (the island is dark
        // in both light and dark client schemes). Walk a lightening ladder from
        // a subtle tint upward and take the first step meeting WCAG 4.5:1, so the
        // accent keeps as much brand hue/saturation as possible instead of
        // washing out to near-white. White is the guaranteed max-contrast end.
        $accentLadder = [];
        foreach ([10, 16, 22, 28, 34, 42] as $step) {
            $accentLadder[] = Palette::lighten($primary, $step);
        }
        $accentLadder[] = '#ffffff';
        $onDarkAccent = Palette::readableOn($surface, $accentLadder);

        $map = [
            '--cz-nav-surface' => $surface,
            '--cz-nav-surface-2' => $get('card_bg', '#1a2028'),
            '--cz-nav-ink' => $get('sidebar_text', '#bdc5d1'),
            '--cz-nav-heading' => $get('heading_color', '#f0f2f4'),
            '--cz-nav-muted' => $get('muted_color', '#929caa'),
            '--cz-nav-border' => $get('border_color', '#2b313b'),
            '--cz-nav-primary' => $primary,
            '--cz-nav-primary-deep' => $onDarkAccent,
            '--cz-nav-active' => $get('primary_light', '#1e2938'),
            '--cz-nav-accent' => $get('accent', '#f0af42'),
        ];

        $css = '';
        foreach ($map as $property => $value) {
            $css .= $property.': '.$value.';';
        }

        return $css;
    }

    /**
     * Admin-area chrome shim.
     *
     * PNLCS core treats --theme-nav-bg / --theme-footer-bg as DARK chrome
     * tokens: every built-in theme ships dark values and the admin layout
     * hardcodes white logo/link text and white dropdown menus for the top
     * bar (resources/views/admin/layouts/app.blade.php). Cloudzy's client
     * theme is deliberately light-nav (Lagom-style), so its nav_bg token is
     * near-white; core's inline `background-color:var(--theme-nav-bg)` then
     * paints the admin bar light while the admin text stays white — an
     * invisible top bar.
     *
     * The addon already repaints the CLIENT nav to a dark "island"
     * (navIslandCss); this does the equivalent for the two core admin bars,
     * scoped to the admin area via AdminAreaHeadOutput. It only overrides the
     * two chrome background variables on :root for the admin request; the
     * light left admin sidebar, content cards and Studio screens are
     * untouched. Returns '' unless Cloudzy is the active theme.
     */
    public static function adminChromeCss(): string
    {
        if (! Takeover::active()) {
            return '';
        }

        try {
            $style = Settings::style();
            $dark = $style['tokens']['dark'] ?? [];
        } catch (\Throwable) {
            $dark = [];
        }

        $surface = is_string($dark['sidebar_bg'] ?? null) && $dark['sidebar_bg'] !== ''
            ? $dark['sidebar_bg']
            : '#14181f';
        $footer = is_string($dark['footer_bg'] ?? null) && $dark['footer_bg'] !== ''
            ? $dark['footer_bg']
            : $surface;
        $border = is_string($dark['border_color'] ?? null) && $dark['border_color'] !== ''
            ? $dark['border_color']
            : '#2b313b';

        // Admin data-table header surface. Core forces white header text
        // (.data-table thead th { color:#fff !important }) and paints the
        // background from --theme-table-header-bg, but Cloudzy's LIGHT palette
        // sets that token to a near-white grey (#f2f4f8) for the public/client
        // tables — producing white-on-white headers across Clients, Orders,
        // Invoices, etc. The admin area is always light chrome, so re-point the
        // token at the same dark island surface used for the nav/footer. This
        // only changes the admin request; client/public tables keep the light
        // header the theme designs for.
        $tableHead = $surface;

        // The admin top bar and footer read these two variables inline.
        // Re-point them at the dark nav island so the hardcoded white admin
        // text/logo/links have contrast. Dropdown menus are already white
        // with dark text in core, so they stay readable.
        return '<style id="cloudzy-admin-chrome">'
            .':root{'
            .'--theme-nav-bg: '.$surface.' !important;'
            .'--theme-footer-bg: '.$footer.' !important;'
            .'--theme-table-header-bg: '.$tableHead.' !important;'
            .'}'
            // Core .data-table thead th already uses var(--theme-table-header-bg)
            // with white !important text; the token override above fixes it.
            // The secondary .table header variant is light-grey with dark text
            // in core, so it is already readable and intentionally left alone.
            // Hover/active feedback for the white admin links on the dark bar.
            .'.navigation.clearfix .navbar-collapse > ul > li > a:hover,'
            .'.navigation.clearfix .navbar-collapse > ul > li > a:focus,'
            .'.navigation.clearfix .left-nav a:hover{'
            .'background-color: rgba(255,255,255,.08) !important;'
            .'color: #fff !important;'
            .'}'
            .'.navigation.clearfix .logo{ color:#fff !important; }'
            .'.footerbar.clearfix{ border-top:1px solid '.$border.'; }'
            .self::adminSidebarLayoutCss()
            .self::adminResponsiveCss()
            .'</style>';
    }

    /**
     * Admin left sidebar layout fix.
     *
     * Core floats #sidebar (195px) and gives #contentarea a matching 195px
     * margin. Its collapse toggle only adds .collapsed, whose inline rule
     * zeroes the sidebar width and removes the content margin, but the
     * floated sidebar's child content still overflows and the float is not
     * cleared — producing a wide ghost column and a large empty gap on
     * CloudzyStudio admin pages when pnlcs_sidebar_collapsed=1 is stored.
     *
     * This layer makes both states coherent on wide screens: expanded is the
     * normal float+margin grid; collapsed fully removes the box/overflow and
     * keeps content full width. At <=1274px core already stacks the layout, so
     * the collapsed rules are scoped to min-width:1275px to avoid fighting the
     * responsive drawer. The floating toggle button is always reachable.
     */
    private static function adminSidebarLayoutCss(): string
    {
        return <<<'CSS'
@media (min-width:1275px){
  #sidebar.sidebar{ float:left; width:195px; min-height:600px; overflow:visible; }
  #contentarea.contentarea{ margin-left:195px; }
  #sidebar.sidebar.collapsed{
    width:0 !important; min-width:0; padding:0 !important; border:0 !important;
    margin:0; overflow:hidden !important; float:left;
  }
  #sidebar.sidebar.collapsed + #contentarea.contentarea,
  #sidebar.sidebar.collapsed ~ #contentarea.contentarea{ margin-left:0 !important; }
}
/* The floating hamburger must stay above the collapsed/expanded layout. */
.sidebar-toggle-btn{ z-index:2001; }
CSS;
    }

    /**
     * Responsive fixes for the PNLCS admin top bar (≤1274px).
     *
     * Core is mobile-first float layout: .navbar-collapse is display:none until
     * toggled, .nav-right-items floats clear:both, and the inline-block bar
     * wraps into a tall multi-row gap at tablet widths; top-level dropdowns
     * (Clients/Billing/Setup…) also have no touch JS to add .open. This layer
     * keeps the dark island look, removes the float gaps, makes the bar a
     * clean flex wrap, and lays the open panel out as a full-width scrollable
     * column with static submenus. The ≥1275px desktop flex layout is left to
     * core untouched. Scoped to .navigation.clearfix so nothing else moves.
     */
    private static function adminResponsiveCss(): string
    {
        return <<<'CSS'
@media (max-width:1274px){
  .navigation.clearfix{
    display:flex !important; flex-wrap:wrap; align-items:center;
    gap:6px 10px; padding:8px 12px !important; min-height:0 !important;
    position:relative;
  }
  .navigation.clearfix:after{ content:none !important; }
  .navigation .logo{ float:none !important; line-height:32px; padding:4px 8px !important; }
  .navigation .left-nav{ float:none !important; order:3; margin-left:auto; }
  .navigation .nav-toggle-li{ display:block !important; }
  .navigation .nav-toggle{ display:inline-flex; align-items:center; justify-content:center; width:36px; height:36px; border-radius:8px; color:#fff; }
  .navigation .nav-toggle:hover{ background:rgba(255,255,255,.1); }

  /* Right-side items: stay on the first row, no float/clear gap. */
  .navigation .nav-right-items{
    float:none !important; clear:none !important; order:2; margin-left:auto;
    height:auto !important; padding:0 !important; gap:6px; align-items:center;
  }
  .navigation .nav-right-items > ul{ height:auto !important; gap:2px; flex-wrap:wrap; justify-content:flex-end; }
  .navigation .nav-right-items .intellisearch{ display:none; }

  /* Collapsible main menu: full-width panel below the row. */
  .navigation .navbar-collapse{
    float:none !important; clear:both; width:100%; flex:1 1 100%; order:4;
    display:none; margin:0; padding:6px 0 2px;
    max-height:calc(100vh - 64px); overflow-y:auto; overscroll-behavior:contain;
  }
  .navigation .navbar-collapse.open{ display:block !important; }
  .navigation .navbar-collapse > ul{ display:flex !important; flex-direction:column; gap:2px; }
  .navigation .navbar-collapse > ul > li{ float:none !important; width:100%; position:relative; }
  .navigation .navbar-collapse > ul > li > a{
    white-space:normal; padding:9px 12px !important; line-height:1.4; border-radius:8px;
  }

  /* Touch/click dropdowns: static, indented, expand via .open (JS in footer). */
  .navigation ul li.has-dropdown > ul.dropdown-menu{
    position:static !important; float:none; width:100%; min-width:0;
    box-shadow:none; border:0; border-radius:0; background:rgba(255,255,255,.06);
    padding:0; margin:2px 0 4px; display:none;
  }
  .navigation ul li.has-dropdown.open > ul.dropdown-menu,
  .navigation ul li.has-dropdown > a[aria-expanded="true"] + ul.dropdown-menu{ display:block; }
  .navigation ul li.has-dropdown > ul.dropdown-menu li{ float:none; width:100%; }
  .navigation ul li.has-dropdown > ul.dropdown-menu li a{
    color:rgba(255,255,255,.82) !important; padding:8px 16px 8px 28px !important;
    white-space:normal; line-height:1.45;
  }
  .navigation ul li.has-dropdown > ul.dropdown-menu li a:hover{ background:rgba(255,255,255,.08) !important; color:#fff !important; }
  .navigation ul li.has-dropdown > ul.dropdown-menu .divider{ background:rgba(255,255,255,.14); }
  .navigation .nav-right-items .has-dropdown > ul.dropdown-menu{ right:0 !important; left:auto !important; }
}
@media (max-width:640px){
  .navigation .nav-right-items > ul > li:not(.has-dropdown):not(:last-child){ display:none; }
  .navigation .logo{ font-size:15px; max-width:46vw; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
}
CSS;
    }

    private static function isStandalone(?string $routeName): bool
    {
        return is_string($routeName) && in_array($routeName, self::STANDALONE_ROUTES, true);
    }
}
