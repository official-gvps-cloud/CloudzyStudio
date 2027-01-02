<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * "Import PNLCS default" seeding for the Pages editor.
 *
 * The shipped page content lives in core Blade views (about, SSL, the mail
 * guide) and per-locale legal body files. This class renders the core
 * content on the server, picks out the readable body and converts it into a
 * page document (sections → columns → widgets) the editor can open as an
 * UNSAVED working draft. Importing never writes storage or history: the
 * admin reviews and saves, and the normal save path snapshots and stores.
 *
 * Conversion is faithful-but-simple: headings become heading widgets, every
 * other block (paragraphs, lists, the seller/settings tables, note boxes)
 * is grouped into html widgets whose markup re-enters the same allowlist the
 * html widget enforces on save (Page::sanitizeHtml), so nothing raw from a
 * core view can reach storage. Legal bodies render WITHOUT the chrome —
 * only the document's own body file, never the core side navigation.
 *
 * Every step is guarded: an unknown key, a missing core view or a render
 * failure answers null and the editor keeps its current draft.
 */
final class SitePageSeeds
{
    /**
     * Widgets per seeded section. Page::sanitize keeps at most 20 widgets
     * per column; a lower cap leaves room for the admin's own additions
     * before a save would silently drop widgets.
     */
    private const MAX_WIDGETS_PER_SECTION = 18;

    /**
     * Upper bound for one html widget's markup, below the 8 000 characters
     * Page::sanitizeHtml keeps. Chunks split at block boundaries, so a
     * paragraph is never cut in half.
     */
    private const MAX_CHUNK_CHARS = 6000;

    /**
     * The seeded payload for a managed page: the page's own title and meta
     * description plus a sanitized document converted from the shipped
     * content. Null when nothing could be imported.
     *
     * @return array{title: string, description: string, document: array<string, mixed>}|null
     */
    public static function import(string $key): ?array
    {
        try {
            $entry = SitePages::find($key);
            if ($entry === null) {
                return null;
            }
            $html = self::renderCoreContent($key, $entry);
            if ($html === null || trim($html) === '') {
                return null;
            }
            $document = self::documentFromCoreHtml($html, self::defaultTitle($entry));
            if (! Page::isActive($document)) {
                return null;
            }

            return [
                'title' => mb_substr(self::defaultTitle($entry), 0, 160),
                'description' => mb_substr(self::defaultDescription($entry), 0, 300),
                'document' => $document,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The company name the shipped About description's :company placeholder
     * stands for. Core translations carry ':company'; translating them with
     * no parameters printed the raw token into the seeded draft (and the
     * preview's description fallback had the same hole). Same source the
     * About controller passes to the view: CompanyName, then the app name.
     */
    public static function companyName(): string
    {
        try {
            return trim((string) \App\Models\Setting::get('CompanyName', ''))
                ?: trim((string) config('app.name', 'PNLCS'));
        } catch (\Throwable) {
            return trim((string) config('app.name', 'PNLCS'));
        }
    }

    /**
     * The shipped page's title, for the visible heading and the payload.
     * Translated for the pages that have core translations; the label (which
     * is the document's own English title for legal entries) otherwise.
     */
    public static function defaultTitle(array $entry): string
    {
        if (($entry['title_key'] ?? '') !== '') {
            try {
                $translated = __($entry['title_key']);
            } catch (\Throwable) {
                $translated = '';
            }
            if (is_string($translated) && $translated !== '' && $translated !== $entry['title_key']) {
                return $translated;
            }
        }

        return (string) ($entry['label'] ?? '');
    }

    /**
     * The shipped page's meta description: the core translation when one
     * exists, else the document metadata carried on the entry. Translation
     * keys carry :company placeholders (the About description), so the
     * company name is always passed.
     */
    public static function defaultDescription(array $entry): string
    {
        if (($entry['description_key'] ?? '') !== '') {
            try {
                $translated = __($entry['description_key'], ['company' => self::companyName()]);
            } catch (\Throwable) {
                $translated = '';
            }
            if (is_string($translated) && $translated !== '' && $translated !== $entry['description_key']) {
                return $translated;
            }
        }

        return (string) ($entry['seed_description'] ?? '');
    }

    /**
     * Render the core content for one managed page and return the markup
     * the converter should walk. Pages render through their core view (the
     * legal.layout chrome around them is parsed away afterwards); legal
     * documents render ONLY the body file of the visitor's locale, with the
     * English one as fallback when the locale has no body.
     *
     * @param  array<string, string>  $entry
     */
    private static function renderCoreContent(string $key, array $entry): ?string
    {
        $kind = (string) ($entry['core_kind'] ?? 'view');

        if ($kind === 'legal') {
            $slug = str_starts_with($key, 'legal/') ? substr($key, 6) : '';
            if ($slug === '' || preg_match('/^[a-z0-9-]{1,40}$/', $slug) !== 1) {
                return null;
            }
            $locale = self::legalLocale();
            foreach ([$locale, $locale === 'en' ? 'tr' : 'en'] as $candidate) {
                $path = base_path('resources/views/legal/'.$candidate.'/'.$slug.'.blade.php');
                if (is_file($path)) {
                    $rendered = view()->file($path, self::legalBodyData($candidate));

                    return is_string($rendered) ? $rendered : (string) $rendered;
                }
            }

            return null;
        }

        $view = (string) ($entry['core_view'] ?? '');
        if ($view === '' || str_contains($view, '..')) {
            return null;
        }
        $path = base_path('resources/views/'.$view);
        if (! is_file($path)) {
            return null;
        }
        $rendered = view()->file($path, self::pageData($key));

        return is_string($rendered) ? $rendered : (string) $rendered;
    }

    /**
     * The dataset the shipped page views need, mirroring the core
     * controllers (PageController::about / ::mailSetup). Setting reads are
     * trimmed-empty-safe exactly like the controllers'.
     *
     * @return array<string, mixed>
     */
    private static function pageData(string $key): array
    {
        $get = static function (string $setting, string $fallback = '') {
            try {
                $value = trim((string) \App\Models\Setting::get($setting, ''));

                return $value !== '' ? $value : $fallback;
            } catch (\Throwable) {
                return $fallback;
            }
        };

        $data = [];
        if ($key === 'about') {
            $data = [
                'about' => $get('AboutText'),
                'company' => self::company($get),
            ];
        } elseif ($key === 'mail-setup') {
            $url = $get('SystemURL', url('/'));
            $host = parse_url($url, PHP_URL_HOST);
            $host = is_string($host) && $host !== '' ? $host : (string) parse_url('https://'.ltrim($url, '/'), PHP_URL_HOST);
            $domain = preg_replace('/^www\./', '', (string) $host) ?: (string) $host;
            $data = [
                'mail' => [
                    'domain' => $domain,
                    'host' => 'mail.'.$domain,
                    'webmail' => 'https://webmail.'.$domain,
                    'webmail_label' => 'webmail.'.$domain,
                ],
            ];
        }

        return $data;
    }

    /**
     * The dataset a legal body file expects. The bodies inherit the legal
     * document view's scope, so everything the core controller puts there is
     * passed here; the money and VAT figures come from the same public core
     * helpers the document view uses.
     *
     * @return array<string, mixed>
     */
    private static function legalBodyData(string $locale): array
    {
        $get = static function (string $setting, string $fallback = '') {
            try {
                $value = trim((string) \App\Models\Setting::get($setting, ''));

                return $value !== '' ? $value : $fallback;
            } catch (\Throwable) {
                return $fallback;
            }
        };

        return [
            'legalLocale' => $locale,
            'tr' => $locale === 'tr',
            'company' => self::company($get),
            'money' => self::money($locale),
            'vatRate' => self::vatRate(),
            'revised' => self::revised(),
        ];
    }

    /**
     * The seller identity block, mirroring LegalController::company() (the
     * one private core method the views need) — read from the same settings
     * keys so a seeded draft cannot disagree with the shipped documents.
     *
     * @param  callable(string, string=): string  $get
     * @return array<string, string>
     */
    private static function company(callable $get): array
    {
        return [
            'name' => $get('CompanyName', config('app.name', 'PNLCS')),
            'legal_name' => $get('CompanyLegalName'),
            'address' => $get('Address', $get('CompanyAddress')),
            'city' => $get('CompanyCity', $get('City')),
            'state' => $get('State'),
            'postcode' => $get('Postcode'),
            'country' => $get('Country', $get('CompanyCountry')),
            'phone' => $get('PhoneNumber'),
            'email' => $get('Email', $get('SystemEmailAddress')),
            'tax_office' => $get('TaxOffice'),
            'tax_id' => $get('TaxID'),
            'mersis' => $get('MersisNo'),
            'trade_registry' => $get('TradeRegistryNo'),
            'website' => $get('SystemURL', url('/')),
            'abuse_email' => $get('AbuseEmail', $get('Email')),
            'kvkk_email' => $get('DpoEmail', $get('Email')),
            'privacy_email' => $get('DpoEmail', $get('Email')),
        ];
    }

    /** The locale legal bodies are taken in, same rule the core controller applies. */
    private static function legalLocale(): string
    {
        $appLocale = app()->getLocale();
        if (class_exists(\App\Support\LegalDocuments::class)) {
            try {
                return \App\Support\LegalDocuments::locale($appLocale, \App\Support\LegalDocuments::theme());
            } catch (\Throwable) {
            }
        }

        return $appLocale === 'tr' ? 'tr' : 'en';
    }

    /** @return array{shown: string, billed: ?string, tcmb: bool, nbp: bool, choice: bool} */
    private static function money(string $locale): array
    {
        $fallback = ['shown' => 'US dollars (USD)', 'billed' => null, 'tcmb' => false, 'nbp' => false, 'choice' => false];
        if (class_exists(\App\Http\Controllers\LegalController::class)) {
            try {
                $money = \App\Http\Controllers\LegalController::money($locale);

                return is_array($money) ? $money : $fallback;
            } catch (\Throwable) {
            }
        }

        return $fallback;
    }

    private static function vatRate(): float
    {
        if (class_exists(\App\Http\Controllers\LegalController::class)) {
            try {
                return (float) \App\Http\Controllers\LegalController::vatRate();
            } catch (\Throwable) {
            }
        }

        return 0.0;
    }

    private static function revised(): string
    {
        if (class_exists(\App\Http\Controllers\LegalController::class)) {
            try {
                return (string) \App\Http\Controllers\LegalController::revised();
            } catch (\Throwable) {
            }
        }

        return '';
    }

    /**
     * Convert rendered core page markup into a sanitized page document.
     *
     * The parser looks for the `article.legal-body` container every shipped
     * page wraps its content in (about, SSL, mail guide and the legal
     * documents alike); for fragment markup without one it walks the body.
     * Headings become heading widgets; every other block is grouped into
     * html widgets that the document sanitizer re-allowlists block by block.
     * Widgets are packed into sections of {@see MAX_WIDGETS_PER_SECTION}.
     *
     * @return array{schema: int, sections: array<int, array<string, mixed>>}
     */
    public static function documentFromCoreHtml(string $html, string $title): array
    {
        $widgets = [];
        $container = self::parseBody($html);
        if ($container !== null) {
            $chunk = '';
            $titleSeen = false;
            foreach ($container->childNodes as $node) {
                if (! $node instanceof \DOMElement) {
                    // Stray text between blocks: keep it as its own
                    // paragraph instead of losing it.
                    $text = trim($node->textContent ?? '');
                    if ($text !== '') {
                        $chunk .= '<p>'.htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8').'</p>';
                    }
                    continue;
                }
                $tag = strtolower($node->localName ?: $node->tagName);
                if (in_array($tag, ['script', 'style', 'noscript', 'template', 'iframe', 'svg', 'form', 'button', 'input', 'select', 'textarea', 'label', 'img', 'video', 'audio', 'canvas', 'nav', 'link', 'meta'], true)) {
                    continue;
                }
                $level = match ($tag) {
                    'h1' => '1',
                    'h2' => '2',
                    'h3', 'h4' => '3',
                    default => '',
                };
                if ($level !== '') {
                    if (trim($chunk) !== '') {
                        $widgets[] = self::htmlWidget($chunk);
                        $chunk = '';
                    }
                    $text = trim(preg_replace('/\s+/u', ' ', $node->textContent ?? '') ?? '');
                    if ($text === '') {
                        continue;
                    }
                    // The shipped page carries its own top heading next to the
                    // document head (the converter adds the payload title as
                    // the visible h1): skip the first body h1 so the seeded
                    // page does not say its title twice.
                    if ($level === '1' && $title !== '' && ! $titleSeen) {
                        $titleSeen = true;
                        continue;
                    }
                    $widgets[] = self::headingWidget($text, $level);
                    continue;
                }
                $markup = trim((string) $node->ownerDocument->saveHTML($node));
                if ($markup === '' || trim($node->textContent ?? '') === '') {
                    // Empty blocks (whitespace paragraphs, husk wrappers) make
                    // no content: skip them so an empty body stays an empty
                    // draft instead of a page of husk widgets.
                    continue;
                }
                if (mb_strlen($chunk) > 0 && mb_strlen($chunk) + mb_strlen($markup) > self::MAX_CHUNK_CHARS) {
                    $widgets[] = self::htmlWidget($chunk);
                    $chunk = '';
                }
                $chunk .= $chunk === '' ? $markup : "\n".$markup;
            }
            if (trim($chunk) !== '') {
                $widgets[] = self::htmlWidget($chunk);
            }
        }

        // A visible title leads the page, so a published override is not a
        // page without its heading. Only when content exists at all: an
        // empty import stays an empty draft, not a lone heading.
        $title = trim($title);
        if ($title !== '' && $widgets !== []) {
            array_unshift($widgets, self::headingWidget($title, '1'));
        }

        return self::packIntoSections($widgets);
    }

    /**
     * Parse rendered markup and return the content container.
     */
    private static function parseBody(string $html): ?\DOMElement
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            // The XML declaration pins UTF-8 for loadHTML, which assumes
            // ISO-8859-1 otherwise; non-ASCII Turkish text would mojibake.
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8">'.$html,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $loaded) {
            return null;
        }
        $xpath = new \DOMXPath($document);
        $node = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " legal-body ")]')->item(0)
            ?? $xpath->query('//article')->item(0)
            ?? $document->getElementsByTagName('body')->item(0);

        return $node instanceof \DOMElement ? $node : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function headingWidget(string $text, string $level): array
    {
        return [
            'id' => 'seed-'.bin2hex(random_bytes(6)),
            'type' => 'heading',
            'props' => ['text' => $text, 'level' => $level, 'align' => 'left'],
            'style' => [],
            'motion' => 'none',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function htmlWidget(string $html): array
    {
        return [
            'id' => 'seed-'.bin2hex(random_bytes(6)),
            'type' => 'html',
            'props' => ['html' => $html],
            'style' => [],
            'motion' => 'none',
        ];
    }

    /**
     * Pack widgets into full-width sections, never more than
     * MAX_WIDGETS_PER_SECTION per column so Page::sanitize keeps them all.
     *
     * @param  array<int, array<string, mixed>>  $widgets
     * @return array{schema: int, sections: array<int, array<string, mixed>>}
     */
    private static function packIntoSections(array $widgets): array
    {
        $sections = [];
        $batch = [];
        $push = static function () use (&$sections, &$batch): void {
            if ($batch === []) {
                return;
            }
            $index = count($sections);
            $sections[] = [
                'id' => 'seed-sec-'.$index,
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'default',
                'anchor' => '',
                'class' => '',
                'style' => [],
                'motion' => 'none',
                'decor' => 'none',
                'overlap' => false,
                'columns' => [['width' => 12, 'widgets' => array_values($batch)]],
            ];
            $batch = [];
        };
        foreach ($widgets as $widget) {
            $batch[] = $widget;
            if (count($batch) >= self::MAX_WIDGETS_PER_SECTION) {
                $push();
            }
        }
        $push();

        return Page::sanitize(['schema' => Page::SCHEMA, 'sections' => $sections]);
    }
}
