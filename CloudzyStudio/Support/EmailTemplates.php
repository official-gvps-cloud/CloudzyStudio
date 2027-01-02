<?php

namespace Modules\Addons\CloudzyStudio\Support;

use App\Models\EmailTemplate;

/**
 * The engine behind the Studio "Emails" screen.
 *
 * Cloudzy Studio does not send mail and never will: PNLCS's own
 * ApplyEmailTemplate listener owns everything that leaves the server. What
 * this engine does is give the operator a Studio-branded window onto the
 * SAME core templates that listener reads:
 *
 *   - the exact rows of core's `email_templates` table (per language), with
 *     the same custom-flag semantics core's ConfigController uses (only a
 *     changed body makes a template the operator's own),
 *   - the same body rendering the Cloudzy `emails/custom` view performs for
 *     a custom body: the EmailBlocks markdown subset (heading, paragraph,
 *     button, divider) rendered with inline styles, escaped end to end —
 *     nothing raw is ever interpolated, which is what makes the preview
 *     safe. The operator's template is parsed FIRST and the merge values are
 *     substituted AFTER, inside the already-parsed blocks (same rule as the
 *     outgoing view: a customer value can never become markup). Legacy
 *     plain-text bodies still split into escaped, nl2br'd paragraphs exactly
 *     as before, so what the preview shows is what a recipient would get,
 *   - the same `{merge_field}` replacement the core EmailTemplateService
 *     performs, filled with sample data, plus the same unresolved-field
 *     question that listener logs before it would keep the built-in wording,
 *   - a brand frame (company name, logo, resolved Studio tokens) around the
 *     preview so the screen matches the site, while a non-custom template's
 *     shipped PNLCS design stays untouched.
 *
 * Pure PHP apart from the type hints: no database access, no mail, no
 * filesystem — everything is testable without booting PNLCS.
 */
final class EmailTemplates
{
    /**
     * The same permission the core Setup → Email Templates screen requires.
     * The Studio route group already requires manage_settings on top of this,
     * so the addon is never a wider door than the core screen.
     */
    public const PERMISSION = 'manage_email_templates';

    /** Editor caps. MAX_MESSAGE is a character guard for the editor; the
     *  authoritative limit is MAX_MESSAGE_BYTES, because core stores bodies
     *  in a MySQL TEXT column capped at 65,535 BYTES — 20,000 four-byte
     *  UTF-8 characters would be 80,000 bytes and overflow it. */
    public const MAX_SUBJECT = 200;
    public const MAX_MESSAGE = 20000;
    public const MAX_MESSAGE_BYTES = 65000;
    public const MAX_COPY_TO = 255;
    public const MAX_FROM_NAME = 100;
    public const MAX_FROM_EMAIL = 190;

    /**
     * The one colour core's `emails/custom` view hardcodes for the company
     * heading. The preview repeats it so the frame is honest about what a
     * recipient sees; a theme overriding emails/custom changes the real mail,
     * not this constant.
     */
    public const BUILTIN_HEADING_COLOR = '#405189';

    /**
     * Every template type the shipped templates use, plus the ones the core
     * edit form offers. Stored types outside this list still render — they
     * are shown as-is and never silently rewritten.
     */
    public const TYPES = [
        'general', 'invoice', 'product', 'service', 'domain', 'support', 'order', 'affiliate',
    ];

    public const TYPE_LABELS = [
        'general' => 'General',
        'invoice' => 'Billing & invoices',
        'product' => 'Products & services',
        'service' => 'Services (legacy type)',
        'domain' => 'Domains',
        'support' => 'Support tickets',
        'order' => 'Orders',
        'affiliate' => 'Affiliates',
    ];

    /** Fields every template may use (EmailTemplateService::varsFor). */
    public const COMMON_FIELDS = [
        'CompanyName' => 'Company name (white-label aware)',
        'client_name' => 'Client name',
        'client_email' => 'Client email',
        'client_area_url' => 'Client area URL',
        'whmcs_url' => 'Client area URL (classic name)',
    ];

    /**
     * Type-specific fields, taken from what the mailables actually carry
     * (core EmailTemplateService::varsFor) and what the shipped seed texts
     * use. Labels are for the merge-field chips, not printed into mail.
     *
     * @var array<string, array<string, string>>
     */
    private const EXTRA_FIELDS = [
        'general' => [
            'reset_url' => 'Password reset link',
            'verify_url' => 'Email verification link',
            'verification_code' => 'Email verification code',
            'code_minutes' => 'Code validity (minutes)',
            'confirmation_code' => 'Sensitive-action confirmation code',
            'previous_email' => 'Previous sign-in address',
            'new_email' => 'New sign-in address',
            'login_time' => 'New sign-in time',
            'login_device' => 'New sign-in device',
            'login_ip' => 'New sign-in IP address',
            'invite_url' => 'First sign-in link',
            'invite_days' => 'Invitation validity (days)',
            'order_num' => 'Order number',
            'withdrawal_date' => 'Withdrawal date',
            'withdrawal_time' => 'Withdrawal time',
        ],
        'invoice' => [
            'invoice_num' => 'Invoice number',
            'invoice_total' => 'Invoice total',
            'invoice_due_date' => 'Invoice due date',
            'invoice_date' => 'Invoice date',
            'credit_note_num' => 'Credit note number',
            'credit_note_total' => 'Credit note total',
            'add_card_url' => 'Add-card link',
            'billing_date' => 'Renewal billing date',
            'cancel_by' => 'Last day to cancel renewals',
            'renewal_list' => 'Renewal list (plain text)',
            'account_name' => 'Account name',
        ],
        'product' => [
            'product_name' => 'Product name',
            'service_product' => 'Service product name',
            'service_domain' => 'Service domain',
            'service_username' => 'Service username',
            'service_password' => 'Service password',
            'suspend_reason' => 'Suspension reason',
            'termination_date' => 'Service termination date',
            'mailbox_list' => 'Mailbox usage list (plain text)',
            'service_end_date' => 'Service expiry date',
            'expiry_reason' => 'Why the service is expiring',
            'ssl_domain' => 'Certificate domain',
            'ssl_status' => 'Certificate order status',
            'days_remaining' => 'Days remaining',
            'days_until_expiry' => 'Days until certificate expiry',
            'days_overdue' => 'Days overdue',
            'app_name' => 'Installed app name',
            'app_url' => 'App access URL',
            'app_details' => 'App connection details (plain text)',
        ],
        'service' => [
            'product_name' => 'Product name',
            'service_product' => 'Service product name',
            'service_domain' => 'Service domain',
            'service_username' => 'Service username',
            'service_password' => 'Service password',
            'suspend_reason' => 'Suspension reason',
            'termination_date' => 'Service termination date',
        ],
        'domain' => [
            'domain' => 'Domain name',
            'domain_name' => 'Domain name (long form)',
            'expiry_date' => 'Expiry date',
            'reg_date' => 'Registration date',
            'expires_on' => 'Domain offer ends on',
            // The envelope "From name" field and this merge field are
            // different things: {from_name} in a template is the account
            // offering a domain move, not the mail envelope sender.
            'from_name' => 'Account offering the domain',
        ],
        'support' => [
            'ticket_id' => 'Ticket ID',
            'ticket_tid' => 'Ticket reference',
            'ticket_subject' => 'Ticket subject',
            'ticket_dept' => 'Ticket department',
            'ticket_message' => 'Ticket message',
            'ticket_reply' => 'Latest ticket reply',
        ],
        'order' => [
            'order_num' => 'Order number',
            'order_total' => 'Order total',
            'withdrawal_date' => 'Withdrawal date',
            'withdrawal_time' => 'Withdrawal time',
        ],
        'affiliate' => [
            'affiliate_link' => 'Referral link',
        ],
    ];

    /** The merge replacement core performs, keys applied longest-first so a
     *  short name ({domain}) can never corrupt a longer one ({domain_name}).
     *  The core service relies on array order for the same guarantee; the
     *  output for the shipped templates is identical. */
    public static function merge(string $text, array $vars): string
    {
        $keys = array_keys($vars);
        usort($keys, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($keys as $key) {
            $text = str_replace('{'.$key.'}', (string) $vars[$key], $text);
        }

        return $text;
    }

    /** Every `{field}` still standing after a merge — the same condition the
     *  core listener checks before it keeps the mailable's own wording. */
    public static function unresolvedFields(string $text): array
    {
        preg_match_all('/\{[A-Za-z_][A-Za-z0-9_]*\}/', $text, $matches);

        return array_values(array_unique($matches[0] ?? []));
    }

    /** Field => label for one template type, common fields first. Unknown
     *  types resolve to the common set only. */
    public static function fieldsFor(string $type): array
    {
        return self::COMMON_FIELDS + (self::EXTRA_FIELDS[$type] ?? []);
    }

    public static function typeLabel(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? ucfirst($type ?: 'general');
    }

    /** A stored type is kept as typed when the list does not know it. */
    public static function sanitizeType(?string $type, string $fallback = 'general'): string
    {
        $type = trim((string) $type);

        return in_array($type, self::TYPES, true) ? $type : (in_array($fallback, self::TYPES, true) ? $fallback : 'general');
    }

    /**
     * The type a save stores. Core keeps whatever string the edit form posts
     * (ConfigController::updateEmailTemplate), so Studio must not silently
     * rewrite a stored type either:
     *
     *   - the stored type survives a save that did not intentionally change
     *     it — that is, when nothing was posted or when the posted value is
     *     the sanitised fallback the editor's select would send for it,
     *   - an explicit pick of a known type applies that pick, even when the
     *     stored type is unknown (that is how an unknown type is retired),
     *   - anything else posted (a hand-crafted unknown value) keeps the
     *     stored type rather than inventing one.
     */
    public static function resolveType(?string $posted, string $storedType): string
    {
        $posted = trim((string) $posted);
        $stored = trim($storedType) !== '' ? trim($storedType) : 'general';

        if (in_array($stored, self::TYPES, true)) {
            // Known stored type: an explicit known pick wins, everything
            // else keeps what is stored.
            return in_array($posted, self::TYPES, true) ? $posted : $stored;
        }

        // Unknown stored type: posted nothing, or exactly the fallback the
        // select shows for it — the save did not touch the type.
        $fallback = self::sanitizeType($stored);
        if ($posted === '' || $posted === $fallback) {
            return $stored;
        }

        // An explicit, different pick: known types apply, unknown ones
        // cannot (never store a type even the catalogue does not know).
        return in_array($posted, self::TYPES, true) ? $posted : $stored;
    }

    /* ── field sanitising (mirrors the core update rules + caps) ─────── */

    /** Subjects are single lines: every control character goes. */
    public static function sanitizeSubject(string $subject): string
    {
        $subject = preg_replace('/\p{Cc}/u', '', $subject) ?? '';

        return mb_substr(trim($subject), 0, self::MAX_SUBJECT);
    }

    /** Bodies keep newlines and tabs; every other control character goes,
     *  end-of-line variants are normalised to \n (the comparison core makes
     *  for the custom flag expects exactly that normal form). The character
     *  cap keeps the editor sane, then the BYTE cap enforces what core's
     *  TEXT column can actually store: truncation walks back to a character
     *  boundary with mb_strcut so no multi-byte character is ever cut in
     *  half and the result never exceeds MAX_MESSAGE_BYTES. */
    public static function sanitizeMessage(string $message): string
    {
        $message = str_replace(["\r\n", "\r"], "\n", $message);
        $message = preg_replace('/[^\P{Cc}\n\t]/u', '', $message) ?? '';
        $message = mb_substr($message, 0, self::MAX_MESSAGE);

        if (strlen($message) > self::MAX_MESSAGE_BYTES) {
            $message = mb_strcut($message, 0, self::MAX_MESSAGE_BYTES, 'UTF-8');
        }

        return $message;
    }

    public static function sanitizeFromName(string $fromName): string
    {
        $fromName = str_replace(["\r\n", "\r", "\n", "\t"], ' ', $fromName);
        $fromName = preg_replace('/\p{Cc}/u', '', $fromName) ?? '';
        $fromName = preg_replace('/\s+/u', ' ', $fromName) ?? '';

        return mb_substr(trim($fromName), 0, self::MAX_FROM_NAME);
    }

    public static function sanitizeFromEmail(string $fromEmail): string
    {
        $fromEmail = preg_replace('/[\r\n\t]/', ' ', $fromEmail);
        $fromEmail = preg_replace('/\p{Cc}/u', '', $fromEmail) ?? '';

        return mb_substr(trim($fromEmail), 0, self::MAX_FROM_EMAIL);
    }

    /**
     * Join the valid addresses with ", " while every WHOLE address fits in
     * MAX_COPY_TO. Adding an address that would overflow rejects the whole
     * list (returns ''): truncating mid-address could store a different,
     * still-valid address (e.g. `victim@company.co` from a longer one).
     */
    public static function sanitizeCopyTo(string $raw): string
    {
        ['valid' => $valid] = self::parseCopyTo($raw);
        $joined = '';
        foreach ($valid as $address) {
            $candidate = $joined === '' ? $address : $joined.', '.$address;
            if (mb_strlen($candidate) > self::MAX_COPY_TO) {
                return '';
            }
            $joined = $candidate;
        }

        return $joined;
    }

    /**
     * The same list rule core validates the copy-to field with (one or more
     * addresses separated by commas or semicolons) — split here so the editor
     * can say WHICH address is wrong, and so tests do not need the DB.
     *
     * @return array{valid: array<int, string>, invalid: array<int, string>}
     */
    public static function parseCopyTo(string $raw): array
    {
        $valid = [];
        $invalid = [];
        foreach (preg_split('/[,;]/', $raw) ?: [] as $address) {
            $address = trim($address);
            if ($address === '') {
                continue;
            }
            if (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
                $valid[] = $address;
            } else {
                $invalid[] = $address;
            }
        }

        return ['valid' => $valid, 'invalid' => $invalid];
    }

    public static function isEmail(string $email): bool
    {
        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /* ── the custom flag, exactly as core decides it ──────────────────── */

    /** The normal form core compares bodies in. */
    public static function normalizeBody(?string $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", (string) $text));
    }

    /**
     * Only a changed body makes the template the operator's own, which is
     * what lets their wording replace the built-in email. A save that only
     * touches subject, envelope or toggles must never flip the flag — this
     * replicates ConfigController::updateEmailTemplate's decision.
     */
    public static function bodyChanged(EmailTemplate $template, ?string $incoming): bool
    {
        if ($incoming === null) {
            return (bool) $template->custom;
        }

        return $template->custom || self::normalizeBody($incoming) !== self::normalizeBody($template->message);
    }

    /* ── sample data for the safe preview ─────────────────────────────── */

    /**
     * One believable sample value per known field. Nothing here is real: the
     * numbers, dates, hosts and credentials are obviously sample data, the
     * client-area link is the install's own URL at runtime (passed in, so
     * tests stay pure) and the password is a placeholder that is not one.
     *
     * @return array<string, string>
     */
    public static function sampleVars(?string $clientAreaUrl = null, ?string $companyName = null): array
    {
        $area = $clientAreaUrl ?? 'https://client.example.test';
        $company = $companyName ?? 'Sample Company';

        return [
            'CompanyName' => $company,
            'client_name' => 'Alex Sample',
            'client_email' => 'alex@example.test',
            'client_area_url' => $area,
            'whmcs_url' => $area,
            'reset_url' => $area.'/password/reset/1a2b3c4d',
            'verify_url' => $area.'/verify?code=1a2b3c4d',
            'verification_code' => '1A2B-3C4D',
            'code_minutes' => '15',
            'confirmation_code' => '9Z8Y-7X6W',
            'previous_email' => 'old-address@example.test',
            'new_email' => 'new-address@example.test',
            'login_time' => '14:32',
            'login_device' => 'Chrome on Windows 11',
            'login_ip' => '203.0.113.10',
            'invite_url' => $area.'/invite/1a2b3c4d',
            'invite_days' => '7',
            'order_num' => '1024',
            'withdrawal_date' => '29 December 2026',
            'withdrawal_time' => '09:15',
            'invoice_num' => '1042',
            'invoice_total' => '129.00',
            'invoice_due_date' => '14 January 2027',
            'invoice_date' => '29 December 2026',
            'credit_note_num' => 'CN-12',
            'credit_note_total' => '129.00',
            'add_card_url' => $area.'/billing/cards/add',
            'billing_date' => '05 January 2027',
            'cancel_by' => '04 January 2027',
            'renewal_list' => "Starter Hosting — renews 14 January 2027\nPro VPS — renews 21 January 2027",
            'account_name' => 'Sample Account',
            'product_name' => 'Pro VPS',
            'service_product' => 'Pro VPS',
            'service_domain' => 'example.test',
            'service_username' => 'sample_user',
            'service_password' => 'sample-only-not-a-real-password',
            'suspend_reason' => 'Sample reason: the invoice is unpaid',
            'termination_date' => '12 January 2027',
            'mailbox_list' => "hello@example.test — 92% of 5 GB used\ninfo@example.test — 81% of 2 GB used",
            'service_end_date' => '12 January 2027',
            'expiry_reason' => 'The service has not been renewed — renew it to keep it running.',
            'ssl_domain' => 'example.test',
            'ssl_status' => 'awaiting configuration',
            'days_remaining' => '14',
            'days_until_expiry' => '14',
            'days_overdue' => '3',
            'app_name' => 'Sample App',
            'app_url' => 'https://app.example.test',
            'app_details' => "URL: https://app.example.test\nUsername: sample_user\nPassword: sample-only-not-a-real-password",
            'domain' => 'example.test',
            'domain_name' => 'example.test',
            'expiry_date' => '29 December 2027',
            'reg_date' => '29 December 2026',
            'expires_on' => '05 January 2027',
            // The domain-offer field, not the envelope sender.
            'from_name' => 'Jordan (another customer account)',
            'ticket_id' => '482',
            'ticket_tid' => 'TZX-482',
            'ticket_subject' => 'Sample question about services',
            'ticket_dept' => 'Technical Support',
            'ticket_message' => 'This is the sample ticket text a preview shows.',
            'ticket_reply' => 'This is the sample reply text a preview shows.',
            'order_total' => '249.00',
            'affiliate_link' => $area.'/?ref=42',
        ];
    }

    /* ── the preview document ─────────────────────────────────────────── */

    /**
     * What the safe preview shows for one template.
     *
     * `$overrides` carries the editor's unsaved draft (`subject`, `message`);
     * every value passes through the same sanitiser a save would use, so a
     * preview can never show (or keep in memory) something a save would
     * refuse. Nothing in this class talks to a mailer.
     *
     * `body_html` is renderCustomFrame(): the company heading followed by
     * the body rendered from the UNMERGED template with its merge vars
     * (EmailBlocks::renderTemplate(): parse the operator's markdown first,
     * substitute after) — the same renderer and the same parse-before-merge
     * rule the Cloudzy `emails/custom` view uses, so preview and outgoing
     * mail share one block engine and one safety rule. Legacy plain text
     * still renders as escaped, nl2br'd blank-line paragraphs. Every dynamic
     * value is escaped BEFORE it lands in the string, so callers may print
     * it unescaped; the unit tests prove the escaping.
     *
     * `$vars` optionally replaces the sample merge data (the preview screen
     * and tests can pass specific values); null uses sampleVars().
     *
     * @param  array<string, mixed>  $overrides
     * @param  array<string, mixed>|null  $vars
     * @return array{name: string, type: string, type_label: string, custom: bool, plaintext: bool, disabled: bool, body_source: string, subject: string, raw_subject: string, body_text: string, body_html: string, unresolved: array<int, string>}
     */
    public static function previewDocument(
        EmailTemplate $template,
        array $overrides = [],
        ?string $clientAreaUrl = null,
        ?string $companyName = null,
        ?string $headingColor = null,
        array $style = [],
        ?array $vars = null
    ): array {
        $draftSubject = array_key_exists('subject', $overrides) && is_scalar($overrides['subject'])
            ? self::sanitizeSubject((string) $overrides['subject'])
            : self::sanitizeSubject((string) $template->subject);
        $hasDraftMessage = array_key_exists('message', $overrides) && is_scalar($overrides['message']);
        $draftMessage = $hasDraftMessage
            ? self::sanitizeMessage((string) $overrides['message'])
            : self::sanitizeMessage((string) $template->message);

        $custom = $overrides === []
            ? (bool) $template->custom
            // A draft whose body differs from the stored one is exactly the
            // state that WOULD become custom on save — preview it that way.
            // The sanitised draft is what a save would store, so the flag
            // must be computed from it, not from the raw input.
            : self::bodyChanged($template, $hasDraftMessage ? $draftMessage : null);

        // The draft's unsaved envelope: a type the form posts (validated
        // against the catalogue, falling back to the stored value the same
        // way a save resolves it) and the two toggles as booleans. Without
        // an override the SAVED state shows — and the stored type is shown
        // as-is even when the catalogue does not know it, exactly what the
        // save keeps (an unknown type is never silently rewritten).
        $type = array_key_exists('type', $overrides) && is_scalar($overrides['type'])
            ? self::resolveType((string) $overrides['type'], (string) $template->type)
            : (trim((string) $template->type) !== '' ? trim((string) $template->type) : 'general');
        $plaintext = array_key_exists('plaintext', $overrides) && is_scalar($overrides['plaintext'])
            ? filter_var($overrides['plaintext'], FILTER_VALIDATE_BOOLEAN)
            : (bool) $template->plaintext;
        $disabled = array_key_exists('disabled', $overrides) && is_scalar($overrides['disabled'])
            ? filter_var($overrides['disabled'], FILTER_VALIDATE_BOOLEAN)
            : (bool) $template->disabled;
        $vars = $vars !== null ? $vars : self::sampleVars($clientAreaUrl, $companyName);

        $subject = self::merge($draftSubject, $vars);
        $body = self::merge($draftMessage, $vars);
        $unresolved = array_values(array_unique(array_merge(
            self::unresolvedFields($subject),
            self::unresolvedFields($body)
        )));

        return [
            'name' => (string) $template->name,
            'type' => $type,
            'type_label' => self::typeLabel($type),
            'custom' => $custom,
            'plaintext' => $plaintext,
            'disabled' => $disabled,
            // 'custom' = the wording the listener would send instead of the
            // built-in design; 'builtin' = the built-in email still goes out
            // and this text is the reference copy.
            'body_source' => $custom ? 'custom' : 'builtin',
            'subject' => $subject,
            'raw_subject' => $draftSubject,
            'body_text' => $body,
            // The UNMERGED sanitized draft + vars, so the block structure is
            // decided by the operator's text only and the merge values stay
            // literal inside their blocks — exactly the outgoing view's rule.
            'body_html' => self::renderCustomFrame($draftMessage, $companyName ?? (string) ($vars['CompanyName'] ?? ''), $headingColor, $style, $vars),
            'unresolved' => $unresolved,
        ];
    }

    /**
     * The inner markup of the Cloudzy `emails/custom` view: the company
     * heading followed by the body rendered by EmailBlocks — the same block
     * engine the theme view calls, so the preview equals the outgoing HTML.
     * Legacy plain text is paragraphs (escape + nl2br, blank-line split),
     * exactly as core's view rendered it; the preview prints this inside the
     * Studio brand frame.
     *
     * Parse-before-merge: when `$vars` is given (the preview's own path) the
     * body is the UNMERGED operator template and is rendered with
     * EmailBlocks::renderTemplate() — operator markdown parsed first, merge
     * fields substituted after inside the parsed blocks. When `$vars` is null
     * the body is treated as operator text with no substitution
     * (EmailBlocks::render()). Never merge first and parse after: a customer
     * value containing `[label](url)` would become a real link.
     *
     * `$style` accepts the same keys EmailBlocks::render() understands
     * (`heading`, `text`, `line`, `font`; `primary` and `heading` default to
     * `$headingColor`). The emails screen passes the Cloudzy theme frame's
     * resolved tokens so the preview body is byte-identical to the body the
     * theme's `emails/custom` view renders for outgoing mail.
     *
     * @param  array<string, mixed>  $style
     * @param  array<string, mixed>|null  $vars
     */
    public static function renderCustomFrame(string $body, string $companyName, ?string $headingColor = null, array $style = [], ?array $vars = null): string
    {
        $color = Palette::normalize((string) $headingColor) ?? self::BUILTIN_HEADING_COLOR;
        $heading = '<h2 style="color:'.$color.';">'
            .self::escape($companyName).'</h2>';

        $style = array_merge(EmailBlocks::STYLE_DEFAULTS, ['primary' => $color, 'heading' => $color], $style);

        $bodyHtml = $vars !== null
            ? EmailBlocks::renderTemplate($body, $vars, $style)
            : EmailBlocks::render($body, $style);

        return $heading.$bodyHtml;
    }

    /**
     * Laravel's e(): ENT_QUOTES | ENT_SUBSTITUTE, UTF-8, double encoding on.
     */
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true);
    }
}
