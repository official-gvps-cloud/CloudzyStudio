<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * The block engine behind the Studio "Emails" screen and the Cloudzy
 * `emails/custom` view.
 *
 * A template body is a plain-text Markdown subset stored in the core
 * `email_templates.message` column, so it stays readable in the classic
 * PNLCS editor and whenever the theme's frame is not active:
 *
 *   - `## Text`         heading
 *   - plain text        paragraph (a blank line separates paragraphs)
 *   - `[Label](url)`   button, alone on a line
 *   - `---`             divider, alone on a line
 *
 * Markers must start at column 0; a line beginning with a space is always
 * plain text (the escape hatch for prose that would otherwise look like a
 * marker). Anything else is legacy plain text: it parses into paragraphs and
 * renders with the same semantics core's `emails/custom` view always used
 * (escape, then nl2br, split on blank lines), so existing custom templates
 * keep looking the same.
 *
 * Pure PHP: no database, no mail, no filesystem. Every text fragment passes
 * through EmailTemplates::escape() before it enters the HTML, and button URLs
 * are restricted to http(s), mailto:, a site-relative path starting with one
 * slash, or a lone `{merge_field}` placeholder (resolved before rendering in
 * the real mail pipeline). A site-relative path is absolutized at render time
 * with the same `url()` helper core's own mailables use, so a recipient's mail
 * client never sees a bare `/path` (an unreadable link); when no URL generator
 * is available the path is kept as-is. An unsafe URL never becomes a link: the
 * button's label renders as an ordinary paragraph instead.
 *
 * A stored template body with merge fields must go through renderTemplate():
 * the operator's markdown is parsed FIRST, then the fields are substituted
 * inside the already-parsed blocks. Never parse a merged body: a customer
 * value containing `[label](url)`, `##` or `---` would otherwise turn into
 * operator markup (e.g. a ticket message becoming a real link in staff mail).
 */
final class EmailBlocks
{
    public const HEADING = 'heading';
    public const PARAGRAPH = 'paragraph';
    public const BUTTON = 'button';
    public const DIVIDER = 'divider';

    /** Every block type, in the order the builder offers them. */
    public const TYPES = [self::HEADING, self::PARAGRAPH, self::BUTTON, self::DIVIDER];

    /**
     * Style keys render() understands. Colours must normalise through
     * Palette::normalize(); `font` must be a plain CSS font stack (balanced
     * quotes, no markup) or it falls back to the default.
     */
    public const STYLE_DEFAULTS = [
        'primary' => '#2062c4',
        'heading' => '#111822',
        'text' => '#171f2b',
        'line' => '#e0e4eb',
        'font' => 'Arial, sans-serif',
    ];

    /**
     * Parse a stored body into blocks.
     *
     * CRLF and lone CR are normalised to LF first. Blank (or whitespace-only)
     * lines end a paragraph; marker lines interrupt one as well.
     *
     * @return array<int, array{type: string, text?: string, label?: string, url?: string}>
     */
    public static function parse(string $markdown): array
    {
        $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
        $blocks = [];
        $paragraph = [];

        $flush = static function () use (&$blocks, &$paragraph): void {
            if ($paragraph === []) {
                return;
            }
            $blocks[] = ['type' => self::PARAGRAPH, 'text' => implode("\n", $paragraph)];
            $paragraph = [];
        };

        foreach (explode("\n", $markdown) as $line) {
            if (trim($line) === '') {
                $flush();
                continue;
            }
            $marker = self::marker($line);
            if ($marker !== null) {
                $flush();
                $blocks[] = $marker;
                continue;
            }
            $paragraph[] = $line;
        }
        $flush();

        return $blocks;
    }

    /**
     * Turn blocks back into the stored markdown. parse(serialize($blocks))
     * returns the same block list for well-formed blocks (empty paragraphs
     * are dropped because they carry no text).
     *
     * @param  array<int, mixed>  $blocks
     */
    public static function serialize(array $blocks): string
    {
        $out = [];
        foreach (self::normalize($blocks) as $block) {
            switch ($block['type']) {
                case self::HEADING:
                    $text = self::oneLine((string) ($block['text'] ?? ''));
                    $out[] = $text === '' ? '##' : '## '.$text;
                    break;
                case self::BUTTON:
                    $label = self::oneLine((string) ($block['label'] ?? ''));
                    $url = self::oneLine((string) ($block['url'] ?? ''));
                    $out[] = '['.$label.']('.$url.')';
                    break;
                case self::DIVIDER:
                    $out[] = '---';
                    break;
                case self::PARAGRAPH:
                default:
                    $text = str_replace(["\r\n", "\r"], "\n", (string) ($block['text'] ?? ''));
                    if (trim($text) === '') {
                        break;
                    }
                    $out[] = $text;
                    break;
            }
        }

        return implode("\n\n", $out);
    }

    /**
     * Render markdown into email-safe HTML with inline styles only: no CSS
     * variables, no stylesheet, no scripts, no raw user text.
     *
     * @param  array<string, mixed>  $style
     */
    public static function render(string $markdown, array $style = []): string
    {
        return self::renderBlocks(self::parse($markdown), $style);
    }

    /**
     * Render a stored template body with merge fields safely: parse the
     * operator's text into blocks FIRST, then substitute the merge values
     * inside each block's own fields. Because the block structure is already
     * decided, a value containing newlines, `[label](url)`, `##` or `---`
     * stays literal text inside its paragraph/label and is escaped by
     * renderBlocks(); it can never become a marker or a link of its own.
     * A substituted button URL still has to pass safeUrl() — an unsafe
     * resolved URL is refused (the label renders as a plain paragraph).
     *
     * @param  array<string, mixed>  $vars
     * @param  array<string, mixed>  $style
     */
    public static function renderTemplate(string $template, array $vars, array $style = []): string
    {
        $blocks = self::parse($template);

        foreach ($blocks as $index => $block) {
            foreach (['text', 'label', 'url'] as $field) {
                if (isset($block[$field]) && is_string($block[$field])) {
                    $blocks[$index][$field] = self::substitute($block[$field], $vars);
                }
            }
        }

        return self::renderBlocks($blocks, $style);
    }

    /**
     * Replace `{field}` placeholders exactly like core's
     * App\Services\EmailTemplateService::merge(): sequential str_replace()
     * in the order the vars array carries them, scalars and null only, so a
     * value that itself contains another placeholder resolves identically to
     * the core listener's merge.
     *
     * @param  array<string, mixed>  $vars
     */
    public static function substitute(string $text, array $vars): string
    {
        foreach ($vars as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $text = str_replace('{'.$key.'}', (string) $value, $text);
            }
        }

        return $text;
    }

    /**
     * @param  array<int, mixed>  $blocks
     * @param  array<string, mixed>  $style
     */
    public static function renderBlocks(array $blocks, array $style = []): string
    {
        $style = self::style($style);
        $font = self::fontAttr($style['font']);
        $html = '';

        foreach (self::normalize($blocks) as $block) {
            switch ($block['type']) {
                case self::HEADING:
                    $html .= '<h2 style="color:'.$style['heading'].';font-family:'.$font
                        .';font-size:18px;line-height:1.35;font-weight:700;margin:0 0 16px;">'
                        .EmailTemplates::escape((string) ($block['text'] ?? ''))
                        .'</h2>';
                    break;

                case self::BUTTON:
                    $label = (string) ($block['label'] ?? '');
                    $url = self::renderUrl((string) ($block['url'] ?? ''));
                    if ($url === null) {
                        // Refused URL: keep the words, never the link.
                        if (trim($label) !== '') {
                            $html .= self::paragraph($label, $style);
                        }
                        break;
                    }
                    $html .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0">'
                        .'<tr><td style="border-radius:6px;background:'.$style['primary'].';">'
                        .'<a href="'.EmailTemplates::escape($url).'" rel="noopener" style="display:inline-block;'
                        .'padding:12px 22px;font-weight:600;color:#ffffff;text-decoration:none;">'
                        .EmailTemplates::escape($label).'</a>'
                        .'</td></tr></table>';
                    break;

                case self::DIVIDER:
                    $html .= '<hr style="border:0;border-top:1px solid '.$style['line'].';margin:18px 0;">';
                    break;

                case self::PARAGRAPH:
                default:
                    $html .= self::paragraph((string) ($block['text'] ?? ''), $style);
                    break;
            }
        }

        return $html;
    }

    /**
     * Keep only well-formed blocks, with their fields coerced to strings.
     * Unknown types and non-array entries are dropped.
     *
     * @param  array<int, mixed>  $blocks
     * @return array<int, array{type: string, text?: string, label?: string, url?: string}>
     */
    public static function normalize(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $block) {
            $normalized = self::normalizeBlock($block);
            if ($normalized !== null) {
                $out[] = $normalized;
            }
        }

        return $out;
    }

    /**
     * @return array{type: string, text?: string, label?: string, url?: string}|null
     */
    public static function normalizeBlock(mixed $block): ?array
    {
        if (! is_array($block)) {
            return null;
        }
        $type = is_string($block['type'] ?? null) ? $block['type'] : '';
        switch ($type) {
            case self::HEADING:
            case self::PARAGRAPH:
                return [
                    'type' => $type,
                    'text' => is_scalar($block['text'] ?? null) ? (string) $block['text'] : '',
                ];
            case self::BUTTON:
                return [
                    'type' => self::BUTTON,
                    'label' => is_scalar($block['label'] ?? null) ? (string) $block['label'] : '',
                    'url' => is_scalar($block['url'] ?? null) ? (string) $block['url'] : '',
                ];
            case self::DIVIDER:
                return ['type' => self::DIVIDER];
        }

        return null;
    }

    /**
     * Resolve the render style: colours through Palette::normalize(), font
     * through isSafeFont(), everything else from STYLE_DEFAULTS.
     *
     * @param  array<string, mixed>  $style
     * @return array{primary: string, heading: string, text: string, line: string, font: string}
     */
    public static function style(array $style = []): array
    {
        $out = self::STYLE_DEFAULTS;
        foreach (['primary', 'heading', 'text', 'line'] as $key) {
            $value = $style[$key] ?? null;
            if (is_string($value)) {
                $hex = Palette::normalize($value);
                if ($hex !== null) {
                    $out[$key] = $hex;
                }
            }
        }
        $font = $style['font'] ?? null;
        if (is_string($font) && self::isSafeFont($font)) {
            $out['font'] = trim($font);
        }

        return $out;
    }

    /** A plain CSS font stack: letters, digits, spaces, commas, quotes, _ and -,
     *  at most 200 characters, balanced quotes, no markup or url(). */
    public static function isSafeFont(string $font): bool
    {
        $font = trim($font);

        return $font !== ''
            && strlen($font) <= 200
            && preg_match('/^[A-Za-z0-9 ,\'"_-]+$/', $font) === 1
            && substr_count($font, "'") % 2 === 0
            && substr_count($font, '"') % 2 === 0;
    }

    /**
     * The URL a button may point at, or null when it is not allowed.
     *
     * Allowed: http:// and https:// URLs, mailto:, a site-relative path
     * starting with a single slash, and a lone {merge_field} placeholder
     * (resolved before render in the real pipeline). Rejected: control
     * characters, whitespace, backslashes, protocol-relative "//host" URLs
     * and every other scheme (javascript:, data:, vbscript:, ...).
     */
    public static function safeUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || str_contains($url, '\\') || preg_match('/[\x00-\x20\x7F]/', $url) === 1) {
            return null;
        }
        if (preg_match('/^\{[A-Za-z_][A-Za-z0-9_]*\}$/', $url) === 1) {
            return $url;
        }
        $lower = strtolower($url);
        if (str_starts_with($lower, 'https://') && strlen($url) > 8) {
            return $url;
        }
        if (str_starts_with($lower, 'http://') && strlen($url) > 7) {
            return $url;
        }
        if (str_starts_with($lower, 'mailto:') && strlen($url) > 7) {
            return $url;
        }
        if ($url[0] === '/' && ! str_starts_with($url, '//')) {
            return $url;
        }

        return null;
    }

    public static function isSafeUrl(string $url): bool
    {
        return self::safeUrl($url) !== null;
    }

    /**
     * The URL a rendered button points at: safeUrl()'s decision, then a
     * site-relative path (/path, not //host) absolutized against the install
     * root. Email clients have no site context, so a bare href="/client" is
     * unreadable — core's own mailables hand their links to the templates
     * already absolute through the same url() helper, and this gives an
     * operator-typed relative path the same treatment at render time.
     * http(s):, mailto: and {merge_field} placeholders pass through intact;
     * without a URL generator (bare container) the path is kept as-is.
     */
    public static function renderUrl(string $url): ?string
    {
        $url = self::safeUrl($url);
        if ($url === null) {
            return null;
        }
        if ($url[0] === '/' && ! str_starts_with($url, '//')) {
            return self::absoluteUrl($url);
        }

        return $url;
    }

    /**
     * Prefix the install root to a site-relative path — the same derivation
     * core's url() helper makes for every link a mailable builds. Never
     * throws: an unavailable URL generator (unit tests, CLI) leaves the path
     * untouched rather than breaking the render.
     */
    public static function absoluteUrl(string $path): string
    {
        try {
            if (function_exists('url') && ($app = app()) !== null
                && $app->bound('url') && url($path) !== null) {
                return (string) url($path);
            }
        } catch (\Throwable) {
        }

        return $path;
    }

    /**
     * @param  array{primary: string, heading: string, text: string, line: string, font: string}  $style
     */
    private static function paragraph(string $text, array $style): string
    {
        return '<p style="line-height:1.6;margin:0 0 14px;font-family:'.self::fontAttr($style['font'])
            .';font-size:15px;color:'.$style['text'].';">'
            .nl2br(EmailTemplates::escape($text), false).'</p>';
    }

    /**
     * A font stack lands inside a double-quoted style attribute. Single quotes
     * are valid there; double quotes must be entity-encoded so the attribute
     * cannot be closed early (the browser decodes them before CSS parsing).
     */
    private static function fontAttr(string $font): string
    {
        return str_replace('"', '&quot;', $font);
    }

    /**
     * One marker line for a block, or null when the line is paragraph text.
     * Markers must start at column 0 (a leading space or tab is the escape
     * hatch) and trailing spaces/tabs are ignored.
     *
     * @return array{type: string, text?: string, label?: string, url?: string}|null
     */
    private static function marker(string $line): ?array
    {
        if ($line === '' || $line[0] === ' ' || $line[0] === "\t") {
            return null;
        }
        $trimmed = rtrim($line, " \t");

        if ($trimmed === '---') {
            return ['type' => self::DIVIDER];
        }
        if (preg_match('/^##(?:\s+(.*))?$/', $trimmed, $match) === 1) {
            return ['type' => self::HEADING, 'text' => trim((string) ($match[1] ?? ''))];
        }
        if (preg_match('/^\[([^\]]*)\]\((.*)\)$/', $trimmed, $match) === 1) {
            return ['type' => self::BUTTON, 'label' => trim($match[1]), 'url' => trim($match[2])];
        }

        return null;
    }

    private static function oneLine(string $value): string
    {
        return trim(str_replace(["\r\n", "\r", "\n"], ' ', $value));
    }
}
