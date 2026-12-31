<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsSeoTest extends TestCase
{
    public function test_seo_fields_are_bounded_and_images_are_limited_to_http_or_root_paths(): void
    {
        $clean = Settings::sanitizeSeoFields([
            'title' => str_repeat('T', 170),
            'description' => str_repeat('D', 320),
            'image' => 'javascript:alert(1)',
        ]);

        $this->assertSame(160, mb_strlen($clean['title']));
        $this->assertSame(300, mb_strlen($clean['description']));
        $this->assertSame('', $clean['image']);
        $this->assertSame('/images/social.png', Settings::sanitizeSeoFields(['image' => '/images/social.png'])['image']);
        $this->assertSame([], Settings::sanitizeSeoFields(['image' => '//outside.example/image.png']));
    }

    public function test_empty_seo_fields_remove_an_override(): void
    {
        $this->assertSame([], Settings::sanitizeSeoFields([
            'title' => ' ',
            'description' => '',
            'image' => 'javascript:alert(1)',
        ]));
    }
}
