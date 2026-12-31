<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Compilers\BladeCompiler;
use PHPUnit\Framework\TestCase;

final class StudioRoutesTest extends TestCase
{
    public function test_editor_views_compile_to_valid_php(): void
    {
        $compiler = new BladeCompiler(new Filesystem(), sys_get_temp_dir());
        $views = dirname(__DIR__).'/resources/views/admin/';
        foreach (glob($views.'*.blade.php') as $file) {
            try {
                $compiled = $compiler->compileString(file_get_contents($file));
                token_get_all($compiled, TOKEN_PARSE);
                $this->assertNotEmpty($compiled, basename($file));
            } catch (\ParseError $error) {
                $this->fail(basename($file).': '.$error->getMessage());
            }
        }
    }

    public function test_content_editors_keep_staff_guards_and_email_permission(): void
    {
        $container = new Container();
        $router = new Router(new Dispatcher($container), $container);
        $original = Route::getFacadeRoot();
        Route::swap($router);
        try {
            require dirname(__DIR__).'/routes.php';
        } finally {
            if ($original === null) {
                Route::clearResolvedInstance('router');
            } else {
                Route::swap($original);
            }
        }

        $editors = [];
        foreach ($router->getRoutes() as $route) {
            if (! preg_match('~^admin/cloudzy/(pages|emails)(?:/|$)~', $route->uri(), $match)) {
                continue;
            }
            $name = $match[1];
            $guards = $route->middleware();
            foreach (['web', 'admin.auth', 'admin.2fa', 'admin.permission:manage_settings'] as $guard) {
                $this->assertContains($guard, $guards, $route->uri());
            }
            if ($name === 'emails') {
                $this->assertContains('admin.permission:manage_email_templates', $guards, $route->uri());
            }
            [$controller, $method] = explode('@', $route->getActionName());
            $this->assertTrue(method_exists($controller, $method), $route->getActionName());
            $editors[$name][] = $route->methods()[0];
        }
        foreach (['pages', 'emails'] as $name) {
            $this->assertContains('GET', $editors[$name] ?? []);
            $this->assertNotEmpty(array_intersect(['POST', 'PUT', 'PATCH'], $editors[$name]));
        }
    }
}
