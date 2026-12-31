<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\NewsletterEndpoint;
use PHPUnit\Framework\TestCase;

final class NewsletterEndpointTest extends TestCase
{
    public function test_accepts_explicit_same_origin_and_https_endpoints(): void
    {
        $origin = 'https://shop.example.test';

        $this->assertSame('/newsletter/subscribe', NewsletterEndpoint::resolve('/newsletter/subscribe', $origin));
        $this->assertSame('https://shop.example.test:443/newsletter', NewsletterEndpoint::resolve('https://shop.example.test:443/newsletter', $origin));
        $this->assertSame('https://lists.example.net/subscribe', NewsletterEndpoint::resolve('https://lists.example.net/subscribe', $origin));
        $this->assertNull(NewsletterEndpoint::resolve('http://lists.example.net/subscribe', $origin));
    }

    public function test_rejects_missing_or_unsafe_newsletter_endpoints(): void
    {
        $origin = 'https://shop.example.test';

        foreach ([null, '', '   ', '//lists.example.net/subscribe', 'javascript:alert(1)', 'https://user:pass@lists.example.net/subscribe', 'https://lists.example.net/subscribe?email=person@example.test', 'https://lists.example.net/subscribe#form', 'http://other.example.test/subscribe', "https://lists.example.net/subscribe\nX-Evil: yes"] as $endpoint) {
            $this->assertNull(NewsletterEndpoint::resolve($endpoint, $origin), is_string($endpoint) ? $endpoint : 'missing endpoint');
        }
    }

    public function test_form_markup_uses_post_and_escapes_configured_action(): void
    {
        $widget = file_get_contents(dirname(__DIR__, 4).'/themes/cloudzy/views/page/widget.blade.php');
        $this->assertIsString($widget);
        $this->assertStringContainsString('action="{{ route(\'client.contact.submit\') }}" method="POST"', $widget);
        $this->assertStringContainsString('action="{{ $czNewsletterEndpoint }}" method="POST"', $widget);
        $this->assertStringNotContainsString('method="GET"', $widget);
        $this->assertStringContainsString('name="consent" value="1" required', $widget);
        $this->assertStringContainsString('@if($czNewsletterEndpoint)', $widget);
        $this->assertStringContainsString('Newsletter signup is not configured', $widget);
        $this->assertStringContainsString('{{ session(\'success\') }}', $widget);
        $this->assertStringContainsString('{{ $error }}', $widget);
        $this->assertStringContainsString('@csrf', $widget);
        $this->assertStringContainsString('@include(\'client.partials.recaptcha\', [\'form\' => \'contact\'])', $widget);
    }
}
