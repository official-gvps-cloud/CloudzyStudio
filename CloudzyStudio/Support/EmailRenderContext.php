<?php

namespace Modules\Addons\CloudzyStudio\Support;

/**
 * The unmerged template context for outgoing custom emails.
 *
 * Core's ApplyEmailTemplate listener merges `{field}` values into
 * `email_templates.message` and passes the MERGED body to
 * `view('emails.custom')`. Parsing that merged text with EmailBlocks would
 * let a customer-controlled value (a support ticket message, a client name)
 * inject operator markup such as `[Verify](https://evil.example)` and become
 * a real link in the recipient's mail. This class captures the operator's
 * UNMERGED body at MessageSending, before core merges it, and only renders
 * when the merged body core passed matches that capture byte for byte
 * (parse the operator template first, substitute after).
 *
 * The capture listener is registered on Illuminate\Mail\Events\MessageSending
 * from CloudzyStudioServiceProvider::boot(). It mirrors the lookup core's
 * ApplyEmailTemplate::handle() performs so the merged body it expects is
 * exactly the one core will hand the view. It only reads the event: it never
 * modifies or cancels the message, and every failure leaves the context
 * empty so the view falls back to the safe escaped paragraph loop.
 */
final class EmailRenderContext
{
    /**
     * The last captured template: the operator's unmerged message, the merge
     * vars core would use and the merged body core is expected to pass on.
     *
     * @var array{message: string, vars: array<string, string>, merged: string}|null
     */
    private static ?array $pending = null;

    /**
     * MessageSending listener. Replicates the lookup core's
     * ApplyEmailTemplate::handle() performs (client locale, template row,
     * merge vars) so the merge computed here matches core's byte for byte.
     * Never throws.
     *
     * @param  object  $event  Illuminate\Mail\Events\MessageSending
     */
    public static function capture(object $event, ?\App\Services\EmailTemplateService $service = null): void
    {
        self::$pending = null;

        try {
            $data = is_array($event->data ?? null) ? $event->data : [];
            $mailable = $data['__laravel_mailable'] ?? null;
            if (! is_string($mailable) && ! is_object($mailable)) {
                return;
            }

            if ($service === null) {
                if (! class_exists(\App\Services\EmailTemplateService::class)) {
                    return;
                }
                $service = app(\App\Services\EmailTemplateService::class);
            }

            $client = $service->clientFrom($data);
            // The language the recipient reads the site in, exactly what core
            // ApplyEmailTemplate resolves before its own lookup:
            // Client::siteLocale() (own language when it is switched on, else
            // the shop's default) with the mailable's locale when no client is
            // in the data. The raw `language` column is not enough — a client
            // whose saved code is switched off or blank reads the default.
            $locale = $client?->siteLocale() ?? self::currentLocale();

            // Same locale switch core does before resolving the template and
            // its vars: varsFor() may translate, and the template row is per
            // language, so the captured body must be the one core will use.
            // The previous locale is ALWAYS restored: Studio's capture runs
            // before core's own listener on the same event, and a leaked
            // locale would leave every later render (queued mail, notifications)
            // in the recipient's language.
            $previousLocale = self::currentLocale();
            try {
                if ($locale && $locale !== '' && $locale !== $previousLocale) {
                    self::setLocale($locale);
                }

                $template = $service->forMailable($mailable, $locale);
                if (! $template || ! $template->custom || trim((string) $template->message) === '') {
                    return;
                }

                $vars = $service->varsFor($data);
                $vars = is_array($vars) ? $vars : [];
                $message = (string) $template->message;

                self::$pending = [
                    'message' => $message,
                    'vars' => $vars,
                    'merged' => $service->merge($message, $vars),
                ];
            } finally {
                if (self::currentLocale() !== $previousLocale) {
                    self::setLocale($previousLocale);
                }
            }
        } catch (\Throwable) {
            self::$pending = null;
        }
    }

    /** app()->getLocale() that degrades to the config default in a bare
     *  container (unit tests), never throwing. */
    private static function currentLocale(): string
    {
        try {
            return (string) app()->getLocale();
        } catch (\Throwable) {
            return 'en';
        }
    }

    /** app()->setLocale() that ignores a bare container. */
    private static function setLocale(string $locale): void
    {
        try {
            app()->setLocale($locale);
        } catch (\Throwable) {
        }
    }

    /**
     * Render the captured unmerged template for a body core has just merged.
     * The body must equal the merge computed at capture time; otherwise the
     * context is stale or unrelated and the caller must fall back to the
     * legacy escaped paragraph loop. Returns null when the addon is not
     * active, nothing was captured, the body does not match, or rendering
     * fails.
     *
     * @param  array<string, mixed>  $style
     */
    public static function render(string $mergedBody, array $style = []): ?string
    {
        if (! self::active()) {
            return null;
        }
        if (self::$pending === null || self::$pending['merged'] !== $mergedBody) {
            return null;
        }

        try {
            return EmailBlocks::renderTemplate(self::$pending['message'], self::$pending['vars'], $style);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Whether Cloudzy Studio is actually active (not merely autoloadable),
     * so the theme never renders addon behaviour on a deactivated addon.
     */
    public static function active(): bool
    {
        try {
            return class_exists(Theme::class) && Theme::enabled();
        } catch (\Throwable) {
            return false;
        }
    }
}
