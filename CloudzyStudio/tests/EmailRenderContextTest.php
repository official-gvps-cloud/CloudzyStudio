<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Models\Client;
use App\Models\EmailTemplate;
use App\Services\AddonManager;
use App\Services\EmailTemplateService;
use Illuminate\Container\Container;
use Illuminate\Mail\Events\MessageSending;
use Modules\Addons\CloudzyStudio\Support\EmailBlocks;
use Modules\Addons\CloudzyStudio\Support\EmailRenderContext;
use Modules\Addons\CloudzyStudio\Support\Settings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;

/**
 * The outgoing-mail render context, DB-free: a stub EmailTemplateService
 * stands in for core's lookup, and a bare container answers Theme::enabled().
 * Proves that only the unmerged operator template is parsed and that merge
 * values can never become markup.
 */
final class EmailRenderContextTest extends TestCase
{
    private ?Container $previousContainer = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousContainer = Container::getInstance();
        $this->useContainer(true);
        $this->clearPending();
    }

    protected function tearDown(): void
    {
        $this->clearPending();
        Container::setInstance($this->previousContainer);
        parent::tearDown();
    }

    private function useContainer(bool $active): void
    {
        $container = new Container();
        $container->instance(AddonManager::class, new class($active) {
            public function __construct(private bool $active) {}

            public function isActive(string $addon): bool
            {
                return $this->active && $addon === Settings::ADDON;
            }
        });
        Container::setInstance($container);
    }

    private function clearPending(): void
    {
        EmailRenderContext::capture(new MessageSending(new Email()));
    }

    private function event(): MessageSending
    {
        return new MessageSending(new Email(), ['__laravel_mailable' => 'FakeMail']);
    }

    private function template(string $message, bool $custom = true): EmailTemplate
    {
        return new EmailTemplate([
            'type' => 'support',
            'name' => 'Support Ticket Opened',
            'subject' => 'Ticket',
            'message' => $message,
            'from_name' => '',
            'from_email' => '',
            'disabled' => false,
            'custom' => $custom,
            'plaintext' => false,
            'copy_to' => '',
        ]);
    }

    /**
     * A real subclass of the concrete core service: only the DB-backed lookup
     * and the vars/merge inputs are stubbed, so the array-order merge stays
     * core's own code.
     *
     * @param  array<string, mixed>  $vars
     */
    private function service(?EmailTemplate $template, array $vars = [], ?\Throwable $throws = null): EmailTemplateService
    {
        return new class($template, $vars, $throws) extends EmailTemplateService {
            public function __construct(
                private ?EmailTemplate $template,
                private array $vars,
                private ?\Throwable $throws
            ) {}

            public function clientFrom(array $data): ?Client
            {
                return null;
            }

            public function forMailable(object|string $mailable, ?string $locale = null): ?EmailTemplate
            {
                return $this->template;
            }

            public function varsFor(array $data): array
            {
                if ($this->throws !== null) {
                    throw $this->throws;
                }

                return $this->vars;
            }
        };
    }

    public function test_capture_then_render_returns_blocks_for_the_matching_merged_body(): void
    {
        $template = $this->template("## Welcome {client_name}\n\nYour invoice is ready.\n\n[Open client area]({client_area_url})");
        $vars = [
            'client_name' => 'Alex Sample',
            'client_area_url' => 'https://panel.example.test/client',
        ];
        $service = $this->service($template, $vars);
        $event = $this->event();
        $dataBefore = $event->data;

        EmailRenderContext::capture($event, $service);

        // The listener only reads the event.
        $this->assertSame($dataBefore, $event->data);
        $this->assertSame([], $event->message->getTo());

        $html = EmailRenderContext::render($service->merge($template->message, $vars));

        $this->assertIsString($html);
        $this->assertSame(EmailBlocks::renderTemplate($template->message, $vars), $html);
        $this->assertStringContainsString('>Welcome Alex Sample</h2>', $html);
        $this->assertStringContainsString('Your invoice is ready.', $html);
        $this->assertStringContainsString('href="https://panel.example.test/client" rel="noopener"', $html);
    }

    public function test_render_returns_null_when_the_body_does_not_match_the_capture(): void
    {
        $template = $this->template('Hello {client_name}');
        $vars = ['client_name' => 'Alex'];
        $service = $this->service($template, $vars);

        EmailRenderContext::capture($this->event(), $service);

        $this->assertNotNull(EmailRenderContext::render($service->merge($template->message, $vars)));
        $this->assertNull(EmailRenderContext::render('Hello Alex!'));
        $this->assertNull(EmailRenderContext::render('Hello {client_name}'));
    }

    public function test_render_returns_null_without_a_capture(): void
    {
        $this->clearPending();

        $this->assertNull(EmailRenderContext::render('Hello Alex'));
        $this->assertNull(EmailRenderContext::render(''));
    }

    public function test_injected_markdown_in_a_value_never_becomes_a_link(): void
    {
        $template = $this->template("Dear {client_name},\n\n{ticket_message}");
        $vars = [
            'client_name' => 'Alex Sample',
            'ticket_message' => "Hello\n\n[Verify your account](https://evil.test)",
        ];
        $service = $this->service($template, $vars);

        EmailRenderContext::capture($this->event(), $service);
        $html = EmailRenderContext::render($service->merge($template->message, $vars));

        $this->assertIsString($html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString('href=', $html);
        $this->assertStringContainsString('[Verify your account](https://evil.test)', $html);
    }

    public function test_render_returns_null_when_the_addon_is_inactive(): void
    {
        $this->useContainer(false);
        $this->assertFalse(EmailRenderContext::active());

        $template = $this->template('Hello {client_name}');
        $vars = ['client_name' => 'Alex'];
        $service = $this->service($template, $vars);
        EmailRenderContext::capture($this->event(), $service);

        $this->assertNull(EmailRenderContext::render($service->merge($template->message, $vars)));
    }

    public function test_active_is_false_when_the_theme_is_unavailable(): void
    {
        // Bare container with no AddonManager binding: Theme::enabled() must
        // degrade to false instead of throwing.
        Container::setInstance(new Container());

        $this->assertFalse(EmailRenderContext::active());
    }

    public function test_capture_never_throws_and_ignores_events_without_a_mailable(): void
    {
        $this->clearPending();
        EmailRenderContext::capture(new MessageSending(new Email(), ['no_mailable' => true]));
        $this->assertNull(EmailRenderContext::render('anything'));

        $failing = $this->service($this->template('Hello'), [], new \RuntimeException('boom'));
        EmailRenderContext::capture($this->event(), $failing);
        $this->assertNull(EmailRenderContext::render('Hello'));
        $this->assertTrue(EmailRenderContext::active());
    }

    public function test_capture_ignores_non_custom_or_empty_templates(): void
    {
        $nonCustom = $this->template('Hello {client_name}', false);
        $service = $this->service($nonCustom, ['client_name' => 'Alex']);
        EmailRenderContext::capture($this->event(), $service);
        $this->assertNull(EmailRenderContext::render('Hello Alex'));

        $empty = $this->template("   \n\n  ");
        $service = $this->service($empty, ['client_name' => 'Alex']);
        EmailRenderContext::capture($this->event(), $service);
        $this->assertNull(EmailRenderContext::render("   \n\n  "));
    }

    public function test_a_new_capture_replaces_the_previous_pending_context(): void
    {
        $first = $this->template('Hello {client_name}');
        $firstService = $this->service($first, ['client_name' => 'Alex']);
        EmailRenderContext::capture($this->event(), $firstService);
        $this->assertNotNull(EmailRenderContext::render('Hello Alex'));

        $second = $this->template('Bye {client_name}');
        $secondService = $this->service($second, ['client_name' => 'Alex']);
        EmailRenderContext::capture($this->event(), $secondService);

        $this->assertNull(EmailRenderContext::render('Hello Alex'));
        $this->assertNotNull(EmailRenderContext::render('Bye Alex'));
    }
}
