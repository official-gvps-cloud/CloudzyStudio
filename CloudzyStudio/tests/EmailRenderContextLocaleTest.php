<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Models\Client;
use App\Models\EmailTemplate;
use App\Services\AddonManager;
use App\Services\EmailTemplateService;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Modules\Addons\CloudzyStudio\Support\EmailRenderContext;
use Modules\Addons\CloudzyStudio\Support\Settings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;

/**
 * Recipient-locale resolution and restore in the outgoing render context.
 *
 * Core's ApplyEmailTemplate listener resolves the recipient locale with
 * `$client?->siteLocale() ?? app()->getLocale()` — the client's OWN language
 * only when it is switched on, else the shop's default (Client::siteLocale).
 * Studio's capture must agree exactly, because it picks the template row
 * core will read, and it must always put the previous locale back: it runs
 * BEFORE core's listener on the same MessageSending event, so a leaked
 * locale would colour everything sent after it.
 *
 * The DB-free pattern of EmailRenderContextTest is reused: a client stub
 * carrying the real siteLocale() decision shape (no database) stands in for
 * the model, and a bare container answers app()->getLocale()/setLocale().
 */
final class EmailRenderContextLocaleTest extends TestCase
{
    private ?Container $previousContainer = null;
    private string $previousLocale = 'en';

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousContainer = Container::getInstance();
        $this->previousLocale = $this->currentLocale();
        $this->useContainer();
        $this->clearPending();
        $this->setLocale('en');
    }

    protected function tearDown(): void
    {
        $this->setLocale($this->previousLocale);
        $this->clearPending();
        Container::setInstance($this->previousContainer);
        parent::tearDown();
    }

    private function useContainer(): void
    {
        // A real Application (not a bare Container): app()->getLocale() /
        // setLocale() must actually work, because that is the surface the
        // capture switches — a bare Container has no locale methods at all.
        // Application::setLocale() touches config + translator + events.
        $app = new Application(sys_get_temp_dir());
        $app->instance('files', new Filesystem());
        $app->instance('events', new Dispatcher($app));
        $app->instance('request', Request::create('/'));
        $app->instance('config', new \Illuminate\Config\Repository([
            'app' => ['locale' => 'en', 'fallback_locale' => 'en'],
        ]));
        $app->singleton('translator', function () {
            return new \Illuminate\Translation\Translator(new \Illuminate\Translation\ArrayLoader(), 'en');
        });
        $app->instance(AddonManager::class, new class {
            public function isActive(string $addon): bool
            {
                return $addon === Settings::ADDON;
            }
        });
        Container::setInstance($app);
    }

    private function currentLocale(): string
    {
        try {
            return (string) app()->getLocale();
        } catch (\Throwable) {
            return 'en';
        }
    }

    private function setLocale(string $locale): void
    {
        try {
            app()->setLocale($locale);
        } catch (\Throwable) {
        }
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
     * A client stand-in carrying exactly the siteLocale() contract core
     * relies on: own language when it is among the active ones, else the
     * shop default; a blank column is the default too.
     */
    private function client(?string $language, string $default = 'en', array $active = ['en']): Client
    {
        return new class($language, $default, $active) extends Client {
            public function __construct(
                private ?string $own,
                private string $shopDefault,
                private array $active
            ) {}

            public function siteLocale(): string
            {
                $language = strtolower(trim((string) $this->own));
                if ($language === '') {
                    return $this->shopDefault;
                }

                return in_array($language, $this->active, true) ? $language : $this->shopDefault;
            }
        };
    }

    /**
     * A stub of the concrete core service that returns the chosen client and
     * records the locale core's own lookup points would have been called
     * with (forMailable) and the locale varsFor() ran in.
     *
     * @param  array<string, mixed>  $seen
     */
    private function service(?Client $client, ?EmailTemplate $template = null, array &$seen = []): EmailTemplateService
    {
        $row = $template ?? $this->template("Hello {client_name}");
        $seen = [];

        return new class($client, $row, $seen) extends EmailTemplateService {
            public array $seen;

            public function __construct(
                private ?Client $client,
                private EmailTemplate $template,
                array &$seen
            ) {
                $this->seen = &$seen;
            }

            public function clientFrom(array $data): ?Client
            {
                return $this->client;
            }

            public function forMailable(object|string $mailable, ?string $locale = null): ?EmailTemplate
            {
                $this->seen['forMailable'] = $locale;

                return $this->template;
            }

            public function varsFor(array $data): array
            {
                $this->seen['varsFor'] = app()->getLocale();

                return ['client_name' => 'Alex'];
            }
        };
    }

    /* ── resolution: the same locale core resolves ─────────────────────── */

    public function test_capture_uses_the_client_site_locale_not_the_raw_column(): void
    {
        $seen = [];
        $service = $this->service($this->client('de', 'en', ['de', 'en']), null, $seen);

        EmailRenderContext::capture($this->event(), $service);

        $this->assertSame('de', $seen['forMailable'] ?? null, 'the active own language is resolved');
        $this->assertSame('de', $seen['varsFor'] ?? null, 'merge vars are resolved inside the recipient locale');
    }

    public function test_an_inactive_blank_or_foreign_language_falls_back_to_the_default(): void
    {
        // The row says "en" but English is switched off in this shop: the
        // customer reads Turkish, so their mail must be Turkish too — the
        // raw language column would have picked the wrong template body.
        $seen = [];
        EmailRenderContext::capture($this->event(), $this->service($this->client('en', 'tr', ['tr']), null, $seen));
        $this->assertSame('tr', $seen['forMailable'] ?? null, 'an inactive own language falls back to the shop default');

        $seen = [];
        EmailRenderContext::capture($this->event(), $this->service($this->client('', 'tr', ['tr']), null, $seen));
        $this->assertSame('tr', $seen['forMailable'] ?? null, 'a blank language column falls back to the shop default');

        $seen = [];
        EmailRenderContext::capture($this->event(), $this->service($this->client('fr', 'en', ['en']), null, $seen));
        $this->assertSame('en', $seen['forMailable'] ?? null, 'a language the shop does not offer falls back to the default');
    }

    public function test_no_client_uses_the_locale_the_mailable_renders_in(): void
    {
        $this->setLocale('de');
        $seen = [];

        EmailRenderContext::capture($this->event(), $this->service(null, null, $seen));

        $this->assertSame('de', $seen['forMailable'] ?? null, 'core resolves the mailable locale when no client is in the data');
    }

    /* ── restore: the previous locale always comes back ────────────────── */

    public function test_capture_restores_the_previous_locale(): void
    {
        $seen = [];
        $service = $this->service($this->client('de', 'en', ['de', 'en']), null, $seen);

        EmailRenderContext::capture($this->event(), $service);

        $this->assertSame('en', $this->currentLocale(), 'the capture puts the application locale back');
    }

    public function test_capture_restores_the_locale_even_when_it_returns_early(): void
    {
        // Non-custom template: the early return happens INSIDE the locale
        // switch, so a leak here would hit every subsequent send.
        $seen = [];
        $service = $this->service($this->client('de', 'en', ['de', 'en']), $this->template('Hello', false), $seen);

        EmailRenderContext::capture($this->event(), $service);

        $this->assertSame('en', $this->currentLocale(), 'the locale is restored on the early return too');
    }

    public function test_capture_restores_the_locale_when_vars_resolution_throws(): void
    {
        $service = new class($this->client('de', 'en', ['de', 'en']), $this->template("Hello {client_name}")) extends EmailTemplateService {
            public function __construct(
                private ?Client $client,
                private EmailTemplate $template
            ) {}

            public function clientFrom(array $data): ?Client
            {
                return $this->client;
            }

            public function forMailable(object|string $mailable, ?string $locale = null): ?EmailTemplate
            {
                return $this->template;
            }

            public function varsFor(array $data): array
            {
                throw new \RuntimeException('boom');
            }
        };

        EmailRenderContext::capture($this->event(), $service);

        $this->assertSame('en', $this->currentLocale(), 'a throwing varsFor never leaks the recipient locale');
        $this->assertNull(EmailRenderContext::render('Hello Alex'), 'a failed capture leaves no context behind');
    }

    public function test_render_still_matches_the_capture_taken_inside_the_recipient_locale(): void
    {
        $seen = [];
        $template = $this->template("Hello {client_name}");
        $service = $this->service($this->client('de', 'en', ['de', 'en']), $template, $seen);

        EmailRenderContext::capture($this->event(), $service);

        $this->assertNotNull(EmailRenderContext::render('Hello Alex'), 'the capture survives the locale restore');
        $this->assertNull(EmailRenderContext::render('Hello other'));
    }
}
