<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Checklist;
use PHPUnit\Framework\TestCase;

/**
 * The dashboard setup checklist under the Appearance takeover — no PNLCS
 * boot required. PNLCS 1.38 prints five steps (core DashboardController
 * ::setupChecklist()) and the first one, "Upload your logo", links at the
 * Appearance editor Studio replaces. These tests pin the step → Studio
 * screen map, and that the hooks.php script applies it to the checklist's
 * own anchor without faking the tick: completion stays core's own check on
 * the real custom_logo_path setting, which only Studio's Brand screen
 * writes for the operator (the same call the core editor made).
 */
final class ChecklistTest extends TestCase
{
    public function test_the_five_core_steps_are_pinned_in_dashboard_order(): void
    {
        // Core DashboardController::setupChecklist(), PNLCS 1.38.0. A new or
        // renamed step must be mapped here deliberately, not silently.
        $this->assertSame(
            ['company', 'email', 'gateway', 'server', 'product'],
            Checklist::steps()
        );
    }

    public function test_the_logo_step_points_at_the_brand_screen(): void
    {
        $this->assertSame('company', Checklist::APPEARANCE_STEP);
        $this->assertSame('cloudzy.admin.brand', Checklist::targetForStep('company'));
        $this->assertTrue(Checklist::isStudioOwnedStep('company'));
    }

    public function test_every_other_step_keeps_its_core_screen(): void
    {
        // Email, gateway, server and product have screens of their own that
        // Studio does not take over — the checklist must not move them.
        foreach (['email', 'gateway', 'server', 'product'] as $step) {
            $this->assertNull(Checklist::targetForStep($step), "{$step} is not Studio's to own.");
            $this->assertFalse(Checklist::isStudioOwnedStep($step), $step);
        }
    }

    public function test_unknown_steps_claim_nothing(): void
    {
        $this->assertNull(Checklist::targetForStep('domains'));
        $this->assertNull(Checklist::targetForStep(''));
        $this->assertFalse(Checklist::isStudioOwnedStep('logo'));
    }

    public function test_every_studio_target_is_a_real_studio_route_name(): void
    {
        $allowed = [
            'cloudzy.admin.overview',
            'cloudzy.admin.website',
            'cloudzy.admin.brand',
            'cloudzy.admin.theme',
        ];

        foreach (Checklist::steps() as $step) {
            $target = Checklist::targetForStep($step);
            $this->assertTrue(
                $target === null || in_array($target, $allowed, true),
                "Step {$step} points at an unknown Studio route."
            );
        }
    }

    public function test_hooks_resolves_the_checklist_target_through_the_one_map(): void
    {
        $hooks = (string) file_get_contents(dirname(__DIR__).'/hooks.php');

        $this->assertStringContainsString(
            'Checklist::targetForStep(Checklist::APPEARANCE_STEP)',
            $hooks,
            'The footer script must take the checklist target from the Checklist map, not a second copy.'
        );
    }

    public function test_hooks_runs_the_checklist_branch_before_the_generic_relabel_loop(): void
    {
        $hooks = (string) file_get_contents(dirname(__DIR__).'/hooks.php');

        $checklist = strpos($hooks, 'data-cz-checklist-link');
        $generic = strpos($hooks, "document.querySelectorAll('a[href*=\"/admin/settings/appearance\"]')");
        $this->assertNotFalse($checklist, 'The checklist branch is missing.');
        $this->assertNotFalse($generic, 'The generic appearance-link loop is missing.');
        $this->assertLessThan(
            $generic,
            $checklist,
            'The checklist anchor must be retargeted before the generic loop would relabel it.'
        );

        // The generic loop honours the marker the checklist branch sets, so
        // the step keeps its "Upload your logo" label and state title.
        $this->assertStringContainsString(
            "if (link.getAttribute('data-cz-appearance-link') === '1') { continue; }",
            $hooks
        );
    }

    public function test_hooks_finds_the_checklist_card_by_its_language_free_guide_link(): void
    {
        $hooks = (string) file_get_contents(dirname(__DIR__).'/hooks.php');

        // The dashboard card is located by its setup-guide anchor, which is
        // the same markup in every locale — never by translated text.
        $this->assertStringContainsString('docs.pnlcs.com/getting-started/setup-checklist', $hooks);
    }

    public function test_hooks_never_paints_a_tick_or_strike_of_its_own(): void
    {
        $hooks = (string) file_get_contents(dirname(__DIR__).'/hooks.php');

        // No fake UI: the pending/done state is core's markup (the &#10003;
        // bullet and the line-through), and the script must only change
        // where the step link goes.
        $this->assertStringNotContainsString('&#10003;', $hooks);
        $this->assertStringNotContainsString('line-through', $hooks);
    }

    public function test_the_step_completes_through_the_real_core_setting(): void
    {
        $branding = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/BrandingController.php');

        // Genuine completion: uploading on Brand writes the exact setting
        // core's checklist reads (custom_logo_path), the same way the core
        // editor did — the tick moves because the work was done.
        $this->assertStringContainsString(
            "Setting::set('custom_logo_path', '/branding/'.\$filename, 'appearance')",
            $branding
        );
    }

    public function test_logo_step_links_directly_to_the_site_logo_card_on_brand(): void
    {
        $hooks = (string) file_get_contents(dirname(__DIR__).'/hooks.php');
        $brand = (string) file_get_contents(dirname(__DIR__).'/resources/views/admin/brand.blade.php');

        $this->assertSame('#site-logo', Checklist::APPEARANCE_FRAGMENT);
        $this->assertSame('#site-logo', Checklist::fragmentForStep('company'));
        $this->assertSame('', Checklist::fragmentForStep('email'));
        $this->assertStringContainsString(
            'Checklist::fragmentForStep(Checklist::APPEARANCE_STEP)',
            $hooks
        );
        $this->assertStringContainsString('id="site-logo"', $brand);

        // The optional copy is explicit, only offered while no site logo
        // exists, and stores an independent re-encoded file.
        $this->assertStringContainsString('use_studio_logo', $brand);
        $this->assertStringContainsString("\$logoPath === '' && !empty(\$studioLogoAvailable)", $brand);
        $this->assertStringContainsString('copyStudioLogoAsSiteLogo()', (string) file_get_contents(
            dirname(__DIR__).'/Http/Controllers/BrandingController.php'
        ));
    }
}
