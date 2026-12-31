<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * The dashboard setup checklist meets the Appearance takeover.
 *
 * PNLCS's dashboard shows a five-item "Finish setting up PNLCS" checklist
 * (core DashboardController::setupChecklist()) until setup is complete. The
 * first item — "Upload your logo" — links at the Appearance editor, because
 * that is where the logo card lived. While Studio owns that editor, the
 * plain link lands on the Style Builder (the middleware's default target),
 * but the logo it asks for lives on Studio's Brand screen: an operator
 * following the checklist the guided way could not find the upload, and the
 * counter sat at "4 of 5 done" with no way to finish the step.
 *
 * This class is the single map from checklist step to the Studio screen that
 * actually completes it. The admin footer script (hooks.php) applies it to
 * the dashboard's checklist anchor. Every other step keeps its own core
 * screen — those routes are not Studio's to own and are left untouched.
 *
 * Nothing here fakes completion: the tick is still core's own check on the
 * real `custom_logo_path` setting, and Studio's Brand screen writes exactly
 * that setting through the same `Setting::set()` call the core editor used
 * (BrandingController::updateAssets mirrors SettingController::uploadLogo).
 */
final class Checklist
{
    /**
     * The checklist step whose completion screen sits inside the Appearance
     * takeover. The step key is what core DashboardController names it.
     */
    public const APPEARANCE_STEP = 'company';

    /** Anchor of the site-logo card on the Brand screen (setup 4/5 step). */
    public const APPEARANCE_FRAGMENT = '#site-logo';

    /**
     * Core checklist step key => Studio route that completes the step.
     * null = the step's own core screen, which Studio does not take over.
     * The keys and their order mirror PNLCS 1.38's DashboardController.
     *
     * @var array<string, string|null>
     */
    private const STEP_TARGETS = [
        // "Upload your logo": the site logo card now lives on Brand
        // ("Site logo & favicon", the former Appearance → Themes cards).
        'company' => 'cloudzy.admin.brand',
        'email'   => null,
        'gateway' => null,
        'server'  => null,
        'product' => null,
    ];

    /**
     * The Studio route that completes a checklist step, or null when the
     * step's own core screen stays in charge.
     */
    public static function targetForStep(string $key): ?string
    {
        return self::STEP_TARGETS[$key] ?? null;
    }

    /**
     * True when Studio owns the screen this step must be completed on.
     */
    public static function isStudioOwnedStep(string $key): bool
    {
        return self::targetForStep($key) !== null;
    }

    /**
     * Optional page anchor that lands directly on the card completing the
     * step (the site-logo card on Brand); empty for steps without one.
     */
    public static function fragmentForStep(string $key): string
    {
        return $key === self::APPEARANCE_STEP ? self::APPEARANCE_FRAGMENT : '';
    }

    /**
     * The checklist steps in the order the dashboard prints them.
     *
     * @return list<string>
     */
    public static function steps(): array
    {
        return array_keys(self::STEP_TARGETS);
    }
}
