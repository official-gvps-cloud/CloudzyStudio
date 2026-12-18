<?php

namespace Modules\Addons\CloudzyStudio\Support;

use Illuminate\Support\Str;

/**
 * The pages an admin can attach per-page SEO to. Each family matches a
 * group of routes; the first matching pattern wins, so list the specific
 * families before the broad ones.
 *
 * @phpstan-type Entry array{key: string, label: string, area: string, pattern: string}
 */
final class Pages
{
    /**
     * @return array<int, Entry>
     */
    public static function all(): array
    {
        return [
            ['key' => 'home', 'label' => 'Homepage', 'area' => 'public', 'pattern' => 'home'],
            ['key' => 'legal', 'label' => 'Legal pages', 'area' => 'public', 'pattern' => 'legal.*'],
            ['key' => 'knowledgebase', 'label' => 'Knowledge base', 'area' => 'public', 'pattern' => 'client.kb.*'],
            ['key' => 'announcements', 'label' => 'Announcements', 'area' => 'public', 'pattern' => 'client.announcements.*'],
            ['key' => 'contact', 'label' => 'Contact', 'area' => 'public', 'pattern' => 'client.contact'],
            ['key' => 'domain-search', 'label' => 'Domain search', 'area' => 'public', 'pattern' => 'client.domain.search*'],
            ['key' => 'store', 'label' => 'Store', 'area' => 'public', 'pattern' => 'client.store*'],
            ['key' => 'network-status', 'label' => 'Network status', 'area' => 'public', 'pattern' => 'client.network-status'],
            ['key' => 'cart', 'label' => 'Cart', 'area' => 'public', 'pattern' => 'client.cart*'],
            ['key' => 'domain-pricing', 'label' => 'Domain pricing', 'area' => 'public', 'pattern' => 'client.domain.pricing'],
            ['key' => 'login', 'label' => 'Sign in', 'area' => 'auth', 'pattern' => 'client.login'],
            ['key' => 'register', 'label' => 'Register', 'area' => 'auth', 'pattern' => 'client.register'],
            ['key' => 'password', 'label' => 'Password reset', 'area' => 'auth', 'pattern' => 'client.password.*'],
            ['key' => 'two-factor', 'label' => 'Two-factor', 'area' => 'auth', 'pattern' => 'client.2fa*'],
            ['key' => 'invite', 'label' => 'Invitation', 'area' => 'auth', 'pattern' => 'client.invite*'],
            ['key' => 'verification', 'label' => 'Email verification', 'area' => 'auth', 'pattern' => 'client.verification.*'],
            ['key' => 'dashboard', 'label' => 'Dashboard', 'area' => 'client', 'pattern' => 'client.home'],
            ['key' => 'services', 'label' => 'Services', 'area' => 'client', 'pattern' => 'client.services*'],
            ['key' => 'domains', 'label' => 'Domains', 'area' => 'client', 'pattern' => 'client.domains*'],
            ['key' => 'billing', 'label' => 'Invoices', 'area' => 'client', 'pattern' => 'client.invoices*'],
            ['key' => 'funds', 'label' => 'Add funds', 'area' => 'client', 'pattern' => 'client.funds*'],
            ['key' => 'quotes', 'label' => 'Quotes', 'area' => 'client', 'pattern' => 'client.quotes*'],
            ['key' => 'payment-methods', 'label' => 'Payment methods', 'area' => 'client', 'pattern' => 'client.payment-methods*'],
            ['key' => 'emails', 'label' => 'Email history', 'area' => 'client', 'pattern' => 'client.emails*'],
            ['key' => 'support', 'label' => 'Support', 'area' => 'client', 'pattern' => 'client.tickets*'],
            ['key' => 'ssl', 'label' => 'SSL certificates', 'area' => 'client', 'pattern' => 'client.ssl*'],
            ['key' => 'account', 'label' => 'Account', 'area' => 'client', 'pattern' => 'client.account*'],
            ['key' => 'affiliates', 'label' => 'Affiliates', 'area' => 'client', 'pattern' => 'client.affiliates*'],
        ];
    }

    /**
     * The family a route belongs to, or null.
     *
     * @return Entry|null
     */
    public static function forRoute(?string $routeName): ?array
    {
        if (! is_string($routeName) || $routeName === '') {
            return null;
        }
        foreach (self::all() as $entry) {
            if (Str::is($entry['pattern'], $routeName)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @return Entry|null
     */
    public static function find(string $key): ?array
    {
        foreach (self::all() as $entry) {
            if ($entry['key'] === $key) {
                return $entry;
            }
        }

        return null;
    }
}
