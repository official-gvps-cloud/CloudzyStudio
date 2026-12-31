<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use PHPUnit\Framework\TestCase;

final class AuthPreviewTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 4).'/'.$path);
    }

    public function test_login_preview_uses_the_split_auth_composition_with_inert_controls(): void
    {
        $login = $this->source('themes/cloudzy/views/cloudzy-preview/login.blade.php');

        foreach ([
            'cz-auth__shell',
            'cz-auth__brand-panel',
            'cz-auth__content',
            "__('client.auth.sign_in')",
            'type="button"',
            'readonly',
        ] as $needle) {
            $this->assertStringContainsString($needle, $login);
        }

        $this->assertStringNotContainsString('<form', $login);
        $this->assertStringNotContainsString('pn-card', $login);
    }

    public function test_preview_shell_loads_auth_styles_and_skips_client_chrome_for_login(): void
    {
        $layout = $this->source('themes/cloudzy/views/cloudzy-preview/layout.blade.php');
        $controller = $this->source('modules/Addons/CloudzyStudio/Http/Controllers/StyleController.php');

        $this->assertStringContainsString("'czPreviewAuth' => \$page === 'login'", $controller);
        $this->assertStringContainsString('css/auth.css', $layout);
        $this->assertStringContainsString('@if($czPreviewAuth)', $layout);
        $this->assertStringContainsString('class="cz-client', $layout);
        $this->assertStringContainsString("' cz-auth'", $layout);
        $this->assertStringContainsString('@if($czPreviewAuth ?? false)', $layout);
        $this->assertStringContainsString("@yield('preview')", $layout);
        $this->assertStringContainsString('@elseif(', $layout);
    }

    public function test_preview_blade_views_compile_without_writing_or_rendering_a_request(): void
    {
        $compiler = new \Illuminate\View\Compilers\BladeCompiler(
            new \Illuminate\Filesystem\Filesystem(),
            dirname(__DIR__, 4)
        );

        foreach ([
            'themes/cloudzy/views/cloudzy-preview/layout.blade.php',
            'themes/cloudzy/views/cloudzy-preview/login.blade.php',
        ] as $path) {
            $compiled = $compiler->compileString($this->source($path));
            $this->assertNotEmpty(token_get_all($compiled, TOKEN_PARSE), "{$path} failed Blade/PHP parsing.");
        }
    }

    public function test_builder_document_and_live_catalogue_widgets_compile_as_blade(): void
    {
        $compiler = new \Illuminate\View\Compilers\BladeCompiler(
            new \Illuminate\Filesystem\Filesystem(),
            dirname(__DIR__, 4)
        );

        foreach ([
            'themes/cloudzy/views/cloudzy-preview/website.blade.php',
            'themes/cloudzy/views/page/document.blade.php',
            'themes/cloudzy/views/page/widget.blade.php',
        ] as $path) {
            $compiled = $compiler->compileString($this->source($path));
            $this->assertNotEmpty(token_get_all($compiled, TOKEN_PARSE), "{$path} failed Blade/PHP parsing.");
        }
    }

    public function test_style_and_decoration_messages_are_reapplied_and_reflected_by_auth_css(): void
    {
        $layout = $this->source('themes/cloudzy/views/cloudzy-preview/layout.blade.php');
        $builder = $this->source('modules/Addons/CloudzyStudio/assets/js/builder.js');
        $authCss = $this->source('themes/cloudzy/assets/css/auth.css');
        $themeCss = $this->source('themes/cloudzy/assets/css/theme.css');

        $this->assertStringContainsString("event.origin !== window.location.origin", $layout);
        $this->assertStringContainsString("data.type === 'cloudzy-style'", $layout);
        $this->assertStringContainsString("data.type === 'cloudzy-decoration'", $layout);
        $this->assertStringContainsString('function handlePreviewLoad()', $builder);
        $this->assertStringContainsString('previewFrame.addEventListener(\'load\', handlePreviewLoad)', $builder);
        $this->assertStringContainsString("type: 'cloudzy-decoration'", $builder);
        $this->assertStringContainsString("[name=\"decoration\"]", $builder);
        $this->assertStringContainsString('data-cz-decoration="default"', $authCss);
        $this->assertStringContainsString('data-cz-decoration="none"', $themeCss);
        $this->assertStringContainsString('.cz-auth__brand-panel::before', $authCss);
    }
}
