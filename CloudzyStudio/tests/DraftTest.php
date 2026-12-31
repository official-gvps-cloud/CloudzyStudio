<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Illuminate\Container\Container;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Modules\Addons\CloudzyStudio\Http\Controllers\StyleController;
use Modules\Addons\CloudzyStudio\Support\Draft;
use Modules\Addons\CloudzyStudio\Support\Media;
use Modules\Addons\CloudzyStudio\Support\Page;
use PHPUnit\Framework\TestCase;

final class DraftTest extends TestCase
{
    public function test_only_active_session_drafts_resume_and_protect_media(): void
    {
        $original = Container::getInstance();
        $container = new Container();
        $session = new Store('test', new ArraySessionHandler(120));
        $container->instance('session', $session);
        Container::setInstance($container);
        try {
            $path = 'branding/cloudzy/draft.webp';
            $page = ['sections' => [['bg_image' => $path]]];
            $token = Draft::put(Page::empty());
            self::assertSame($token, Draft::save($token, $page));
            self::assertSame(Page::sanitize($page), Draft::get($token));
            self::assertTrue(Media::isReferenced($path));
            self::assertNull(Draft::get($token."\n"));

            $key = 'cloudzy_studio.website_drafts';
            $entries = $session->get($key);
            $session->forget($key);
            self::assertNull(Draft::get($token));
            $entries[$token]['at'] -= 7201;
            $entries[str_repeat('a', 24)] = ['at' => time(), 'document' => ['schema' => 999, 'sections' => []]];
            $session->put($key, $entries);
            self::assertSame([], Draft::documents());
            self::assertNull(Draft::get($token));
            self::assertNotSame($token, Draft::save($token, $page));
            for ($i = 0; $i < 8; $i++) {
                $latest = Draft::put(Page::empty());
            }
            self::assertCount(8, Draft::documents());
            self::assertSame(Page::empty(), Draft::get($latest));
            self::assertFalse(Media::containsKnownReference(Draft::documents(), $path));
        } finally {
            Container::setInstance($original);
        }
    }

    public function test_style_preview_rejects_malformed_and_oversized_drafts(): void
    {
        $tokens = ['light' => ['primary' => '#2062C4'], 'dark' => ['primary' => '#FFFFFF']];
        $json = json_encode($tokens, JSON_THROW_ON_ERROR);
        self::assertSame($tokens, StyleController::decodeDraft(base64_encode($json)));
        foreach ([[], '!', base64_encode('{'), base64_encode('{"light":1,"dark":[]}'),
            base64_encode($json.str_repeat(' ', 12288))] as $invalid) {
            self::assertNull(StyleController::decodeDraft($invalid));
        }
    }
}
