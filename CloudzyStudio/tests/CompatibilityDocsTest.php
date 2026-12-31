<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use PHPUnit\Framework\TestCase;

final class CompatibilityDocsTest extends TestCase
{
    public function test_readme_and_diagnostics_name_pnlcs_140_support(): void
    {
        $readme = (string) file_get_contents(dirname(__DIR__).'/README.md');
        $this->assertStringContainsString('1.38.x–1.40.x', $readme);
        $this->assertStringContainsString('1.40.0', $readme);
        $this->assertStringNotContainsString('PNLCS 1.37.x or 1.38.x', $readme);

        $settings = (string) file_get_contents(dirname(__DIR__).'/Support/Settings.php');
        $this->assertStringContainsString("'1.38.x–1.40.x (1.40.0 reviewed; theme declares >=1.37 <2)'", $settings);
    }
}
