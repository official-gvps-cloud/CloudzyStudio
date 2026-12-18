<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Style;
use PHPUnit\Framework\TestCase;

final class SettingsImportTest extends TestCase
{
    public function test_full_export_requires_kind_schema_and_a_full_configuration_shape(): void
    {
        $payload = $this->fullExport();
        $this->assertTrue(Settings::isValidFullExport($payload));

        unset($payload['kind']);
        $this->assertTrue(Settings::isValidFullExport($payload), 'Legacy full exports without a kind remain accepted.');

        $styleOnly = [
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-style',
            'schema' => Settings::SCHEMA,
            'inputs' => Style::presetInputs('clearwater'),
        ];
        $this->assertFalse(Settings::isValidFullExport($styleOnly));

        $legacy = $this->fullExport();
        unset($legacy['seo']);
        $this->assertTrue(Settings::isValidFullExport($legacy), 'Exports written before SEO settings existed remain valid.');

        $seoOnly = $this->fullExport();
        $seoOnly['seo'] = ['seo' => ['home' => ['title' => 'Home']]];
        $this->assertTrue(Settings::isValidFullExport($seoOnly));
        $seoOnly['seo']['seo'] = ['home' => 'not-an-array'];
        $this->assertFalse(Settings::isValidFullExport($seoOnly));
    }

    public function test_full_export_rejects_unknown_kind_schema_excess_depth_and_size(): void
    {
        $payload = $this->fullExport();
        $payload['kind'] = 'cloudzy-style';
        $this->assertFalse(Settings::isValidFullExport($payload));

        $payload = $this->fullExport();
        $payload['schema'] = Settings::SCHEMA + 1;
        $this->assertFalse(Settings::isValidFullExport($payload));

        $payload = $this->fullExport();
        $payload['page'] = ['schema' => 999];
        $this->assertFalse(Settings::isValidFullExport($payload));

        $payload = $this->fullExport();
        $payload['layout'] = ['navigation' => ['sidebar']];
        $this->assertFalse(Settings::isValidFullExport($payload));

        $payload = $this->fullExport();
        $nested = 'leaf';
        for ($i = 0; $i < Settings::MAX_IMPORT_DEPTH; $i++) {
            $nested = ['nested' => $nested];
        }
        $payload['footer'] = $nested;
        $this->assertFalse(Settings::isValidFullExport($payload));

        $payload = $this->fullExport();
        $payload['footer'] = ['oversized' => str_repeat('x', Settings::MAX_IMPORT_BYTES)];
        $this->assertFalse(Settings::isValidFullExport($payload));
    }

    public function test_full_export_validates_decoration_and_accepts_legacy_swirl(): void
    {
        $payload = $this->fullExport();
        $payload['decoration'] = ['schema' => Settings::SCHEMA, 'decoration' => 'swirl'];
        $this->assertTrue(Settings::isValidFullExport($payload));

        $payload['decoration']['decoration'] = 'evil<script>';
        $this->assertFalse(Settings::isValidFullExport($payload));
    }

    public function test_versioned_page_and_section_exports_validate_their_shapes(): void
    {
        $page = [
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-page',
            'schema' => 1,
            'name' => 'Home',
            'page' => ['schema' => 1, 'sections' => []],
        ];
        $this->assertTrue(Settings::isValidPageExport($page));
        $page['schema'] = 2;
        $this->assertFalse(Settings::isValidPageExport($page));
        $page['schema'] = 1;
        $page['page']['sections'] = array_fill(0, 41, []);
        $this->assertFalse(Settings::isValidPageExport($page));

        $section = [
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-section',
            'schema' => 1,
            'name' => 'Hero',
            'section' => ['layout' => 'full', 'columns' => [['widgets' => []]]],
        ];
        $this->assertTrue(Settings::isValidSectionExport($section));
        $section['schema'] = 2;
        $this->assertFalse(Settings::isValidSectionExport($section));
        $section['schema'] = 1;
        $section['section'] = ['layout' => 'unknown', 'columns' => []];
        $this->assertFalse(Settings::isValidSectionExport($section));
    }

    public function test_full_export_accepts_new_saved_libraries_and_legacy_exports_omit_them(): void
    {
        $payload = $this->fullExport();
        $payload['page_library'] = [
            'Home' => ['label' => 'Home', 'saved_at' => '2026-12-16T00:00:00Z', 'document' => ['schema' => 1, 'sections' => []]],
        ];
        $payload['section_library'] = [
            'Hero' => ['label' => 'Hero', 'saved_at' => '2026-12-16T00:00:00Z', 'section' => ['layout' => 'full', 'columns' => [['widgets' => []]]]],
        ];
        $this->assertTrue(Settings::isValidFullExport($payload));
        $payload['section_library']['Hero']['section'] = ['layout' => 'unknown', 'columns' => []];
        $this->assertFalse(Settings::isValidFullExport($payload));
        $this->assertTrue(Settings::isValidFullExport($this->fullExport()), 'Backups created before saved asset libraries remain valid.');
    }

    public function test_style_import_rejects_invalid_metadata_and_oversized_payload_before_storage(): void
    {
        $base = [
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-style',
            'schema' => Settings::SCHEMA,
            'inputs' => Style::presetInputs('clearwater'),
        ];
        $this->assertFalse(Settings::importStyle('bad', array_replace($base, ['kind' => 'cloudzy-studio'])));
        $this->assertFalse(Settings::importStyle('bad', array_replace($base, ['schema' => Settings::SCHEMA + 1])));
        $this->assertFalse(Settings::importStyle('bad', array_replace($base, ['oversized' => str_repeat('x', 1024 * 1024)])));
    }

    /** @return array<string, mixed> */
    private function fullExport(): array
    {
        return [
            'schema' => Settings::SCHEMA,
            'addon' => Settings::ADDON,
            'kind' => 'cloudzy-studio',
            'decoration' => ['schema' => Settings::SCHEMA, 'decoration' => 'default'],
            'style' => [
                'schema' => Settings::SCHEMA,
                'preset' => 'clearwater',
                'inputs' => Style::presetInputs('clearwater'),
                'overrides' => ['light' => [], 'dark' => []],
            ],
            'styles' => ['schema' => Settings::SCHEMA, 'styles' => []],
            'layout' => [],
            'branding' => [],
            'seo' => [],
            'page' => [],
        ];
    }
}
