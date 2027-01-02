<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Models\HomepageContent;
use App\Models\HomepageSection;

/**
 * Freeform homepage document: ordered sections → columns → widgets.
 *
 * Stored as one JSON row (cloudzy_studio.page). No addon-owned tables.
 * When the document is empty / absent the theme falls back to PNLCS's
 * HomepageSection loop so an existing site does not go blank.
 */
final class Page
{
    public const SCHEMA = 1;

    /** @var array<int, string> */
    public const LAYOUTS = ['full', 'half', 'thirds', 'quarters'];

    /** @var array<string, int> */
    public const LAYOUT_COLUMNS = [
        'full' => 1,
        'half' => 2,
        'thirds' => 3,
        'quarters' => 4,
    ];

    /**
     * Default column spans on the 12-column grid for each fixed layout. A
     * saved document may carry explicit per-column widths (1-12) on top;
     * documents written before widths existed resolve from this map.
     *
     * @var array<string, array<int, int>>
     */
    public const LAYOUT_SPANS = [
        'full' => [12],
        'half' => [6, 6],
        'thirds' => [4, 4, 4],
        'quarters' => [3, 3, 3, 3],
    ];

    /** Grid width of a section's columns. */
    public const GRID_COLUMNS = 12;

    /** Editor/storage bounds shared with the Website and Pages screens. */
    public const MAX_SECTIONS = 40;
    public const MAX_WIDGETS_PER_COLUMN = 20;

    /**
     * Every widget type the document may contain. Derived from the registry
     * so a new widget is declared once, in Widgets.php.
     *
     * @return array<int, string>
     */
    public static function widgets(): array
    {
        return Widgets::types();
    }

    /** @var array<int, string> */
    public const PADDING = ['none', 'sm', 'md', 'lg', 'xl'];

    /**
     * Curated look per widget type, kept for callers that read the constant;
     * the registry (Widgets.php) is the source of truth.
     *
     * @return array<string, array<int, string>>
     */
    public static function variants(): array
    {
        $out = [];
        foreach (Widgets::all() as $type => $def) {
            if (! empty($def['variants'])) {
                $out[$type] = $def['variants'];
            }
        }

        return $out;
    }


    /** Tags allowed inside an html widget. */
    private const HTML_ALLOWED_TAGS = [
        'p', 'br', 'strong', 'em', 'b', 'i', 'u', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'span',
        // Tables: the shipped legal documents tabulate seller details and
        // mail server settings; "Import PNLCS default" carries them through
        // this allowlist. No attributes are ever kept, so a table cell can
        // carry no more than text.
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption',
        // Inline code: legal and setup texts quote commands and ports.
        'code', 'small',
    ];

    /** Elements whose contents are never meaningful as rich text. */
    private const HTML_DROP_CONTENT_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript'];

    /**
     * Empty document — means "use the PNLCS section loop".
     *
     * @return array{schema: int, sections: array<int, array<string, mixed>>}
     */
    public static function empty(): array
    {
        return ['schema' => self::SCHEMA, 'sections' => []];
    }

    /**
     * True when a saved page should drive the homepage.
     *
     * @param  array<string, mixed>|null  $document
     */
    public static function isActive(?array $document): bool
    {
        if ($document === null) {
            return false;
        }
        $sections = $document['sections'] ?? null;

        return is_array($sections) && $sections !== [];
    }

    /**
     * Validate and normalise a posted document. Unknown widgets / layouts
     * are dropped; HTML is stripped to the allowlist; image paths must sit
     * under the branding upload folder (or be an https URL).
     *
     * @param  array<string, mixed>  $raw
     * @return array{schema: int, sections: array<int, array<string, mixed>>}
     */
    public static function sanitize(array $raw): array
    {
        $sectionsIn = is_array($raw['sections'] ?? null) ? $raw['sections'] : [];
        $sections = [];
        foreach (array_values($sectionsIn) as $index => $section) {
            if (! is_array($section) || count($sections) >= self::MAX_SECTIONS) {
                continue;
            }
            $clean = self::sanitizeSection($section, $index);
            if ($clean !== null) {
                $sections[] = $clean;
            }
        }

        return ['schema' => self::SCHEMA, 'sections' => $sections];
    }

    /**
     * Reject editor writes that the compatibility sanitiser would otherwise
     * truncate. This is deliberately separate from sanitize(): old stored
     * rows continue to use the same repair/drop behaviour when they are read.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function editorValidationError(array $raw): ?string
    {
        $sectionsIn = $raw['sections'] ?? [];
        if ($sectionsIn === null) {
            return null;
        }
        if (! is_array($sectionsIn)) {
            return 'The page sections could not be read. Reload the editor before saving; your draft was not changed.';
        }
        if (count($sectionsIn) > self::MAX_SECTIONS) {
            return 'A page can contain at most '.self::MAX_SECTIONS.' sections. Remove or combine sections before saving; your draft was not changed.';
        }

        foreach (array_values($sectionsIn) as $sectionIndex => $section) {
            $sectionNumber = $sectionIndex + 1;
            if (! is_array($section)) {
                return 'Section '.$sectionNumber.' is invalid and would be dropped. Reload the editor or remove it before saving; your draft was not changed.';
            }

            $layout = in_array($section['layout'] ?? '', self::LAYOUTS, true)
                ? (string) $section['layout']
                : 'full';
            $columnCount = self::LAYOUT_COLUMNS[$layout];
            $columnsIn = $section['columns'] ?? [];
            if ($columnsIn === null) {
                $columnsIn = [];
            }
            if (! is_array($columnsIn) || ! array_is_list($columnsIn)) {
                return 'Section '.$sectionNumber.' has an invalid column list. Reload the editor before saving; your draft was not changed.';
            }

            foreach ($columnsIn as $columnIndex => $column) {
                $columnNumber = $columnIndex + 1;
                if (! is_array($column)) {
                    return 'Section '.$sectionNumber.', column '.$columnNumber.' is invalid and would be dropped. Reload the editor before saving; your draft was not changed.';
                }

                $widgetsIn = $column['widgets'] ?? [];
                if ($widgetsIn === null) {
                    $widgetsIn = [];
                }
                if (! is_array($widgetsIn)) {
                    return 'Section '.$sectionNumber.', column '.$columnNumber.' has invalid widget data. Reload the editor before saving; your draft was not changed.';
                }
                if (count($widgetsIn) > self::MAX_WIDGETS_PER_COLUMN) {
                    return 'Section '.$sectionNumber.', column '.$columnNumber.' has '.count($widgetsIn).' widgets. A column can hold at most '.self::MAX_WIDGETS_PER_COLUMN.'; move or remove widgets before saving. Your draft was not changed.';
                }
                foreach ($widgetsIn as $widget) {
                    if (! is_array($widget)) {
                        return 'Section '.$sectionNumber.', column '.$columnNumber.' contains invalid widget data that would be dropped. Reload the editor before saving; your draft was not changed.';
                    }
                }

                if ($columnIndex >= $columnCount && $widgetsIn !== []) {
                    return 'Section '.$sectionNumber.' has widgets in overflow column '.$columnNumber.' for its '.$columnCount.'-column layout. Move those widgets into visible columns or change the layout before saving; your draft was not changed.';
                }
            }
        }

        return null;
    }

    /**
     * Seed a starting document from the enabled PNLCS homepage sections so
     * the first open of the builder is not a blank page.
     *
     * @return array{schema: int, sections: array<int, array<string, mixed>>}
     */
    public static function seedFromHomepage(): array
    {
        try {
            $rows = HomepageSection::query()
                ->where('is_enabled', true)
                ->orderBy('sort_order')
                ->get();
        } catch (\Throwable) {
            return self::empty();
        }

        $sections = [];
        foreach ($rows as $row) {
            $slug = (string) $row->slug;
            if (in_array($slug, ['navigation', 'topbar', 'footer'], true)) {
                continue;
            }
            $content = [];
            try {
                $content = HomepageContent::query()
                    ->where('section_slug', $slug)
                    ->get()
                    ->keyBy('content_key');
            } catch (\Throwable) {
            }
            $mapped = self::mapSectionToWidgets($slug, $content);
            if ($mapped !== null) {
                $sections[] = $mapped;
            }
        }

        return self::sanitize(['sections' => $sections]);
    }

    /**
     * Repair only the untouched heading placeholders emitted by older imports
     * for the native Docker Apps and Infrastructure sections. The caller uses
     * the returned document as an unsaved editor draft; every other section,
     * widget, revision, template and stored page remains untouched.
     *
     * Passing contentBySlug makes this transformation usable without a PNLCS
     * boot in regression tests. When omitted, content is read from the native
     * homepage table only for placeholders that actually need repair.
     *
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>|null  $contentBySlug
     * @return array<string, mixed>
     */
    public static function repairImportedPlaceholders(array $document, ?array $contentBySlug = null): array
    {
        $targets = [
            'seed-docker-apps' => 'docker-apps',
            'seed-infrastructure' => 'infrastructure',
        ];
        $changed = false;

        foreach (($document['sections'] ?? []) as $sectionIndex => $section) {
            if (! is_array($section)) {
                continue;
            }
            $id = (string) ($section['id'] ?? '');
            $slug = $targets[$id] ?? null;
            if ($slug === null || ! self::isImportedHeadingPlaceholder($section, $slug)) {
                continue;
            }

            if ($contentBySlug === null) {
                $content = self::homepageContentFor($slug);
            } else {
                $content = $contentBySlug[$slug] ?? [];
            }
            $mapped = self::mapSectionToWidgets($slug, $content);
            $replacement = $mapped['columns'][0]['widgets'][0] ?? null;
            $old = $section['columns'][0]['widgets'][0] ?? null;
            if (! is_array($replacement) || ! is_array($old)) {
                continue;
            }
            if ($slug === 'infrastructure') {
                $props = $replacement['props'] ?? [];
                if (trim((string) ($props['title'] ?? '').(string) ($props['subtitle'] ?? '')) === ''
                    && empty($props['items'])) {
                    continue;
                }
            }

            // Retain the widget's identity and non-content editor settings.
            foreach (['id', 'style', 'motion', 'anchor', 'class', 'visibility'] as $key) {
                if (array_key_exists($key, $old)) {
                    $replacement[$key] = $old[$key];
                }
            }
            $document['sections'][$sectionIndex]['columns'][0]['widgets'][0] = $replacement;
            $changed = true;
        }

        return $changed ? self::sanitize($document) : $document;
    }

    /**
     * Whether this is still the exact single-heading placeholder written by
     * the old generic importer, rather than a section the operator edited.
     *
     * @param  array<string, mixed>  $section
     */
    private static function isImportedHeadingPlaceholder(array $section, string $slug): bool
    {
        $columns = $section['columns'] ?? [];
        if (! is_array($columns) || count($columns) !== 1) {
            return false;
        }
        $widgets = $columns[0]['widgets'] ?? [];
        if (! is_array($widgets) || count($widgets) !== 1) {
            return false;
        }
        $widget = $widgets[0] ?? null;
        if (! is_array($widget) || ($widget['type'] ?? '') !== 'heading') {
            return false;
        }

        return (string) ($widget['props']['text'] ?? '') === ucwords(str_replace('-', ' ', $slug));
    }

    /**
     * @return \Illuminate\Support\Collection<string, mixed>|array<string, mixed>
     */
    private static function homepageContentFor(string $slug)
    {
        try {
            return HomepageContent::query()
                ->where('section_slug', $slug)
                ->get()
                ->keyBy('content_key');
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>|null
     */
    private static function sanitizeSection(array $section, int $index): ?array
    {
        $layout = in_array($section['layout'] ?? '', self::LAYOUTS, true)
            ? (string) $section['layout']
            : 'full';
        $columnCount = self::LAYOUT_COLUMNS[$layout];
        $padding = in_array($section['padding'] ?? '', self::PADDING, true)
            ? (string) $section['padding']
            : 'lg';
        $background = self::sanitizeBackground((string) ($section['background'] ?? 'default'));
        $id = self::sanitizeId((string) ($section['id'] ?? ''), 'sec-'.$index);

        $columnsIn = is_array($section['columns'] ?? null) ? $section['columns'] : [];
        $defaultSpans = self::LAYOUT_SPANS[$layout] ?? [self::GRID_COLUMNS];
        $columns = [];
        for ($i = 0; $i < $columnCount; $i++) {
            $col = is_array($columnsIn[$i] ?? null) ? $columnsIn[$i] : [];
            $widgetsIn = is_array($col['widgets'] ?? null) ? $col['widgets'] : [];
            $widgets = [];
            foreach (array_values($widgetsIn) as $wIndex => $widget) {
                if (! is_array($widget) || count($widgets) >= self::MAX_WIDGETS_PER_COLUMN) {
                    continue;
                }
                $clean = self::sanitizeWidget($widget, $id.'-c'.$i.'-w'.$wIndex);
                if ($clean !== null) {
                    $widgets[] = $clean;
                }
            }
            $span = self::sanitizeSpan($col['width'] ?? null, $defaultSpans[$i] ?? 1);
            $columns[] = ['width' => $span, 'style' => self::sanitizeStyle($col['style'] ?? []), 'widgets' => $widgets];
        }

        return [
            'id' => $id,
            'layout' => $layout,
            'padding' => $padding,
            'background' => $background,
            'anchor' => self::sanitizeId((string) ($section['anchor'] ?? ''), ''),
            'class' => self::sanitizeClass((string) ($section['class'] ?? '')),
            'visibility' => self::sanitizeVisibility($section['visibility'] ?? 'all'),
            'bg_image' => self::imageSrc((string) ($section['bg_image'] ?? '')),
            'bg_fit' => in_array($section['bg_fit'] ?? 'cover', ['cover', 'contain'], true) ? ($section['bg_fit'] ?? 'cover') : 'cover',
            'overlay' => in_array($section['overlay'] ?? 'none', ['none', 'light', 'medium', 'dark'], true) ? ($section['overlay'] ?? 'none') : 'none',
            'inner_width' => in_array((string) ($section['inner_width'] ?? 'theme'), ['theme', '720', '960', '1120', '1280', 'full'], true)
                ? (string) ($section['inner_width'] ?? 'theme') : 'theme',
            'style' => self::sanitizeStyle($section['style'] ?? []),
            'motion' => Motion::sanitize($section['motion'] ?? 'none'),
            'decor' => Decor::sanitize($section['decor'] ?? 'none'),
            'overlap' => ! empty($section['overlap']),
            'columns' => $columns,
        ];
    }

    /**
     * Column span on the 12-column grid, clamped to 1..12.
     */
    private static function sanitizeSpan(mixed $value, int $fallback): int
    {
        if (! is_numeric($value)) {
            return max(1, min(self::GRID_COLUMNS, $fallback));
        }
        $span = (int) $value;

        return $span >= 1 && $span <= self::GRID_COLUMNS ? $span : max(1, min(self::GRID_COLUMNS, $fallback));
    }

    /**
     * A section's optional CSS class list: space-separated tokens of
     * [A-Za-z0-9_-], each at most 40 chars, capped at 6 tokens.
     */
    private static function sanitizeClass(string $value): string
    {
        $tokens = preg_split('/\s+/', trim($value)) ?: [];
        $out = [];
        foreach ($tokens as $token) {
            if ($token === '' || ! preg_match('/^[A-Za-z0-9_-]{1,40}$/', $token)) {
                continue;
            }
            $out[] = $token;
            if (count($out) >= 6) {
                break;
            }
        }

        return implode(' ', $out);
    }

    private static function sanitizeVisibility(mixed $value): string
    {
        return in_array($value, ['all', 'desktop', 'tablet', 'mobile'], true) ? $value : 'all';
    }

    /**
     * @param  array<string, mixed>  $widget
     * @return array<string, mixed>|null
     */
    private static function sanitizeWidget(array $widget, string $fallbackId): ?array
    {
        $type = (string) ($widget['type'] ?? '');
        if (! in_array($type, self::widgets(), true)) {
            return null;
        }
        $propsIn = is_array($widget['props'] ?? null) ? $widget['props'] : [];
        $props = self::sanitizeProps($type, $propsIn);

        return [
            'id' => self::sanitizeId((string) ($widget['id'] ?? ''), $fallbackId),
            'type' => $type,
            'props' => $props,
            'style' => self::sanitizeStyle($widget['style'] ?? []),
            'motion' => Motion::sanitize($widget['motion'] ?? 'none'),
            'anchor' => self::sanitizeId((string) ($widget['anchor'] ?? ''), ''),
            'class' => self::sanitizeClass((string) ($widget['class'] ?? '')),
            'visibility' => self::sanitizeVisibility($widget['visibility'] ?? 'all'),
        ];
    }

    /**
     * Props are sanitized field by field from the widget registry, so the
     * schema a widget accepts is declared exactly once (Widgets.php).
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private static function sanitizeProps(string $type, array $props): array
    {
        $definition = Widgets::all()[$type] ?? null;
        if ($definition === null) {
            return [];
        }

        $out = [];
        foreach ($definition['fields'] as $field) {
            $key = $field['key'];
            $value = $props[$key] ?? ($field['default'] ?? '');
            $out[$key] = match ($field['type']) {
                'select' => self::option($value, $field['options'] ?? []),
                'url' => self::url($value),
                'image' => self::imageSrc((string) $value),
                'html' => self::sanitizeHtml((string) $value),
                'textarea' => self::text($value, (int) ($field['max'] ?? 400)),
                default => self::text($value, (int) ($field['max'] ?? 160)),
            };
        }

        if (! empty($definition['items'])) {
            $out['items'] = self::sanitizeItems(
                $props['items'] ?? [],
                $definition['items']['keys'],
                (int) $definition['items']['max']
            );
        }

        if (! empty($definition['variants'])) {
            $out = ['variant' => self::variant($type, $props['variant'] ?? '')] + $out;
        }

        return $out;
    }

    /**
     * One of a select field's declared option values, else the first option.
     *
     * @param  array<int, array{0: string, 1: string}>  $options
     */
    private static function option(mixed $value, array $options): string
    {
        $allowed = array_map(static fn ($opt) => (string) $opt[0], $options);
        $value = (string) $value;

        return in_array($value, $allowed, true) ? $value : ($allowed[0] ?? '');
    }

    /**
     * @param  mixed  $items
     * @param  array<int, string>  $keys
     * @return array<int, array<string, string>>
     */
    private static function sanitizeItems(mixed $items, array $keys, int $max): array
    {
        if (! is_array($items)) {
            return [];
        }
        $out = [];
        foreach (array_values($items) as $item) {
            if (! is_array($item) || count($out) >= $max) {
                continue;
            }
            $row = [];
            foreach ($keys as $key) {
                $limit = $key === 'answer' || $key === 'desc' ? 800 : 160;
                if ($key === 'icon') {
                    $limit = 60;
                }
                if ($key === 'src') {
                    $row[$key] = self::imageSrc((string) ($item[$key] ?? ''));
                } elseif (in_array($key, ['url', 'link', 'cta_url', 'button_url'], true)) {
                    $row[$key] = self::url($item[$key] ?? '');
                } else {
                    $row[$key] = self::text($item[$key] ?? '', $limit);
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    private static function text(mixed $value, int $max): string
    {
        if (! is_scalar($value)) {
            return '';
        }
        $value = (string) $value;
        // Plain-text props are rendered escaped by Blade. Seeded PNLCS
        // content can carry inline HTML (<span>, <strong>) and entities;
        // normalise to visible plain text so tags never render literally and
        // entities are not double-encoded. Rich markup belongs to the html
        // widget, which goes through sanitizeHtml() instead.
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = strip_tags($value);
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return mb_substr($value, 0, $max);
    }

    private static function align(mixed $value): string
    {
        return in_array($value, ['left', 'center', 'right'], true) ? (string) $value : 'left';
    }

    /**
     * One URL policy for widget links: anchor, root-relative single slash,
     * or a valid http(s) URL. Unicode paths, IDN hosts and literal spaces in
     * the path are preserved; protocol-relative hosts, backslashes, control
     * characters, unsafe schemes and non-scalar values fall back to '#'.
     */
    public static function url(mixed $value): string
    {
        $raw = is_scalar($value) ? (string) $value : '';
        if (preg_match('/\p{Cc}/u', $raw) !== 0 || str_contains($raw, '\\')) {
            return '#';
        }
        $url = trim($raw, ' ');
        if ($url === '' || str_starts_with($url, '//')) {
            return '#';
        }
        if (str_starts_with($url, '#') || str_starts_with($url, '/')) {
            return mb_substr($url, 0, 500);
        }
        if (Url::isSafeHttpUrl($url)) {
            return mb_substr($url, 0, 500);
        }

        return '#';
    }

    private static function imageSrc(string $src): string
    {
        if (preg_match('/\p{Cc}/u', $src) !== 0 || str_contains($src, '\\')) {
            return '';
        }
        $src = trim($src, ' ');
        if ($src === '' || str_starts_with($src, '//')) {
            return '';
        }
        if (Url::isSafeHttpUrl($src)) {
            return mb_substr($src, 0, 500);
        }
        $path = Branding::safeStoredPath(ltrim($src, '/'));

        return $path !== '' ? mb_substr($path, 0, 500) : '';
    }

    private static function sanitizeHtml(string $html): string
    {
        $html = mb_substr($html, 0, 8000);
        $clean = null;
        if (class_exists(\Masterminds\HTML5::class)) {
            try {
                $parser = new \Masterminds\HTML5(['disable_html_ns' => true]);
                $fragment = $parser->loadHTMLFragment($html);
                $clean = self::sanitizeHtmlNodes($fragment->childNodes);
            } catch (\Throwable) {
                $clean = null;
            }
        }
        if ($clean === null) {
            $clean = self::sanitizeHtmlWithDom($html);
        }
        if ($clean === null) {
            // Last resort without ext-dom: keep readable text, never raw markup.
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $clean = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        }

        return mb_substr($clean, 0, 8000);
    }

    /** @param iterable<\DOMNode> $nodes */
    private static function sanitizeHtmlNodes(iterable $nodes): string
    {
        $clean = '';
        foreach ($nodes as $node) {
            $clean .= self::sanitizeHtmlNode($node);
        }

        return $clean;
    }

    /**
     * Native DOM fallback used when the optional HTML5 parser is absent or
     * throws. It feeds the same allowlist walker, so the output contract is
     * identical; null means even DOMDocument is unavailable.
     */
    private static function sanitizeHtmlWithDom(string $html): ?string
    {
        if (! class_exists(\DOMDocument::class)) {
            return null;
        }
        try {
            $document = new \DOMDocument('1.0', 'UTF-8');
            $previous = libxml_use_internal_errors(true);
            try {
                $loaded = $document->loadHTML(
                    '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',
                    LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
                );
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $body = $document->getElementsByTagName('body')->item(0);
            if (! $loaded || ! $body instanceof \DOMElement) {
                return null;
            }

            return self::sanitizeHtmlNodes($body->childNodes);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function sanitizeHtmlNode(\DOMNode $node): string
    {
        if ($node instanceof \DOMText || $node instanceof \DOMCdataSection) {
            return htmlspecialchars($node->nodeValue ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        }
        if (! $node instanceof \DOMElement) {
            return '';
        }

        $tag = strtolower($node->localName ?: $node->tagName);
        if (in_array($tag, self::HTML_DROP_CONTENT_TAGS, true)) {
            return '';
        }

        $children = '';
        foreach ($node->childNodes as $child) {
            $children .= self::sanitizeHtmlNode($child);
        }
        if (! in_array($tag, self::HTML_ALLOWED_TAGS, true)) {
            return $children;
        }
        if ($tag === 'br') {
            return '<br>';
        }

        $attributes = '';
        if ($tag === 'a') {
            $href = self::sanitizeHtmlUrl($node->getAttribute('href'));
            if ($href !== null) {
                $attributes .= ' href="'.htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8').'"';
            }
            if ($node->hasAttribute('title')) {
                $attributes .= ' title="'.htmlspecialchars($node->getAttribute('title'), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8').'"';
            }
        }

        return '<'.$tag.$attributes.'>'.$children.'</'.$tag.'>';
    }

    private static function sanitizeHtmlUrl(string $url): ?string
    {
        $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/\p{Cc}/u', $url) !== 0 || str_contains($url, '\\')) {
            return null;
        }
        $url = trim($url, ' ');
        if ($url === '' || str_starts_with($url, '//')) {
            return null;
        }
        if (str_starts_with($url, '#') || str_starts_with($url, '/') || Url::isSafeHttpUrl($url)) {
            return mb_substr($url, 0, 2000);
        }
        if (preg_match('#^(?:mailto|tel):#i', $url) === 1) {
            return mb_substr($url, 0, 2000);
        }
        // Legacy rich text often carries scheme-less relative links; keep
        // them. "Has a scheme" is decided by inspection, not by parse_url:
        // the parser returns false for seriously malformed URLs, and reading
        // that failure as "no scheme" would let javascript://:80x%0Aalert(1)
        // through as a relative link. Any colon before the first /?# is a
        // scheme delimiter, and only http(s)/mailto/tel passed above.
        return preg_match('~^[^/?#]*:~', $url) !== 1 ? mb_substr($url, 0, 2000) : null;
    }

    private static function sanitizeBackground(string $value): string
    {
        if (in_array($value, ['default', 'tinted', 'dark', 'primary'], true)) {
            return $value;
        }
        $hex = Palette::normalize($value);

        return $hex ?? 'default';
    }

    /* ── Freeform style overrides ─────────────────────────────────────── */

    /**
     * Optional per-element style overrides from the builder's Advanced panel.
     * Every key is whitelisted, every value is validated and range-clamped;
     * the renderer only maps them onto CSS custom properties, so nothing the
     * admin types can become arbitrary CSS.
     *
     * @return array<string, mixed>
     */
    public static function sanitizeStyle(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $style = [];
        foreach (['color', 'bg'] as $key) {
            $hex = Palette::normalize((string) ($raw[$key] ?? ''));
            if ($hex !== null) {
                $style[$key] = $hex;
            }
        }

        // key => allowed unit => [min, max] (units differ in natural scale)
        $lengths = [
            'fs' => ['px' => [8, 96], 'rem' => [0.5, 6], 'em' => [0.5, 6]],
            'btn_fs' => ['px' => [8, 40], 'rem' => [0.5, 2.5]],
            'lh' => ['' => [0.8, 3], 'em' => [0.8, 3]],
            'ls' => ['px' => [-2, 10], 'em' => [-0.2, 1]],
            'gap' => ['px' => [0, 96], 'rem' => [0, 6]],
            'max' => ['px' => [120, 2400], 'rem' => [10, 150], '%' => [10, 100], 'vw' => [10, 100]],
            'min_h' => ['px' => [0, 2000], 'rem' => [0, 120], 'vh' => [0, 100]],
            'radius' => ['px' => [0, 80], 'rem' => [0, 5], '%' => [0, 50]],
        ];
        foreach ($lengths as $key => $ranges) {
            $value = self::length($raw[$key] ?? null, $ranges);
            if ($value !== null) {
                $style[$key] = $value;
            }
        }

        foreach (['pad', 'mar'] as $key) {
            $box = self::box($raw[$key] ?? null);
            if ($box !== null) {
                $style[$key] = $box;
            }
        }

        $fw = (string) ($raw['fw'] ?? '');
        if (in_array($fw, ['300', '400', '500', '600', '700', '800', '900'], true)) {
            $style['fw'] = $fw;
        }
        $ta = (string) ($raw['ta'] ?? '');
        if (in_array($ta, ['left', 'center', 'right'], true)) {
            $style['ta'] = $ta;
        }
        $tt = (string) ($raw['tt'] ?? '');
        if (in_array($tt, ['none', 'uppercase'], true)) {
            $style['tt'] = $tt;
        }
        $shadow = (string) ($raw['shadow'] ?? '');
        if (in_array($shadow, ['none', 'sm', 'md', 'lg'], true)) {
            $style['shadow'] = $shadow;
        }
        if (isset($raw['opacity']) && is_numeric($raw['opacity'])) {
            $style['opacity'] = (string) round(max(0.0, min(1.0, (float) $raw['opacity'])), 2);
        }

        $hoverRaw = is_array($raw['hover'] ?? null) ? $raw['hover'] : [];
        $hover = [];
        foreach (['color', 'bg'] as $key) {
            $hex = Palette::normalize((string) ($hoverRaw[$key] ?? ''));
            if ($hex !== null) {
                $hover[$key] = $hex;
            }
        }
        $lift = self::length($hoverRaw['lift'] ?? null, ['px' => [0, 16]]);
        if ($lift !== null) {
            $hover['lift'] = $lift;
        }
        if (isset($hoverRaw['scale']) && is_numeric($hoverRaw['scale'])) {
            $hover['scale'] = (string) round(max(1.0, min(1.15, (float) $hoverRaw['scale'])), 2);
        }
        if ($hover !== []) {
            $style['hover'] = $hover;
        }

        return $style;
    }

    /**
     * A CSS length in one of the allowed units, range-checked per unit.
     *
     * @param  array<string, array{0: float|int, 1: float|int}>  $ranges
     */
    private static function length(mixed $value, array $ranges): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '' || preg_match('/^(-?\d{1,4}(?:\.\d{1,2})?)(px|rem|em|%|vw|vh)?$/', $value, $m) !== 1) {
            return null;
        }
        $unit = $m[2] ?? '';
        if (! isset($ranges[$unit])) {
            return null;
        }
        [$min, $max] = $ranges[$unit];
        $number = (float) $m[1];
        if ($number < $min || $number > $max) {
            return null;
        }
        $num = $m[1];
        if (str_contains($num, '.')) {
            $num = rtrim(rtrim($num, '0'), '.');
        }
        if ($num === '' || $num === '-') {
            $num = '0';
        }

        return $num.$unit;
    }

    /**
     * Four-sided spacing (top right bottom left); one value expands.
     *
     * @return array<int, string>|null
     */
    private static function box(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = preg_split('/\s+/', trim($value)) ?: [];
        }
        if (! is_array($value)) {
            return null;
        }
        $parts = array_values($value);
        if (count($parts) === 1) {
            $parts = array_fill(0, 4, $parts[0]);
        }
        if (count($parts) !== 4) {
            return null;
        }
        $out = [];
        foreach ($parts as $part) {
            $len = self::length($part, ['px' => [0, 160], 'rem' => [0, 10]]);
            if ($len === null) {
                return null;
            }
            $out[] = $len;
        }

        return $out;
    }

    private static function variant(string $type, mixed $value): string
    {
        $options = Widgets::variants($type);
        $value = (string) $value;

        return in_array($value, $options, true) ? $value : ($options[0] ?? '');
    }

    /**
     * A sanitized style array as CSS custom properties for a style attribute.
     * Names are fixed here, so only whitelisted values are ever printed.
     *
     * @param  array<string, mixed>  $style
     */
    public static function styleVars(array $style): string
    {
        $map = [
            'color' => '--czw-el-color',
            'bg' => '--czw-el-bg',
            'fs' => '--czw-el-fs',
            'btn_fs' => '--czw-el-btn-fs',
            'lh' => '--czw-el-lh',
            'ls' => '--czw-el-ls',
            'fw' => '--czw-el-fw',
            'ta' => '--czw-el-ta',
            'tt' => '--czw-el-tt',
            'gap' => '--czw-el-gap',
            'max' => '--czw-el-max',
            'min_h' => '--czw-el-min-h',
            'radius' => '--czw-el-radius',
            'opacity' => '--czw-el-opacity',
        ];
        $out = '';
        foreach ($map as $key => $var) {
            if (isset($style[$key]) && $style[$key] !== '') {
                $out .= $var.':'.$style[$key].';';
            }
        }
        foreach (['pad' => '--czw-el-pad', 'mar' => '--czw-el-mar'] as $key => $prefix) {
            $box = $style[$key] ?? null;
            if (is_array($box) && count($box) === 4) {
                $out .= $prefix.'-t:'.$box[0].';'.$prefix.'-r:'.$box[1].';'.$prefix.'-b:'.$box[2].';'.$prefix.'-l:'.$box[3].';';
            }
        }
        $hover = is_array($style['hover'] ?? null) ? $style['hover'] : [];
        foreach (['color' => '--czw-el-hover-color', 'bg' => '--czw-el-hover-bg', 'lift' => '--czw-el-hover-lift', 'scale' => '--czw-el-hover-scale'] as $key => $var) {
            if (isset($hover[$key])) {
                $out .= $var.':'.$hover[$key].';';
            }
        }

        return $out;
    }

    /**
     * Classes that switch on the style features which are not plain custom
     * properties (hover transitions, shadow presets, guarded typography).
     *
     * @param  array<string, mixed>  $style
     */
    public static function styleClasses(array $style): string
    {
        $classes = [];
        $hover = is_array($style['hover'] ?? null) ? $style['hover'] : [];
        if (isset($hover['bg'])) {
            $classes[] = 'czw-el-hover-bg';
        }
        if (isset($hover['color'])) {
            $classes[] = 'czw-el-hover-color';
        }
        if (isset($hover['lift']) || isset($hover['scale'])) {
            $classes[] = 'czw-el-hover-move';
        }
        if (($style['shadow'] ?? '') !== '') {
            $classes[] = 'czw-el-shadow-'.$style['shadow'];
        }
        foreach (['fs', 'btn_fs', 'fw', 'lh', 'ls', 'tt', 'color', 'ta', 'gap', 'max', 'min_h', 'radius', 'opacity', 'pad', 'mar'] as $key) {
            if (isset($style[$key]) && $style[$key] !== '' && $style[$key] !== []) {
                $classes[] = 'czw-el-'.str_replace('_', '-', $key);
            }
        }
        if (isset($style['bg']) && $style['bg'] !== '') {
            $classes[] = 'czw-el-bg';
        }

        return implode(' ', $classes);
    }

    private static function sanitizeId(string $id, string $fallback): string
    {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?? '';
        if ($id === '' || strlen($id) > 40) {
            return $fallback;
        }

        return $id;
    }

    /**
     * Map one PNLCS / Cloudzy section slug onto a page section.
     *
     * @param  \Illuminate\Support\Collection<string, mixed>|array<string, mixed>  $content
     * @return array<string, mixed>|null
     */
    public static function mapSectionToWidgets(string $slug, $content): ?array
    {
        $get = function (string $key) use ($content): string {
            if (is_array($content)) {
                $item = $content[$key] ?? null;
            } else {
                $item = $content->get($key);
            }
            if (is_object($item) && isset($item->content_value)) {
                return (string) $item->content_value;
            }

            return is_string($item) ? $item : '';
        };

        return match ($slug) {
            'hero' => [
                'id' => 'seed-hero',
                'layout' => 'full',
                'padding' => 'xl',
                'background' => 'primary',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-hero-w',
                        'type' => 'hero',
                        'props' => [
                            'title' => $get('title') !== '' ? $get('title') : $get('headline'),
                            'subtitle' => $get('subtitle'),
                            'description' => $get('description'),
                            'badge_text' => $get('badge_text'),
                            'button_label' => $get('button_text') !== '' ? $get('button_text') : $get('cta_text'),
                            'button_url' => $get('button_url') !== '' ? $get('button_url') : $get('cta_url'),
                            'stat_1_icon' => $get('stat_1_icon'),
                            'stat_1_text' => $get('stat_1_text'),
                            'stat_2_icon' => $get('stat_2_icon'),
                            'stat_2_text' => $get('stat_2_text'),
                            'callout_1_icon' => $get('callout_1_icon'),
                            'callout_1_text' => $get('callout_1_text'),
                            'callout_2_icon' => $get('callout_2_icon'),
                            'callout_2_text' => $get('callout_2_text'),
                            'align' => 'center',
                        ],
                    ]],
                ]],
            ],
            'domain-search' => [
                'id' => 'seed-domain-search',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'default',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-domain-search-w',
                        'type' => 'domain-search',
                        'props' => [
                            'title' => $get('title'),
                            'subtitle' => $get('subtitle'),
                            'placeholder' => $get('placeholder') !== '' ? $get('placeholder') : 'Enter your domain name...',
                        ],
                    ]],
                ]],
            ],
            'docker-apps' => [
                'id' => 'seed-docker-apps',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'default',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-docker-apps-w',
                        'type' => 'docker-apps',
                        'props' => [
                            'eyebrow' => $get('eyebrow'),
                            'title' => $get('title') !== '' ? $get('title') : 'Docker app catalogue',
                            'subtitle' => $get('subtitle'),
                            'limit' => $get('limit') !== '' ? $get('limit') : '24',
                            'point_1' => $get('point_1'),
                            'point_2' => $get('point_2'),
                            'point_3' => $get('point_3'),
                            'cta_text' => $get('cta_text'),
                            'cta_url' => $get('cta_url'),
                            'cta2_text' => $get('cta2_text'),
                            'cta2_url' => $get('cta2_url'),
                            'variant' => 'showcase',
                        ],
                    ]],
                ]],
            ],
            'infrastructure' => [
                'id' => 'seed-infrastructure',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'default',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-infrastructure-w',
                        'type' => 'features',
                        'props' => [
                            'title' => $get('title'),
                            'subtitle' => $get('subtitle'),
                            'items' => self::decodeItems($get('cards'), ['icon', 'title', 'desc']),
                            'variant' => 'cards',
                        ],
                    ]],
                ]],
            ],
            'promo-cards' => [
                'id' => 'seed-promo-cards',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'tinted',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-promo-cards-w',
                        'type' => 'promo-cards',
                        'props' => [
                            'title' => $get('title'),
                            'subtitle' => $get('subtitle'),
                            'items' => self::decodePromoCards($get('cards')),
                            'variant' => 'cards',
                        ],
                    ]],
                ]],
            ],
            'hosting-plans', 'vps-plans' => [
                'id' => 'seed-'.$slug,
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'tinted',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-'.$slug.'-w',
                        'type' => 'hosting-plans',
                        'props' => [
                            'title' => $get('title'),
                            'subtitle' => $get('subtitle'),
                            'product_type' => $slug === 'vps-plans' ? 'vps' : 'hosting',
                            'limit' => $slug === 'vps-plans' ? '4' : '3',
                            'aside_icon' => $get($slug === 'vps-plans' ? 'visual_icon' : 'promo_icon'),
                            'aside_title' => $get($slug === 'vps-plans' ? 'visual_title' : 'promo_title'),
                            'aside_text' => $get($slug === 'vps-plans' ? 'visual_desc' : 'promo_text'),
                            'aside_button_label' => $slug === 'vps-plans' ? '' : $get('promo_cta'),
                            'aside_button_url' => $slug === 'vps-plans' ? '' : '/client/store',
                        ],
                    ]],
                ]],
            ],
            'stats' => [
                'id' => 'seed-stats',
                'layout' => 'full',
                'padding' => 'md',
                'background' => 'default',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-stats-w',
                        'type' => 'stats',
                        'props' => [
                            'title' => $get('title'),
                            'items' => self::decodeStats($get('items')),
                            'variant' => 'row',
                        ],
                    ]],
                ]],
            ],
            'testimonials' => [
                'id' => 'seed-testimonials',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'tinted',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-testimonials-w',
                        'type' => 'testimonials',
                        'props' => [
                            'title' => $get('title'),
                            'subtitle' => $get('subtitle'),
                            'items' => self::decodeTestimonials($get('items')),
                            'variant' => 'cards',
                        ],
                    ]],
                ]],
            ],
            'faq' => [
                'id' => 'seed-faq',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'default',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-faq-w',
                        'type' => 'faq',
                        'props' => [
                            'title' => $get('title'),
                            'subtitle' => $get('subtitle'),
                            'items' => self::decodeItems($get('items'), ['question', 'answer']),
                        ],
                    ]],
                ]],
            ],
            'cta-banner' => [
                'id' => 'seed-cta',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'primary',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-cta-w',
                        'type' => 'cta',
                        'props' => [
                            'title' => $get('title'),
                            'subtitle' => $get('subtitle'),
                            'button_label' => $get('button_text') !== '' ? $get('button_text') : $get('cta_text'),
                            'button_url' => $get('button_url') !== '' ? $get('button_url') : $get('cta_url'),
                            'note' => $get('note_text'),
                        ],
                    ]],
                ]],
            ],
            'features' => [
                'id' => 'seed-features',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'default',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-features-w',
                        'type' => 'features',
                        'props' => [
                            'title' => $get('title'),
                            'subtitle' => $get('subtitle'),
                            'items' => self::decodeItems($get('items'), ['icon', 'title', 'desc']),
                        ],
                    ]],
                ]],
            ],
            'steps' => [
                'id' => 'seed-steps',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'tinted',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-steps-w',
                        'type' => 'steps',
                        'props' => [
                            'title' => $get('title'),
                            'items' => self::decodeItems($get('items'), ['title', 'desc']),
                        ],
                    ]],
                ]],
            ],
            'media-text' => [
                'id' => 'seed-media-text',
                'layout' => 'half',
                'padding' => 'lg',
                'background' => 'default',
                'columns' => [
                    ['widgets' => [[
                        'id' => 'seed-media-text-img',
                        'type' => 'image',
                        'props' => ['src' => $get('image'), 'alt' => $get('title')],
                    ]]],
                    ['widgets' => [
                        [
                            'id' => 'seed-media-text-h',
                            'type' => 'heading',
                            'props' => ['text' => $get('title'), 'level' => '2', 'align' => 'left'],
                        ],
                        [
                            'id' => 'seed-media-text-t',
                            'type' => 'text',
                            'props' => ['text' => $get('body') !== '' ? $get('body') : $get('text'), 'align' => 'left'],
                        ],
                    ]],
                ],
            ],
            'rich-text' => [
                'id' => 'seed-rich-text',
                'layout' => 'full',
                'padding' => 'lg',
                'background' => 'default',
                'columns' => [[
                    'widgets' => [[
                        'id' => 'seed-rich-text-w',
                        'type' => 'html',
                        'props' => ['html' => $get('body') !== '' ? $get('body') : $get('html')],
                    ]],
                ]],
            ],
            // Unknown native sections are skipped, never represented by an
            // empty heading. Add an explicit mapping when a real editable
            // widget exists for the section's data.
            default => null,
        };
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<int, array<string, string>>
     */
    private static function decodeItems(string $json, array $keys): array
    {
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }

        return self::sanitizeItems($decoded, $keys, 20);
    }

    /**
     * @return array<int, array<string, string>>
     */
    private static function decodePromoCards(string $json): array
    {
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }

        return self::sanitizeItems($decoded, ['title', 'subtitle', 'old_price', 'new_price', 'period', 'cta_text', 'cta_url'], 8);
    }

    /**
     * PNLCS calls a testimonial's body `text`; the Studio widget uses `quote`.
     *
     * @return array<int, array<string, string>>
     */
    private static function decodeTestimonials(string $json): array
    {
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }
        $items = [];
        foreach (array_slice(array_values($decoded), 0, 9) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $items[] = [
                'quote' => $item['text'] ?? $item['quote'] ?? '',
                'name' => $item['name'] ?? '',
                'role' => $item['role'] ?? '',
            ];
        }

        return self::sanitizeItems($items, ['quote', 'name', 'role'], 9);
    }

    /**
     * PNLCS stats use separate number/suffix fields; the Studio widget keeps
     * their displayed value together without changing the stored source.
     *
     * @return array<int, array<string, string>>
     */
    private static function decodeStats(string $json): array
    {
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }
        $items = [];
        foreach (array_slice(array_values($decoded), 0, 6) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $items[] = [
                'value' => (string) ($item['number'] ?? $item['value'] ?? '').(string) ($item['suffix'] ?? ''),
                'label' => $item['label'] ?? '',
            ];
        }

        return self::sanitizeItems($items, ['value', 'label'], 6);
    }
}
