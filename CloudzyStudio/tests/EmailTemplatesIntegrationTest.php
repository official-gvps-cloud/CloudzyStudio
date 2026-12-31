<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Http\Controllers\EmailTemplatesController;
use Modules\Addons\CloudzyStudio\Support\EmailTemplates;
use PHPUnit\Framework\TestCase;

/**
 * Wiring for the Emails screen, verified against the source files themselves
 * so the test runs the same way from the repo and from a synced PNLCS addon
 * folder.
 *
 * The three "shared file" tests describe the integration snippets that join
 * this feature to the addon's shared routes/layout/asset whitelist. When one
 * fails, the message names the file and what must be present — apply the
 * snippet from the feature report and re-run.
 */
final class EmailTemplatesIntegrationTest extends TestCase
{
    private function addonDir(): string
    {
        return __DIR__.'/..';
    }

    private function readAddonFile(string $relative): string
    {
        $path = $this->addonDir().'/'.$relative;
        if (! is_file($path)) {
            $this->fail("Missing addon file: $relative");
        }

        return (string) file_get_contents($path);
    }

    /* ── dedicated files exist and are loadable ───────────────────────── */

    public function test_engine_controller_views_assets_and_tests_exist(): void
    {
        foreach ([
            'Support/EmailBlocks.php',
            'Support/EmailHistory.php',
            'Support/EmailTemplates.php',
            'Http/Controllers/EmailTemplatesController.php',
            'resources/views/admin/emails.blade.php',
            'resources/views/admin/emails-preview.blade.php',
            'assets/js/email-templates.js',
            'assets/css/emails.css',
        ] as $relative) {
            $this->assertFileIsReadable($this->addonDir().'/'.$relative);
        }
    }

    public function test_engine_class_is_autoloadable_and_pure(): void
    {
        $this->assertTrue(class_exists(EmailTemplatesController::class));
        $this->assertTrue(method_exists(EmailTemplatesController::class, 'index'));
        $this->assertTrue(method_exists(EmailTemplatesController::class, 'save'));
        $this->assertTrue(method_exists(EmailTemplatesController::class, 'reset'));
        $this->assertTrue(method_exists(EmailTemplatesController::class, 'preview'));
        $this->assertTrue(method_exists(EmailTemplatesController::class, 'previewDraft'));
        $this->assertTrue(method_exists(EmailTemplatesController::class, 'history'));
        $this->assertTrue(method_exists(EmailTemplatesController::class, 'restoreHistory'));

        // The engine must never reach for a mailer, a queue or the database.
        foreach (['Support/EmailTemplates.php', 'Support/EmailBlocks.php'] as $relative) {
            $source = $this->readAddonFile($relative);
            $this->assertStringNotContainsString('Mail::', $source, $relative);
            $this->assertStringNotContainsString('Mailable', $source, $relative);
            $this->assertStringNotContainsString('DB::', $source, $relative);
            $this->assertStringNotContainsString('Queue', $source, $relative);
        }
    }

    /* ── permission: the core screen's own, never a substitute ────────── */

    public function test_the_permission_is_the_core_email_templates_permission(): void
    {
        $this->assertSame('manage_email_templates', EmailTemplates::PERMISSION);

        $source = $this->readAddonFile('Http/Controllers/EmailTemplatesController.php');
        $this->assertStringNotContainsString('manage_settings', $source, 'the controller must not widen or replace the email permission');
    }

    /* ── shared file: routes.php ──────────────────────────────────────── */

    public function test_routes_register_the_email_screen_behind_the_core_permission(): void
    {
        $routes = $this->readAddonFile('routes.php');

        $this->assertStringContainsString('EmailTemplatesController::class', $routes, 'routes.php: import and use EmailTemplatesController (snippet 1)');
        $this->assertStringContainsString("admin.permission:".EmailTemplates::PERMISSION, $routes, 'routes.php: the email route group must require the core permission (snippet 1)');

        $expected = [
            "Route::get('emails'",
            "Route::post('emails/{template}'",
            "Route::post('emails/{template}/reset'",
            "Route::get('emails/{template}/preview'",
            "Route::post('emails/{template}/preview'",
            "Route::get('emails/{template}/history'",
            "Route::post('emails/{template}/history/{id}/restore'",
            "'emails'",
            "'emails.save'",
            "'emails.reset'",
            "'emails.preview'",
            "'emails.preview-draft'",
            "'emails.history'",
            "'emails.history.restore'",
            "'index'",
            "'save'",
            "'reset'",
            "'preview'",
            "'previewDraft'",
            "'history'",
            "'restoreHistory'",
        ];
        foreach ($expected as $needle) {
            $this->assertStringContainsString($needle, $routes, 'routes.php: missing '.$needle.' (snippet 1)');
        }
    }

    /* ── shared file: layout.blade.php ────────────────────────────────── */

    public function test_layout_links_the_emails_tab_for_staff_with_the_permission(): void
    {
        $layout = $this->readAddonFile('resources/views/admin/layout.blade.php');

        $this->assertStringContainsString("cloudzy.admin.emails", $layout, 'layout.blade.php: the Emails tab link is missing (snippet 2)');
        $this->assertStringContainsString('manage_email_templates', $layout, 'layout.blade.php: the tab must only render for staff holding the permission (snippet 2)');
        $this->assertStringContainsString("'emails'", $layout, 'layout.blade.php: the tab active-state check is missing (snippet 2)');
    }

    /* ── shared file: AssetController whitelist ───────────────────────── */

    public function test_both_screen_assets_are_whitelisted_on_the_asset_route(): void
    {
        $assetController = $this->readAddonFile('Http/Controllers/AssetController.php');
        $this->assertStringContainsString("'emails.css'", $assetController, 'AssetController: whitelist emails.css (snippet 3)');
        $this->assertStringContainsString("'email-templates.js'", $assetController, 'AssetController: whitelist email-templates.js (snippet 3)');

        // And the files behind the names really exist.
        foreach (['emails.css' => 'text/css', 'email-templates.js' => 'application/javascript'] as $name => $type) {
            $this->assertFileIsReadable($this->addonDir().'/assets/'.($type === 'text/css' ? 'css' : 'js').'/'.$name);
        }
    }

    /* ── the screen itself keeps the safety contract ──────────────────── */

    public function test_the_preview_is_embedded_sandboxed_without_scripts(): void
    {
        $view = $this->readAddonFile('resources/views/admin/emails.blade.php');

        $this->assertStringContainsString('sandbox=""', $view, 'emails.blade.php: the preview iframe must carry sandbox=""');
        $this->assertStringContainsString('referrerpolicy="no-referrer"', $view, 'emails.blade.php: the preview iframe must not leak the admin origin');
        $this->assertStringNotContainsString('allow-scripts', $view);
    }

    public function test_the_preview_response_sends_a_locked_down_csp(): void
    {
        $controller = $this->readAddonFile('Http/Controllers/EmailTemplatesController.php');

        $this->assertStringContainsString("default-src 'none'", $controller);
        $this->assertStringContainsString("frame-ancestors 'self'", $controller);
        $this->assertStringContainsString('nosniff', $controller);
        // Draft previews carry unpublished content: never cacheable.
        $this->assertStringContainsString("'Cache-Control', 'no-store, private'", $controller);
    }

    public function test_the_view_wires_the_block_builder_and_history_hooks(): void
    {
        $view = $this->readAddonFile('resources/views/admin/emails.blade.php');

        foreach ([
            'data-cz-mail-form',
            'data-cz-mail-subject',
            'data-cz-mail-message',
            'data-cz-mail-chips',
            'data-cz-mail-unresolved',
            'data-cz-mail-preview',
            'data-cz-mail-reset',
            'data-cz-mail-autosubmit',
            'data-cz-mail-search',
            'data-cz-mail-count',
            'data-cz-mail-frame',
            'data-cz-mail-blocks',
            'data-cz-mail-block-controls',
            'data-cz-mail-source',
            'data-cz-mail-mode="blocks"',
            'data-cz-mail-mode="source"',
            'data-cz-mail-add="heading"',
            'data-cz-mail-add="paragraph"',
            'data-cz-mail-add="button"',
            'data-cz-mail-add="divider"',
            'data-cz-mail-history',
            'data-cz-mail-history-panel',
            'data-cz-mail-history-list',
            'data-cz-mail-history-status',
            'data-cz-mail-close-history',
        ] as $hook) {
            $this->assertStringContainsString($hook, $view, 'emails.blade.php: missing '.$hook);
        }

        $this->assertStringContainsString("'previewDraftUrl'", $view);
        $this->assertStringContainsString("'historyUrl'", $view);
        $this->assertStringContainsString("'restoreUrl'", $view);
        $this->assertStringContainsString("'fields' => \$fields", $view);
    }

    public function test_preview_and_outgoing_mail_share_the_email_blocks_renderer(): void
    {
        $engine = $this->readAddonFile('Support/EmailTemplates.php');
        $this->assertStringContainsString('EmailBlocks::render($body, $style)', $engine);
        $this->assertStringContainsString('EmailBlocks::renderTemplate(', $engine);

        // Parse-then-substitute: the block engine exposes renderTemplate /
        // substitute, and the provider registers the MessageSending capture.
        $blocks = $this->readAddonFile('Support/EmailBlocks.php');
        $this->assertStringContainsString('public static function renderTemplate(string $template, array $vars, array $style = []): string', $blocks);
        $this->assertStringContainsString('public static function substitute(string $text, array $vars): string', $blocks);

        $provider = $this->readAddonFile('CloudzyStudioServiceProvider.php');
        $this->assertStringContainsString('EmailRenderContext::class, \'capture\'', $provider);
        $this->assertStringContainsString('\\Illuminate\\Mail\\Events\\MessageSending::class', $provider);
        $this->assertStringContainsString('Event::listen(', $provider);

        $context = $this->readAddonFile('Support/EmailRenderContext.php');
        $this->assertStringContainsString('public static function capture(object $event, ?\\App\\Services\\EmailTemplateService $service = null): void', $context);
        $this->assertStringContainsString('public static function render(string $mergedBody, array $style = []): ?string', $context);
        $this->assertStringContainsString('public static function active(): bool', $context);

        $themeView = dirname(__DIR__, 4).'/themes/cloudzy/views/emails/custom.blade.php';
        $this->assertFileIsReadable($themeView);
        $theme = (string) file_get_contents($themeView);
        $this->assertStringContainsString('class_exists(\\Modules\\Addons\\CloudzyStudio\\Support\\EmailRenderContext::class)', $theme);
        $this->assertStringContainsString('\\Modules\\Addons\\CloudzyStudio\\Support\\EmailRenderContext::render($czBody, $czBlockStyle)', $theme);
        // The merged body is never parsed as EmailBlocks markup any more.
        $this->assertStringNotContainsString('EmailBlocks::render($czBody', $theme);
        $this->assertStringNotContainsString('Support\\EmailBlocks::render(', $theme);
        // Without a verified unmerged context the fallback keeps core's escape + nl2br loop.
        $this->assertStringContainsString('{!! nl2br(e($czParagraph), false) !!}', $theme);
        $this->assertStringNotContainsString('{!! $czBody !!}', $theme);
        $this->assertStringNotContainsString('{!! $body !!}', $theme);

        // The preview passes the same theme tokens the outgoing view uses, so
        // the block body matches colour-for-colour (`frameStyle()`).
        $controller = $this->readAddonFile('Http/Controllers/EmailTemplatesController.php');
        $this->assertStringContainsString('private function frameStyle(array $frame): array', $controller);
        $this->assertStringContainsString("'heading' => (string) \$frame['heading']", $controller);
        $this->assertStringContainsString("'text' => (string) \$frame['ink']", $controller);
        $this->assertStringContainsString("'line' => (string) \$frame['line']", $controller);
        $this->assertStringContainsString("'font' => (string) \$frame['font']", $controller);
        $this->assertSame(2, substr_count($controller, '$this->frameStyle($frame)'));
    }

    public function test_preview_draft_validates_the_same_caps_as_save(): void
    {
        $controller = $this->readAddonFile('Http/Controllers/EmailTemplatesController.php');

        $this->assertSame(2, substr_count($controller, "'subject' => ['nullable', 'string', 'max:'.EmailTemplates::MAX_SUBJECT]"));
        $this->assertSame(2, substr_count($controller, "'message' => ['nullable', 'string', 'max:'.EmailTemplates::MAX_MESSAGE]"));
    }

    public function test_save_snapshots_only_changed_wording_and_restore_reuses_save_semantics(): void
    {
        $controller = $this->readAddonFile('Http/Controllers/EmailTemplatesController.php');

        $this->assertStringContainsString('EmailHistory::push(', $controller);
        $this->assertStringContainsString('EmailHistory::find(', $controller);
        $this->assertStringContainsString('EmailTemplates::bodyChanged($template, $message)', $controller);
        $this->assertStringContainsString("preg_match('/^[a-f0-9]{12}$/', \$id)", $controller);
        // Never a mailer in this controller either.
        $this->assertStringNotContainsString('Mail::', $controller);
        $this->assertStringNotContainsString('Mailable', $controller);
        $this->assertStringNotContainsString('Queue', $controller);
    }
}
