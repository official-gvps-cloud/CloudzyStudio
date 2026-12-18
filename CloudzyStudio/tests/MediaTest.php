<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Media;
use PHPUnit\Framework\TestCase;

final class MediaTest extends TestCase
{
    public function test_known_media_keys_are_detected_in_nested_documents(): void
    {
        $documents = [
            ['page' => ['sections' => [[
                'bg_image' => '/branding/cloudzy/hero.webp',
                'columns' => [['widgets' => [[
                    'type' => 'image',
                    'props' => ['src' => 'branding\\cloudzy\\logo.png'],
                ]]]],
            ]]]],
        ];

        $this->assertTrue(Media::containsKnownReference($documents, 'branding/cloudzy/logo.png'));
        $this->assertTrue(Media::containsKnownReference($documents, 'branding/cloudzy/hero.webp'));
        $this->assertFalse(Media::containsKnownReference($documents, 'branding/cloudzy/unused.png'));
    }

    public function test_reference_scan_ignores_unrelated_text_and_unsafe_paths(): void
    {
        $documents = [
            ['text' => 'branding/cloudzy/shared.png'],
            ['src' => 'branding/cloudzy/../outside.png'],
        ];

        $this->assertFalse(Media::containsKnownReference($documents, 'branding/cloudzy/shared.png'));
        $this->assertFalse(Media::containsKnownReference($documents, 'branding/cloudzy/outside.png'));
        $this->assertFalse(Media::containsKnownReference($documents, '../outside.png'));
    }
}
