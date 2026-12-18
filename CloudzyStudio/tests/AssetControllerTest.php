<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Http\Controllers\AssetController;
use PHPUnit\Framework\TestCase;

/**
 * The asset route answers a flat URL (/cloudzy-studio/assets/admin.css) while
 * the files sit in assets/css and assets/js. The controller used to build
 * assets/<name> for every one of them, so every stylesheet and script the
 * Studio and the theme asked for was a 404 - the admin screens rendered
 * unstyled and the page editor's buttons did nothing.
 */
class AssetControllerTest extends TestCase
{
    public function test_every_whitelisted_asset_exists_in_its_subdirectory(): void
    {
        $root = dirname(__DIR__).'/assets';

        foreach (AssetController::ASSETS as $name => [$type, $directory]) {
            $path = $root.'/'.$directory.'/'.$name;

            $this->assertFileExists($path, "Whitelisted asset {$name} is not at {$path}.");
            $this->assertContains($directory, ['css', 'js'], $name);
            $this->assertSame(
                str_ends_with($name, '.css') ? 'text/css' : 'application/javascript',
                $type,
                "The Content-Type of {$name} does not match its extension."
            );
        }
    }

    public function test_the_names_the_views_request_are_whitelisted(): void
    {
        // The URLs the addon's own views print (admin shell, Style Builder,
        // Website tab, Library).
        $requested = ['admin.css', 'builder.js', 'page-builder.js'];

        foreach ($requested as $name) {
            $this->assertArrayHasKey($name, AssetController::ASSETS, "{$name} is requested but not served.");
        }
    }

    public function test_every_asset_name_matches_the_route_pattern(): void
    {
        // The route constraint is what the browser actually hits. A name that
        // is whitelisted but not matched by the pattern is a 404 in disguise
        // (page-builder.js used to be exactly that: the hyphen was refused).
        $names = array_keys(AssetController::ASSETS);
        $views = dirname(__DIR__).'/resources/views';

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            if (preg_match_all("/'asset'\s*=>\s*'([^']+)'/", (string) file_get_contents($file->getPathname()), $m)) {
                $names = array_merge($names, $m[1]);
            }
        }

        foreach (array_unique($names) as $name) {
            $this->assertMatchesRegularExpression(
                '#^'.AssetController::ROUTE_PATTERN.'$#',
                $name,
                "Asset {$name} is whitelisted or printed by a view but the asset route would refuse it."
            );
        }
    }

    public function test_no_whitelisted_name_is_missing_a_file(): void
    {
        // The other direction: a name advertised without a file behind it only
        // produces a 404 that looks like a routing problem.
        $root = dirname(__DIR__).'/assets';

        foreach (array_keys(AssetController::ASSETS) as $name) {
            // The pinned runtime image is Alpine/musl, where PHP's GLOB_BRACE
            // constant is not defined. Scan the css/ and js/ asset directories
            // portably instead of a brace glob so the suite is green on the
            // shipped runtime as well as on glibc/Debian.
            $found = [];
            foreach (['css', 'js'] as $directory) {
                if (is_file($root.'/'.$directory.'/'.$name)) {
                    $found[] = $directory.'/'.$name;
                }
            }
            $this->assertNotEmpty($found, "{$name} is whitelisted but no file matches.");
        }
    }
}
