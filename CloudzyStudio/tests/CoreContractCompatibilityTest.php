<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Http\Controllers\LegalController;
use App\Listeners\ApplyEmailTemplate;
use App\Models\Client;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Models\SslOrder;
use App\Services\EmailTemplateService;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Mail\Events\MessageSending;
use Modules\Addons\CloudzyStudio\Support\EmailRenderContext;
use Modules\Addons\CloudzyStudio\Support\EmailTemplates;
use Modules\Addons\CloudzyStudio\Support\SitePages;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;

/**
 * Drift guards for the PNLCS core contracts mirrored by Cloudzy Studio.
 * Database-backed probes use only an in-memory SQLite settings/languages DB.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CoreContractCompatibilityTest extends TestCase
{
    private ?Container $previousContainer = null;

    private mixed $previousFacadeApplication = null;

    private Application $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();

        $this->app = new Application(dirname(__DIR__, 4));
        $this->app->instance('request', Request::create('https://studio-contract.test/'));
        $this->app->instance('config', new ConfigRepository([
            'app' => ['name' => 'PNLCS', 'locale' => 'en', 'fallback_locale' => 'en'],
        ]));
        $this->app->singleton('translator', static fn () => new Translator(new ArrayLoader(), 'en'));
        $this->app->instance('url', new UrlGenerator(new RouteCollection(), $this->app['request']));
        Container::setInstance($this->app);

        $capsule = new Manager($this->app);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->bootEloquent();
        $this->app->instance('db', $capsule->getDatabaseManager());
        $this->app->instance('db.schema', $capsule->getConnection()->getSchemaBuilder());
        Facade::setFacadeApplication($this->app);

        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('setting')->unique();
            $table->text('value')->nullable();
            $table->string('group')->default('general');
            $table->timestamps();
        });
        Schema::create('languages', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->boolean('is_active')->default(false);
        });
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previousContainer);
        Facade::setFacadeApplication($this->previousFacadeApplication);
        parent::tearDown();
    }

    public function test_studio_legal_registry_tracks_core_documents_and_the_turkish_filter(): void
    {
        $this->assertTrue(class_exists(LegalController::class));
        $this->assertTrue(defined(LegalController::class.'::DOCUMENTS'));
        $this->assertTrue(method_exists(LegalController::class, 'published'));
        $this->assertTrue((new \ReflectionMethod(LegalController::class, 'published'))->isStatic());

        /** @var array<string, array<string, mixed>> $documents */
        $documents = LegalController::DOCUMENTS;
        $this->assertNotEmpty($documents, 'the core legal DOCUMENTS registry must remain available');
        $this->assertSame(['about', 'ssl', 'mail-setup'], SitePages::BASE_KEYS);

        Setting::set('active_theme_slug', 'panelica');
        $allowedSlugs = array_fill_keys(array_keys($documents), true);
        $keys = SitePages::keys();
        $this->assertSame(SitePages::BASE_KEYS, array_slice($keys, 0, count(SitePages::BASE_KEYS)));
        foreach ($keys as $key) {
            if (in_array($key, SitePages::BASE_KEYS, true)) {
                continue;
            }
            $this->assertStringStartsWith('legal/', $key, 'every non-corporate managed key is a legal slug');
            $slug = substr($key, strlen('legal/'));
            $this->assertArrayHasKey($slug, $allowedSlugs, 'Studio may not add a legal route outside core DOCUMENTS: '.$slug);
        }

        foreach ([
            ['US', '0', false],
            ['TR', '0', true],
            ['US', '1', true],
        ] as [$country, $turkishForms, $showTurkishOnly]) {
            Setting::set('Country', $country);
            Setting::set('TurkishLegalForms', $turkishForms);
            SitePages::clearCache();

            $coreSlugs = array_keys(LegalController::published());
            $studioSlugs = array_values(array_map(
                static fn (string $key): string => substr($key, strlen('legal/')),
                array_filter(SitePages::keys(), static fn (string $key): bool => str_starts_with($key, 'legal/'))
            ));
            sort($coreSlugs);
            sort($studioSlugs);
            $this->assertSame($coreSlugs, $studioSlugs, 'Studio and core published legal slugs must match for '.$country.'/'.$turkishForms);

            foreach ($documents as $slug => $meta) {
                $expected = empty($meta['tr_only']) || $showTurkishOnly;
                $this->assertSame($expected, in_array($slug, $coreSlugs, true), 'core filter for '.$slug);
                $this->assertSame($expected, in_array('legal/'.$slug, SitePages::keys(), true), 'Studio filter for '.$slug);
            }
        }
    }

    public function test_studio_merge_fields_are_a_subset_of_core_vars_for_mailable_data(): void
    {
        $service = new EmailTemplateService();
        $coreFields = array_unique(array_merge(
            array_keys($service->varsFor($this->emailData())),
            array_keys($service->varsFor($this->emailData(true)))
        ));
        $studioFields = [];
        foreach (EmailTemplates::TYPES as $type) {
            foreach (array_keys(EmailTemplates::fieldsFor($type)) as $field) {
                $studioFields[$field] = true;
            }
        }

        $missingFromCore = array_values(array_diff(array_keys($studioFields), $coreFields));
        $this->assertSame([], $missingFromCore, 'Every merge field offered by Studio must be produced by core EmailTemplateService::varsFor().');

        // Core-only variables are diagnostic, not failures: Studio may
        // deliberately lag a field that is valid in a particular mailable.
        $coreOnly = array_values(array_diff($coreFields, array_keys($studioFields)));
        if ($coreOnly !== []) {
            fwrite(STDOUT, '[report-only] Core merge fields not offered by Studio: '.implode(', ', $coreOnly).PHP_EOL);
        }
    }

    public function test_email_render_context_matches_the_core_recipient_locale_contract(): void
    {
        $this->assertTrue(class_exists(Client::class));
        $this->assertTrue(method_exists(Client::class, 'siteLocale'));
        $this->assertTrue(class_exists(ApplyEmailTemplate::class));
        $this->assertTrue(method_exists(ApplyEmailTemplate::class, 'handle'));
        $listener = (string) file_get_contents(base_path('app/Listeners/ApplyEmailTemplate.php'));
        $this->assertMatchesRegularExpression(
            '/\$client\?->siteLocale\(\)\s*\?\?\s*app\(\)->getLocale\(\)/',
            $listener,
            'ApplyEmailTemplate must resolve Client::siteLocale() before the app locale fallback.'
        );

        Setting::set('DefaultLanguage', 'tr');
        $this->setActiveLanguages(['de', 'tr']);
        $this->assertRecipientLocale(new Client(['language' => 'de']), 'de', 'active client language');

        $this->setActiveLanguages(['tr']);
        $this->assertRecipientLocale(new Client(['language' => 'en']), 'tr', 'inactive client language falls back to the shop default');

        $this->app->setLocale('pl');
        $this->assertRecipientLocale(null, 'pl', 'no client falls back to the mailable application locale');
    }

    /** @return array<string, mixed> */
    private function emailData(bool $sslOrder = false): array
    {
        $order = (object) [
            'id' => 42,
            'order_num' => 'ORD-42',
            'amount' => 99.5,
            'withdrawal_requested_at' => null,
        ];
        if ($sslOrder) {
            $order = new SslOrder();
            $order->forceFill(['id' => 42, 'domain' => 'example.test', 'status' => 'pending']);
        }

        return [
            'invoice' => (object) ['id' => 11, 'invoice_num' => 'INV-11', 'total' => 129.0, 'due_date' => null, 'date' => null],
            'creditNote' => (object) ['id' => 12, 'invoice_num' => 'CN-12', 'total' => -20.0],
            'service' => (object) ['domain' => 'example.test', 'username' => 'sample', 'password' => 'sample-only', 'product' => (object) ['name' => 'Sample VPS']],
            'order' => $order,
            'domain' => (object) ['domain' => 'example.test', 'expiry_date' => null, 'registration_date' => null],
            'ticket' => (object) ['tid' => 'TZX-1', 'title' => 'Question', 'message' => 'Question body', 'department' => (object) ['name' => 'Support']],
            'client' => (object) ['first_name' => 'Alex', 'last_name' => 'Sample', 'email' => 'alex@example.test'],
            'appName' => 'Sample app',
            'accessUrl' => 'https://app.example.test',
            'items' => ['Username' => 'sample_user'],
            'affiliate' => (object) ['id' => 42],
            'resetUrl' => 'https://example.test/reset',
            'verifyUrl' => 'https://example.test/verify',
            'verificationCode' => '123456',
            'replyMessage' => 'Reply text',
            'reason' => 'Sample reason',
            'terminationDate' => '2027-01-12',
            'mailboxList' => 'hello@example.test',
            'serviceEndDate' => '2027-02-01',
            'expiryReason' => 'Renewal due',
            'previousEmail' => 'old@example.test',
            'newEmail' => 'new@example.test',
            'loginIp' => '203.0.113.10',
            'loginDevice' => 'Sample browser',
            'loginTime' => '14:32',
            'code' => 'A1B2',
            'minutes' => 15,
            'daysRemaining' => 14,
            'daysOverdue' => 3,
            'daysUntilExpiry' => 14,
            'offeredDomain' => 'offered.example.test',
            'offeredBy' => 'Another account',
            'offerEnds' => '2027-01-05',
            'addCardUrl' => 'https://example.test/cards/add',
            'inviteUrl' => 'https://example.test/invite',
            'validDays' => 7,
            'billingDate' => '2027-01-05',
            'deadline' => '2027-01-04',
            'renewalList' => 'Sample VPS — 2027-01-14',
            'accountName' => 'Sample account',
        ];
    }

    /** @param array<int, string> $codes */
    private function setActiveLanguages(array $codes): void
    {
        DB::table('languages')->delete();
        foreach ($codes as $code) {
            DB::table('languages')->insert(['code' => $code, 'is_active' => true]);
        }
    }

    private function assertRecipientLocale(?Client $client, string $expected, string $message): void
    {
        $coreLocale = $client?->siteLocale() ?? $this->app->getLocale();
        $service = new class($client) extends EmailTemplateService {
            public array $seen = [];

            public function __construct(private ?Client $recipient) {}

            public function clientFrom(array $data): ?Client
            {
                return $this->recipient;
            }

            public function forMailable(object|string $mailable, ?string $locale = null): ?EmailTemplate
            {
                $this->seen['template'] = $locale;

                return new EmailTemplate([
                    'custom' => true,
                    'message' => 'Hello {client_name}',
                    'subject' => 'Hello',
                ]);
            }

            public function varsFor(array $data): array
            {
                $this->seen['vars'] = app()->getLocale();

                return ['client_name' => 'Alex'];
            }
        };

        EmailRenderContext::capture(
            new MessageSending(new Email(), ['__laravel_mailable' => 'CompatibilityMail']),
            $service
        );

        $this->assertSame($expected, $coreLocale, $message.' (core expression)');
        $this->assertSame($coreLocale, $service->seen['template'] ?? null, $message.' (Studio template lookup)');
        $this->assertSame($coreLocale, $service->seen['vars'] ?? null, $message.' (Studio merge variables)');
    }
}
