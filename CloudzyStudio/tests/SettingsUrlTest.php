<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\Page;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Url;
use PHPUnit\Framework\TestCase;

/**
 * Shared promo/footer URL policy, without booting PNLCS or storage.
 */
final class SettingsUrlTest extends TestCase
{
    private function sanitize(string $url): ?string
    {
        $method = new \ReflectionMethod(Settings::class, 'sanitizeLinkUrl');
        $method->setAccessible(true);

        return $method->invoke(null, $url);
    }

    private function invoke(string $method, array $arguments): mixed
    {
        $reflection = new \ReflectionMethod(Settings::class, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke(null, ...$arguments);
    }

    public function test_promo_and_footer_urls_keep_unicode_idn_and_space_paths(): void
    {
        $safe = [
            '/path', '/über uns', '#anchor', '#über uns',
            'http://example.test', 'https://example.test/über uns?q=hello world#a b',
            'https://例え.テスト/パス', 'https://bücher.example/über uns',
            'https://xn--r8jz45g.xn--zckzah/path',
        ];
        foreach ($safe as $url) {
            $this->assertSame($url, $this->sanitize($url));
        }
    }

    public function test_promo_and_footer_urls_reject_ambiguous_or_unsafe_values(): void
    {
        $unsafe = [
            '', '//host', '/\\host', "/\n/host", "\n/path", 'javascript:alert(1)',
            'data:text/html,bad', 'ftp://example.test/file', 'mailto:hello@example.test',
            'https://', 'https://bad host/path', 'https://example.test/\\path',
        ];
        foreach ($unsafe as $url) {
            $this->assertNull($this->sanitize($url), $url);
        }
    }

    public function test_no_intl_hostname_fallback_is_conservative_with_lengths(): void
    {
        foreach (['例え.テスト', 'bücher.example', 'xn--r8jz45g.xn--zckzah', 'example.test.', 'localhost'] as $host) {
            $this->assertNotNull(Url::asciiHost($host, true), $host);
        }
        $this->assertSame('example.test', Url::asciiHost('example.test.', true));

        $maxHost = str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61);
        $unsafe = [
            '', '.', '..', 'example..', '.example', 'bad host', '-bad.example',
            'bad-.example', 'a_b.example', str_repeat('a', 64).'.example', $maxHost.'.xx',
        ];
        foreach ($unsafe as $host) {
            $this->assertNull(Url::asciiHost($host, true), $host);
        }
        $this->assertSame($maxHost, Url::asciiHost($maxHost, true));
    }

    public function test_no_intl_fallback_validates_existing_ace_labels_like_idna(): void
    {
        // A valid A-label decodes and re-encodes to itself, upper or lower.
        $valid = [
            'xn--bcher-kva.example' => 'xn--bcher-kva.example',
            'xn--bcher-kva' => 'xn--bcher-kva',
            'XN--BCHER-KVA.EXAMPLE' => 'xn--bcher-kva.example',
            'xn--fiqs8s' => 'xn--fiqs8s',
            'xn--80ak6aa92e.com' => 'xn--80ak6aa92e.com',
            'example.com' => 'example.com',
        ];
        foreach ($valid as $host => $expected) {
            $this->assertSame($expected, Url::asciiHost($host, true), $host);
        }

        // Malformed or disallowed payloads are rejected exactly like IDNA:
        // a control-only or undecodable payload, and a host where one label
        // is malformed.
        $invalid = [
            'xn--aaaa',
            'xn--',
            'xn--%',
            'xn--bcher-kva.xn--aaaa.example',
        ];
        foreach ($invalid as $host) {
            $this->assertNull(Url::asciiHost($host, true), $host);
        }

        // The full-URL policy agrees with the host helper.
        $this->assertFalse(Url::isSafeHttpUrl('https://xn--aaaa.example/', true));
        $this->assertTrue(Url::isSafeHttpUrl('https://xn--bcher-kva.example/', true));
    }

    public function test_url_helper_maps_idn_dots_and_fullwidth_letters(): void
    {
        $safe = [
            'http://example。com/',
            'http://example．com/',
            'http://example｡com/',
            'http://ｅｘａｍｐｌｅ．ｃｏｍ/',
            'http://Ｂücher.example/',
            'http://ｔｉｇｅｒ.example/',
        ];
        foreach ($safe as $url) {
            $this->assertTrue(Url::isSafeHttpUrl($url, true), $url);
        }
        $this->assertSame('example.com', Url::asciiHost('example。com', true));
        $this->assertSame('example.com', Url::asciiHost('ｅｘａｍｐｌｅ．ｃｏｍ', true));
        $this->assertSame('example.com', Url::asciiHost('example｡com', true));
    }

    public function test_url_helper_fallback_punycode_round_trip_vectors(): void
    {
        // Expected A-labels match both the host's ext-intl idn_to_ascii()
        // and the canonical RFC 3492 Punycode encodings.
        $vectors = [
            'bücher.example' => 'xn--bcher-kva.example',
            'Bücher.example' => 'xn--bcher-kva.example',
            'täst.example' => 'xn--tst-qla.example',
            'Täst.example' => 'xn--tst-qla.example',
            '例え.テスト' => 'xn--r8jz45g.xn--zckzah',
            'xn--r8jz45g.xn--zckzah' => 'xn--r8jz45g.xn--zckzah',
        ];
        foreach ($vectors as $host => $expected) {
            $this->assertSame($expected, Url::asciiHost($host, true), $host);
            $this->assertTrue(Url::isSafeHttpUrl('http://'.$host.'/', true), 'accept '.$host);
            $this->assertTrue(Url::isSafeHttpUrl('https://'.$host.'/', true), 'accept https '.$host);
        }
    }

    public function test_url_helper_fallback_rejects_overlong_and_unsafe_labels(): void
    {
        // Many distinct non-ASCII code points so the xn-- encoded payload
        // genuinely exceeds the 63-byte label cap (repeated code points
        // collapse in Punycode and would stay under it).
        $overlongPunycode = "\u{3B1}\u{3B2}\u{3B3}\u{3B4}\u{3B5}\u{3B6}\u{3B7}\u{3B8}\u{3B9}\u{3BA}\u{3BB}\u{3BC}\u{3BD}\u{3BE}\u{3BF}\u{3C0}\u{3C1}\u{3C2}\u{3C3}\u{3C4}\u{3C5}\u{3C6}\u{3C7}\u{3C8}\u{3C9}"
            ."\u{410}\u{411}\u{412}\u{413}\u{414}\u{415}\u{416}\u{417}\u{418}\u{419}\u{41A}\u{41B}\u{41C}\u{41D}\u{41E}\u{41F}\u{420}\u{421}\u{422}\u{423}\u{424}\u{425}\u{426}\u{427}\u{428}\u{429}\u{42A}\u{42B}\u{42C}\u{42D}\u{42E}\u{42F}"
            .'abcdefghijklmnopqrstuvwxyz'
            .'.example';
        $overlongHost = str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 62);
        $unsafe = [
            '', '.', '..', 'example..', '.example', '-bad.example', 'bad-.example',
            'a_b.example', str_repeat('a', 64).'.example', $overlongHost, $overlongPunycode,
        ];
        foreach ($unsafe as $host) {
            $this->assertNull(Url::asciiHost($host, true), $host);
            $this->assertFalse(Url::isSafeHttpUrl('http://'.$host.'/', true), 'reject '.$host);
        }
    }

    public function test_url_helper_fallback_rejects_bidi_combining_and_joiners(): void
    {
        $unsafe = [
            "\u{05E2}\u{05D1}\u{05E8}\u{05D9}\u{05EA}.example", // Hebrew
            "\u{062D}\u{0633}\u{0627}\u{0628}.example",          // Arabic
            "e\u{0301}xample",                                  // combining acute
            "a\u{200D}b.example",                               // ZWJ
            "a\u{200C}b.example",                               // ZWNJ
            "a\u{202E}b.example",                               // RLO override
        ];
        foreach ($unsafe as $host) {
            $this->assertNull(Url::asciiHost($host, true), $host);
            $this->assertFalse(Url::isSafeHttpUrl('http://'.$host.'/', true), 'reject '.$host);
        }
    }

    public function test_url_helper_lowercases_and_keeps_ipv6_port_and_userinfo(): void
    {
        $this->assertSame('example.com', Url::asciiHost('EXAMPLE.COM', true));
        $this->assertSame('example.com', Url::asciiHost('Example.Com', true));
        $this->assertTrue(Url::isSafeHttpUrl('https://EXAMPLE.COM/a?q=1#f', true));
        $this->assertTrue(Url::isSafeHttpUrl('https://[::1]/', true));
        $this->assertTrue(Url::isSafeHttpUrl('https://user:pass@example.com:8080/path?q=1', true));
        $this->assertTrue(Url::isSafeHttpUrl('https://127.0.0.1/', true));
        $this->assertTrue(Url::isSafeHttpUrl('https://localhost/', true));
    }

    public function test_settings_and_page_callers_agree_on_the_same_url_inputs(): void
    {
        foreach ([
            'https://bücher.example/path',
            'https://example。com/x',
            'https://xn--r8jz45g.xn--zckzah/パス',
            'https://example.test/über uns?q=hello world#a b',
            '//host', 'javascript:alert(1)', 'https://bad host/', 'https://', '',
            '/un', '#anchor', 'ftp://example.test/file',
        ] as $url) {
            $fromSettings = $this->sanitize($url);
            $fromPage = Page::url($url);
            if ($fromSettings === null) {
                $this->assertSame('#', $fromPage, $url);
            } else {
                $this->assertSame($fromSettings, $fromPage, $url);
            }
        }
    }

    public function test_saved_footer_and_promo_urls_use_the_same_policy(): void
    {
        $footer = $this->invoke('sanitizeFooter', [['url' => 'https://例え.テスト/パス']]);
        $this->assertSame('https://例え.テスト/パス', $footer['url']);

        $footer = $this->invoke('sanitizeFooter', [['url' => "\n/path"]]);
        $this->assertSame('', $footer['url']);

        $promo = $this->invoke('sanitizeNavPromo', [[
            'enabled' => true,
            'text' => 'Hosting',
            'button_label' => 'Open',
            'button_url' => 'https://例え.テスト/パス',
        ]]);
        $this->assertSame('https://例え.テスト/パス', $promo['button_url']);

        $promo = $this->invoke('sanitizeNavPromo', [[
            'enabled' => true,
            'text' => 'Hosting',
            'button_label' => 'Open',
            'button_url' => "\t//untrusted.example",
        ]]);
        $this->assertSame(Settings::NAV_PROMO_DEFAULTS['button_url'], $promo['button_url']);
    }
}
