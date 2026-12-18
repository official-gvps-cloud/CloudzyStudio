<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\DomainPricing;
use App\Models\DockerApp;
use App\Models\Server;
use App\Services\Module\ModuleRegistry;
use Illuminate\Support\Facades\Cache;

/**
 * The public navigation catalog: the real visible product groups and active
 * products, shaped for the theme's Hosting / Servers mega menus.
 *
 * PNLCS's own navigation partial hardcodes four generic "Shared / WordPress /
 * Business / Reseller" links. The Cloudzy theme overrides that partial and asks
 * this class what is actually sold, so the menu never points at products the
 * operator does not offer. Every method is read-only and fails soft to an empty
 * list so the theme's static fallback can render.
 */
final class Catalog
{
    /**
     * Active products that belong to visible groups, with nav metadata.
     *
     * @return array<int, array{id:int, name:string, url:string, icon:string, group:string, is_server:bool}>
     */
    public static function navProducts(): array
    {
        try {
            $groups = ProductGroup::where('hidden', false)
                ->with(['products' => function ($q) {
                    $q->active()->orderBy('sort_order');
                }])
                ->orderBy('sort_order')
                ->get();
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($groups as $group) {
            foreach ($group->products as $product) {
                $name = (string) $product->name;
                $serverType = (string) ($product->server_type ?? '');
                $isServer = self::isServerProduct($name, $serverType);
                $url = self::productUrl($product);
                if ($url === '') {
                    continue;
                }
                $out[] = [
                    'id' => (int) $product->id,
                    'name' => $name,
                    'url' => $url,
                    'icon' => self::iconFor($name, $isServer),
                    'group' => (string) $group->name,
                    'is_server' => $isServer,
                ];
            }
        }

        return $out;
    }

    /**
     * Products shown in the Hosting mega menu (shared / reseller / app hosting).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function hostingProducts(): array
    {
        return array_values(array_filter(self::navProducts(), fn ($p) => ! $p['is_server']));
    }

    /**
     * Products shown in the Servers dropdown (VPS / VDS / dedicated / cloud).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function serverProducts(): array
    {
        return array_values(array_filter(self::navProducts(), fn ($p) => $p['is_server']));
    }

    /**
     * Server-ish products are detected by the module type the product uses or,
     * for generic hosting records, by the same keywords the hardcoded nav used.
     * Pure so it can be unit tested without a database.
     */
    public static function isServerProduct(string $name, string $serverType): bool
    {
        $type = strtolower(trim($serverType));
        // A real provisioning module (linode, panelica, proxmox, …) means the
        // product is infrastructure even if its name is generic. The built-in
        // "custom"/manual type and an empty type defer to the name keywords.
        if ($type !== '' && $type !== 'custom') {
            return true;
        }

        return (bool) preg_match('/\b(vps|vds|dedicated|cloud|server|root|bare\s?metal)\b/i', $name);
    }

    /**
     * Pick a Remix icon for a product link, mirroring the core nav's choices.
     * Pure.
     */
    public static function iconFor(string $name, bool $isServer): string
    {
        $n = strtolower($name);
        if (str_contains($n, 'wordpress')) {
            return 'ri-wordpress-line';
        }
        if (str_contains($n, 'reseller')) {
            return 'ri-group-line';
        }
        if (str_contains($n, 'business') || str_contains($n, 'enterprise')) {
            return 'ri-building-line';
        }
        if ($isServer) {
            if (preg_match('/dedicated|bare|harddrive/', $n)) {
                return 'ri-hard-drive-2-line';
            }
            if (str_contains($n, 'cloud') || str_contains($n, 'vps') || str_contains($n, 'vds')) {
                return 'ri-cloud-line';
            }

            return 'ri-server-line';
        }

        return 'ri-server-line';
    }

    /**
     * All enabled domain extensions sold, normalised to a leading dot
     * (".com", ".co.uk"), in the operator's sort order. The homepage
     * WelcomeController only passes a capped list of popular TLDs, while the
     * freeform domain-search widget needs the full catalogue the real
     * /client/domain-search page shows. Read-only; empty on any failure so the
     * view can use its static fallback.
     *
     * @return array<int, string>
     */
    public static function tlds(): array
    {
        try {
            return DomainPricing::where('enabled', true)
                ->orderBy('is_popular', 'desc')
                ->orderBy('sort_order')
                ->orderBy('extension')
                ->pluck('extension')
                ->map(static fn ($ext) => '.'.ltrim((string) $ext, '.'))
                ->filter(static fn ($ext) => $ext !== '.')
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Enabled extension pricing in the homepage's preferred order. When the
     * core suggestion helper is available, use the same operator-selected
     * order as PNLCS's native homepage, then fill any remaining slots with the
     * enabled catalogue.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\DomainPricing>|array<int, mixed>
     */
    public static function domainPricing(int $limit = 8)
    {
        $limit = max(1, min(40, $limit));

        try {
            if (class_exists(\App\Support\DomainSuggestions::class)) {
                $suggested = \App\Support\DomainSuggestions::tlds();
                $available = DomainPricing::where('enabled', true)
                    ->whereIn('extension', $suggested)
                    ->get()
                    ->keyBy('extension');
                $rows = collect($suggested)
                    ->map(static fn ($tld) => $available->get($tld))
                    ->filter()
                    ->take($limit)
                    ->values();

                if ($rows->count() < $limit) {
                    $rows = $rows->concat(
                        DomainPricing::where('enabled', true)
                            ->when($rows->isNotEmpty(), static fn ($query) => $query->whereNotIn('extension', $rows->pluck('extension')->all()))
                            ->orderByDesc('is_popular')
                            ->orderBy('sort_order')
                            ->orderBy('extension')
                            ->take($limit - $rows->count())
                            ->get()
                    )->values();
                }

                return $rows;
            }

            return DomainPricing::where('enabled', true)
                ->orderByDesc('is_popular')
                ->orderBy('sort_order')
                ->orderBy('extension')
                ->take($limit)
                ->get();
        } catch (\Throwable) {
            return class_exists(\Illuminate\Support\Collection::class) ? collect() : [];
        }
    }

    /**
     * Sellable Docker applications from the active Panelica catalogue,
     * decorated with the operator's local logos and presentation settings.
     * Shares the native homepage cache key so the panel is not queried twice
     * during one request or between the native and freeform homepages.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function dockerApps(): array
    {
        if (! class_exists(DockerApp::class) || ! class_exists(Server::class) || ! class_exists(ModuleRegistry::class)) {
            return [];
        }

        try {
            $server = Server::where('type', 'panelica')->where('active', true)->first();
            if (! $server) {
                return [];
            }

            $key = 'showcase-apps:'.$server->id.':'.optional($server->updated_at)->timestamp;
            $templates = Cache::get($key);
            if (! is_array($templates)) {
                $templates = self::panelAppTemplates($server);
                Cache::put($key, $templates, $templates === [] ? 60 : 300);
            }

            return DockerApp::decorate($templates, sellableOnly: true);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Payment badges selectable in the footer manager. Each id maps to a local
     * SVG shipped with the theme (the footer renders <img>, never hotlinked
     * brand assets). Order here is the display order in the editor and footer.
     *
     * @return array<int, array{id: string, label: string, asset: string}>
     */
    public static function paymentOptions(): array
    {
        return [
            ['id' => 'visa',       'label' => 'Visa',        'asset' => 'img/payments/visa.svg'],
            ['id' => 'mastercard', 'label' => 'Mastercard',  'asset' => 'img/payments/mastercard.svg'],
            ['id' => 'amex',       'label' => 'American Express', 'asset' => 'img/payments/amex.svg'],
            ['id' => 'paypal',     'label' => 'PayPal',      'asset' => 'img/payments/paypal.svg'],
            ['id' => 'bitcoin',    'label' => 'Bitcoin',     'asset' => 'img/payments/bitcoin.svg'],
        ];
    }

    /**
     * The default selected badges (the five the core footer hardcoded).
     *
     * @return array<int, string>
     */
    public static function defaultPayments(): array
    {
        return array_map(static fn (array $o): string => $o['id'], self::paymentOptions());
    }

    /**
     * Validate an arbitrary list of posted payment ids against the catalog,
     * preserving catalog order and dropping anything unknown.
     *
     * @param  mixed  $ids
     * @return array<int, string>
     */
    public static function sanitizePayments(mixed $ids): array
    {
        if (! is_array($ids)) {
            return [];
        }
        $allowed = array_column(self::paymentOptions(), 'id');
        $clean = [];
        foreach ($ids as $id) {
            $id = is_scalar($id) ? strtolower(trim((string) $id)) : '';
            if ($id !== '' && in_array($id, $allowed, true) && ! in_array($id, $clean, true)) {
                $clean[] = $id;
            }
        }

        return $clean;
    }

    private static function productUrl(Product $product): string
    {
        try {
            return (string) route('client.store.configure', $product);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function panelAppTemplates($server): array
    {
        try {
            $module = app(ModuleRegistry::class)->getServerModule('panelica');
            if (! $module || ! method_exists($module, 'appTemplates')) {
                return [];
            }

            $templates = $module->appTemplates($server);

            return is_array($templates) ? $templates : [];
        } catch (\Throwable) {
            return [];
        }
    }
}
