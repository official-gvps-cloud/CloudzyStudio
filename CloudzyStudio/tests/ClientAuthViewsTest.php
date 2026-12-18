<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use PHPUnit\Framework\TestCase;

class ClientAuthViewsTest extends TestCase
{
    private function authView(string $name): string
    {
        return file_get_contents(dirname(__DIR__, 4).'/themes/cloudzy/views/client/auth/'.$name.'.blade.php');
    }

    public function test_auth_overrides_fall_back_to_the_core_file_without_recursive_view_resolution(): void
    {
        foreach (['login', 'register', 'forgot-password', 'reset-password'] as $name) {
            $view = $this->authView($name);

            $this->assertStringContainsString("resource_path('views/client/auth/{$name}.blade.php')", $view);
            $this->assertStringContainsString('view()->file(', $view);
            $this->assertStringContainsString('$__data', $view);
            $this->assertStringNotContainsString("view('client.auth.{$name}')", $view);
            $this->assertStringContainsString("find('cloudzy_studio') !== null", $view);
            $this->assertStringContainsString("isActive('cloudzy_studio')", $view);
        }
    }

    public function test_auth_forms_keep_the_core_named_actions_and_security_partials(): void
    {
        $contracts = [
            'login' => ["route('client.login.submit')", "['form' => 'login']", "client.partials.google-button", 'name="remember"'],
            'register' => ["route('client.register.submit')", "client.partials.billing-address-fields", "['form' => 'signup']", "client.partials.google-button", 'name="tos"', 'name="marketing_emails"'],
            'forgot-password' => ["route('client.password.email')", "['form' => 'password']", 'name="email"'],
            'reset-password' => ["route('client.password.update.reset')", 'name="token"', 'name="password_confirmation"'],
        ];

        foreach ($contracts as $name => $needles) {
            $view = $this->authView($name);
            $this->assertStringContainsString('@csrf', $view, "{$name} must retain CSRF protection.");

            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $view, "{$name} is missing {$needle}.");
            }
        }
    }

    public function test_shared_shell_retains_locale_and_client_brand_hooks(): void
    {
        $shell = file_get_contents(dirname(__DIR__, 4).'/themes/cloudzy/views/client/auth/split.blade.php');

        $this->assertStringContainsString('app()->getLocale()', $shell);
        $this->assertStringContainsString('$textDirection', $shell);
        $this->assertStringContainsString("ClientAreaHeadOutput", $shell);
        $this->assertStringContainsString("ClientAreaFooterOutput", $shell);
        $this->assertStringContainsString("partials.locale-alternates", $shell);
        $this->assertStringContainsString("client.auth.shared-brand", $shell);
    }
}
