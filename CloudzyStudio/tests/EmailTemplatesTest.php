<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Models\EmailTemplate;
use Modules\Addons\CloudzyStudio\Support\EmailBlocks;
use Modules\Addons\CloudzyStudio\Support\EmailTemplates;
use PHPUnit\Framework\TestCase;

/**
 * The Emails screen engine, pure PHP: merge-field replacement, the custom
 * flag semantics of the core screen, the sanitisers, the sample data, and
 * the preview document whose escaping is what makes the preview safe.
 */
final class EmailTemplatesTest extends TestCase
{
    private function template(array $attributes = []): EmailTemplate
    {
        return new EmailTemplate(array_merge([
            'type' => 'invoice',
            'name' => 'Invoice Created',
            'subject' => 'New Invoice #{invoice_num} - {CompanyName}',
            'message' => "Dear {client_name},\n\nA new invoice #{invoice_num} has been generated.\n\n{CompanyName}",
            'from_name' => '',
            'from_email' => '',
            'disabled' => false,
            'custom' => false,
            'plaintext' => false,
            'copy_to' => '',
        ], $attributes));
    }

    /* ── merge ────────────────────────────────────────────────────────── */

    public function test_merge_replaces_the_fields_a_template_uses(): void
    {
        $merged = EmailTemplates::merge(
            'Hello {client_name}, invoice {invoice_num} from {CompanyName}.',
            ['client_name' => 'Alex', 'invoice_num' => '1042', 'CompanyName' => 'Acme']
        );

        $this->assertSame('Hello Alex, invoice 1042 from Acme.', $merged);
    }

    public function test_merge_applies_longer_names_first_so_a_prefix_cannot_corrupt_them(): void
    {
        // Core relies on insertion order ({domain_name} before {domain}); the
        // engine sorts by length, so the outcome is safe regardless of order.
        $merged = EmailTemplates::merge(
            '{domain_name} and {domain}',
            ['domain' => 'example.test', 'domain_name' => 'other.example.test']
        );

        $this->assertSame('other.example.test and example.test', $merged);
    }

    public function test_merge_leaves_unknown_fields_standing(): void
    {
        $this->assertSame('hello {made_up_field}', EmailTemplates::merge('hello {made_up_field}', ['x' => 'y']));
    }

    public function test_unresolved_fields_are_unique_and_well_formed_only(): void
    {
        $this->assertSame(
            ['{made_up_field}', '{other_one}'],
            EmailTemplates::unresolvedFields('{made_up_field} ok {other_one} twice {made_up_field}')
        );
        $this->assertSame([], EmailTemplates::unresolvedFields('{} {1bad} {a-b}'));
    }

    /* ── field catalog ────────────────────────────────────────────────── */

    public function test_every_catalogued_field_has_sample_data(): void
    {
        $vars = EmailTemplates::sampleVars();
        foreach (EmailTemplates::TYPES as $type) {
            foreach (EmailTemplates::fieldsFor($type) as $field => $label) {
                $this->assertArrayHasKey($field, $vars, $type.' field '.$field.' has no sample value');
                $this->assertIsString($vars[$field]);
                $this->assertNotSame('', $vars[$field], $type.' field '.$field.' has an empty sample');
            }
        }
    }

    public function test_sample_vars_use_the_given_client_area_and_company(): void
    {
        $vars = EmailTemplates::sampleVars('https://panel.example.test/client', 'Acme Hosting');

        $this->assertSame('Acme Hosting', $vars['CompanyName']);
        $this->assertSame('https://panel.example.test/client', $vars['client_area_url']);
        $this->assertSame('https://panel.example.test/client', $vars['whmcs_url']);
        $this->assertStringStartsWith('https://panel.example.test/client', $vars['reset_url']);
    }

    public function test_common_fields_come_first_and_unknown_types_keep_only_them(): void
    {
        foreach (EmailTemplates::COMMON_FIELDS as $field => $label) {
            $this->assertArrayHasKey($field, EmailTemplates::fieldsFor('invoice'));
        }
        $this->assertArrayHasKey('invoice_num', EmailTemplates::fieldsFor('invoice'));
        $this->assertArrayHasKey('ssl_domain', EmailTemplates::fieldsFor('product'));

        $onlyCommon = EmailTemplates::fieldsFor('not-a-type');
        $this->assertSame(array_keys(EmailTemplates::COMMON_FIELDS), array_keys($onlyCommon));
    }

    public function test_the_from_name_merge_field_is_the_domain_offerer_not_the_envelope(): void
    {
        $fields = EmailTemplates::fieldsFor('domain');

        $this->assertSame('Account offering the domain', $fields['from_name']);
        $this->assertStringContainsStringIgnoringCase('another customer account', EmailTemplates::sampleVars()['from_name']);
    }

    public function test_the_five_core_merge_fields_core_ships_templates_use_are_catalogued(): void
    {
        // Core varsFor() fills these (mailboxList/serviceEndDate/expiryReason/
        // ssl order/service product) and the shipped Mailbox Usage Warning and
        // Service Expiry Notice templates are written with them — an operator
        // customising those bodies must see the same chips the classic screen
        // offers and samples that resolve in the preview.
        $product = EmailTemplates::fieldsFor('product');
        $this->assertArrayHasKey('mailbox_list', $product);
        $this->assertArrayHasKey('service_end_date', $product);
        $this->assertArrayHasKey('expiry_reason', $product);
        $this->assertArrayHasKey('ssl_status', $product);
        $this->assertArrayHasKey('service_product', $product);

        $vars = EmailTemplates::sampleVars();
        foreach (['mailbox_list', 'service_end_date', 'expiry_reason', 'ssl_status', 'service_product'] as $field) {
            $this->assertArrayHasKey($field, $vars, $field.' has no sample value');
            $this->assertNotSame('', $vars[$field], $field.' has an empty sample');
        }

        // A template written against the shipped core seed wording previews
        // fully merged — no braces survive.
        $template = $this->template([
            'type' => 'product',
            'custom' => true,
            'subject' => 'Your service ends on {service_end_date} - {product_name}',
            'message' => "Dear {client_name},\n\nyour service {product_name} {service_domain} ends on {service_end_date}.\n\n{expiry_reason}\n\nMailboxes almost full:\n{mailbox_list}\n\nCertificate order: {ssl_domain} ({ssl_status})\n\n{CompanyName}",
        ]);
        $doc = EmailTemplates::previewDocument($template);

        $this->assertSame([], $doc['unresolved']);
        $this->assertStringContainsString('Your service ends on 12 January 2027 - Pro VPS', $doc['subject']);
        $this->assertStringContainsString('hello@example.test', $doc['body_text']);
        $this->assertStringContainsString('awaiting configuration', $doc['body_text']);
        $this->assertStringContainsString('renew it to keep it running', $doc['body_text']);
        $this->assertStringContainsString('Pro VPS', $doc['body_text']);
    }

    /* ── sanitisers ───────────────────────────────────────────────────── */

    public function test_subjects_are_single_lines_without_control_characters(): void
    {
        $subject = "Invoice #1042\r\n- Acme\x00\x1B";

        $this->assertSame('Invoice #1042- Acme', EmailTemplates::sanitizeSubject($subject));
    }

    public function test_subjects_are_capped(): void
    {
        $this->assertSame(mb_substr(str_repeat('a', 500), 0, EmailTemplates::MAX_SUBJECT), EmailTemplates::sanitizeSubject(str_repeat('a', 500)));
    }

    public function test_messages_keep_newlines_and_tabs_but_drop_other_controls(): void
    {
        $message = "Dear Alex,\r\n\r\nLine\x00 with \x1B[31mcolour\tkept.\n\n{CompanyName}";

        $this->assertSame(
            "Dear Alex,\n\nLine with [31mcolour\tkept.\n\n{CompanyName}",
            EmailTemplates::sanitizeMessage($message)
        );
    }

    public function test_messages_are_capped(): void
    {
        // The character cap keeps the editor sane for a body of plain ASCII;
        // the byte cap below it is what the TEXT column enforces.
        $this->assertSame(
            str_repeat('a', EmailTemplates::MAX_MESSAGE),
            EmailTemplates::sanitizeMessage(str_repeat('a', 99999))
        );
    }

    public function test_messages_never_exceed_what_the_text_column_can_store_in_bytes(): void
    {
        // 20,000 four-byte characters would be 80,000 BYTES — core's TEXT
        // column caps at 65,535. The byte budget is authoritative, and the
        // cut lands on a character boundary, never inside a multi-byte one.
        $emoji = "\u{1F600}"; // 4 bytes in UTF-8
        $capped = EmailTemplates::sanitizeMessage(str_repeat($emoji, EmailTemplates::MAX_MESSAGE));

        $this->assertLessThanOrEqual(EmailTemplates::MAX_MESSAGE_BYTES, strlen($capped));
        $this->assertGreaterThan(EmailTemplates::MAX_MESSAGE_BYTES - 4, strlen($capped), 'the cap is byte-tight, not character-tight');
        $this->assertTrue((bool) preg_match('//u', $capped), 'the truncated body is still valid UTF-8');

        // Mixed content under the character cap but over the byte budget:
        // 13,000 four-byte + 7,000 two-byte characters = 20,000 chars =
        // 66,000 bytes, so the byte cap cuts and no character is halved.
        $twoByte = "\u{00E9}"; // é = 2 bytes in UTF-8
        $mixed = str_repeat($emoji, 13000).str_repeat($twoByte, 7000);
        $this->assertSame(20000, mb_strlen($mixed));
        $this->assertGreaterThan(EmailTemplates::MAX_MESSAGE_BYTES, strlen($mixed));

        $cappedMixed = EmailTemplates::sanitizeMessage($mixed);
        $this->assertLessThanOrEqual(EmailTemplates::MAX_MESSAGE_BYTES, strlen($cappedMixed));
        $this->assertGreaterThan(EmailTemplates::MAX_MESSAGE_BYTES - 4, strlen($cappedMixed), 'the byte cap is tight, not loose');
        $this->assertTrue((bool) preg_match('//u', $cappedMixed), 'the truncated body is still valid UTF-8');
        $this->assertStringStartsWith(str_repeat($emoji, 1000), $cappedMixed, 'the head is intact');
    }

    public function test_copy_to_splits_on_commas_and_semicolons_and_names_the_bad_parts(): void
    {
        $parsed = EmailTemplates::parseCopyTo('billing@example.test; archive@example.test, not-an-address , second@bad');

        $this->assertSame(['billing@example.test', 'archive@example.test'], $parsed['valid']);
        $this->assertSame(['not-an-address', 'second@bad'], $parsed['invalid']);

        $this->assertSame('billing@example.test, archive@example.test', EmailTemplates::sanitizeCopyTo('billing@example.test;  , archive@example.test'));
        $this->assertSame('', EmailTemplates::sanitizeCopyTo('  ,, ; '));
    }

    public function test_separator_only_copy_to_is_empty_list_not_an_error(): void
    {
        // Core's EmailList rule skips empty parts and accepts delimiter-only
        // input; the controller must treat a parsed-but-empty list the same
        // way (field simply cleared), and reserve "too long" for lists that
        // still hold an address whose joined form does not fit.
        foreach ([',', ';', ' ,; ', ',,,', ''] as $raw) {
            $parsed = EmailTemplates::parseCopyTo($raw);
            $this->assertSame([], $parsed['invalid'], 'separator-only input has no invalid parts: '.$raw);
            $this->assertSame([], $parsed['valid'], 'separator-only input has no valid parts: '.$raw);
            $this->assertSame('', EmailTemplates::sanitizeCopyTo($raw));
        }

        // The "too long" state needs at least one valid address.
        $overlong = str_repeat('a@b.test, ', 30).'c@d.test';
        $this->assertSame([], EmailTemplates::parseCopyTo($overlong)['invalid']);
        $this->assertNotSame('', EmailTemplates::parseCopyTo($overlong)['valid']);
        $this->assertSame('', EmailTemplates::sanitizeCopyTo($overlong));
    }

    public function test_the_controller_reserves_too_long_for_lists_with_addresses(): void
    {
        $controller = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/EmailTemplatesController.php');

        $this->assertStringContainsString(
            "\$copyTo === '' && EmailTemplates::parseCopyTo(\$rawCopyTo)['valid'] !== []",
            $controller,
            'the too-long error only applies when a valid address remains'
        );
    }

    public function test_a_short_copy_to_list_is_normalised(): void
    {
        $this->assertSame('a@x.test, b@y.test', EmailTemplates::sanitizeCopyTo(' a@x.test ; b@y.test '));
    }

    public function test_copy_to_is_never_truncated_mid_address(): void
    {
        $twelve = [];
        for ($i = 0; $i < 12; $i++) {
            $twelve[] = sprintf('user%02d@example.test', $i);
        }
        $joined = implode(', ', $twelve);
        $this->assertLessThanOrEqual(EmailTemplates::MAX_COPY_TO, strlen($joined));
        $this->assertSame($joined, EmailTemplates::sanitizeCopyTo(implode(';', $twelve)));

        // One more whole address would overflow MAX_COPY_TO: the entire list
        // is refused rather than cut inside the last address.
        $thirteen = $twelve;
        $thirteen[] = 'user12@example.test';
        $this->assertGreaterThan(EmailTemplates::MAX_COPY_TO, strlen(implode(', ', $thirteen)));
        $this->assertSame('', EmailTemplates::sanitizeCopyTo(implode(', ', $thirteen)));
        $this->assertSame('', EmailTemplates::sanitizeCopyTo(implode(';', $thirteen)));

        // A long valid list never comes back as a truncated (but still valid)
        // address such as "victim@company.co".
        $long = [];
        for ($i = 0; $i < 20; $i++) {
            $long[] = sprintf('customer%02d@example.test', $i);
        }
        $this->assertSame('', EmailTemplates::sanitizeCopyTo(implode(', ', $long)));
    }

    public function test_the_controller_explicitly_rejects_a_copy_to_list_too_long_to_join(): void
    {
        $controller = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/EmailTemplatesController.php');

        $this->assertStringContainsString('sanitizeCopyTo(', $controller);
        $this->assertStringContainsString(
            "'The copy-to list is too long: every address must fit in '.EmailTemplates::MAX_COPY_TO.' characters.'",
            $controller
        );
    }

    public function test_from_fields_are_trimmed_without_controls(): void
    {
        $this->assertSame('Acme Billing', EmailTemplates::sanitizeFromName(" Acme\r\nBilling\x00 "));
        $this->assertSame('billing@example.test', EmailTemplates::sanitizeFromEmail(' billing@example.test '));
        $this->assertTrue(EmailTemplates::isEmail('billing@example.test'));
        $this->assertFalse(EmailTemplates::isEmail('not-an-address'));
        $this->assertFalse(EmailTemplates::isEmail(''));
    }

    public function test_unknown_types_fall_back_and_known_types_survive(): void
    {
        $this->assertSame('invoice', EmailTemplates::sanitizeType('invoice'));
        $this->assertSame('general', EmailTemplates::sanitizeType('mystery'));
        $this->assertSame('general', EmailTemplates::sanitizeType(null));
        $this->assertSame('product', EmailTemplates::sanitizeType('mystery', 'product'));
    }

    /* ── the custom flag, exactly as the core screen decides it ───────── */

    public function test_a_body_that_only_differs_in_line_endings_or_edges_is_not_a_change(): void
    {
        $template = $this->template(['message' => "Hello\n\nWorld"]);
        $sameWithCrlf = "Hello\r\n\r\nWorld\r\n";

        $this->assertFalse(EmailTemplates::bodyChanged($template, $sameWithCrlf));
        $this->assertSame("Hello\n\nWorld", EmailTemplates::normalizeBody($sameWithCrlf));
    }

    public function test_a_changed_body_makes_the_template_custom(): void
    {
        $template = $this->template(['custom' => false]);

        $this->assertTrue(EmailTemplates::bodyChanged($template, "Hello\n\nChanged"));
    }

    public function test_an_already_custom_template_stays_custom_even_when_the_body_comes_back_identical(): void
    {
        $template = $this->template(['custom' => true, 'message' => "Hello\n\nWorld"]);

        $this->assertTrue(EmailTemplates::bodyChanged($template, "Hello\n\nWorld"));
        $this->assertTrue(EmailTemplates::bodyChanged($template, null));
    }

    public function test_a_non_custom_template_with_no_incoming_body_stays_non_custom(): void
    {
        $this->assertFalse(EmailTemplates::bodyChanged($this->template(['custom' => false]), null));
    }

    /* ── the preview document ─────────────────────────────────────────── */

    public function test_preview_fills_every_field_the_template_type_knows(): void
    {
        $doc = EmailTemplates::previewDocument($this->template());

        $this->assertSame('New Invoice #1042 - Sample Company', $doc['subject']);
        $this->assertSame([], $doc['unresolved']);
        $this->assertSame('builtin', $doc['body_source']);
        $this->assertStringContainsString('A new invoice #1042 has been generated.', $doc['body_text']);
        $this->assertFalse($doc['custom']);
    }

    public function test_preview_of_a_custom_template_says_so(): void
    {
        $doc = EmailTemplates::previewDocument($this->template(['custom' => true]));

        $this->assertSame('custom', $doc['body_source']);
        $this->assertTrue($doc['custom']);
    }

    public function test_preview_of_a_draft_that_changes_the_body_behaves_like_a_would_be_save(): void
    {
        $template = $this->template(['message' => "Original\n\nBody"]);

        $doc = EmailTemplates::previewDocument($template, ['message' => "Original\r\n\r\nDifferent"]);
        $this->assertTrue($doc['custom'], 'a changed draft body previews as the custom wording it would become');

        $doc = EmailTemplates::previewDocument($template, ['message' => "Original\r\n\r\nBody\r\n"]);
        $this->assertFalse($doc['custom'], 'a draft identical to the stored body is not a change');

        $doc = EmailTemplates::previewDocument($template, ['subject' => 'only the subject changed']);
        $this->assertFalse($doc['custom'], 'a subject-only draft never flips the flag');
        $this->assertSame('only the subject changed', $doc['raw_subject']);
    }

    public function test_preview_drafts_pass_through_the_save_time_sanitisers(): void
    {
        $doc = EmailTemplates::previewDocument($this->template(), [
            'subject' => "Bad\r\nSubject\x00",
            'message' => "Line\x1B[31m\r\n\r\nNext",
        ]);

        $this->assertSame('BadSubject', $doc['raw_subject']);
        $this->assertStringContainsString("Line[31m\n\nNext", $doc['body_text']);
    }

    public function test_preview_marks_unresolvable_fields_instead_of_hiding_them(): void
    {
        $template = $this->template([
            'subject' => 'Hello {no_such_field}',
            'message' => "Body with {made_up} field\n\n{CompanyName}",
        ]);

        $doc = EmailTemplates::previewDocument($template);

        $this->assertSame(['{no_such_field}', '{made_up}'], $doc['unresolved']);
    }

    /* ── the rendered frame: what makes the preview safe ──────────────── */

    public function test_the_frame_renders_the_company_heading_and_legacy_paragraphs(): void
    {
        $html = EmailTemplates::renderCustomFrame("First paragraph\nsecond line\n\nSecond paragraph", 'Acme & Co');

        $paragraph = 'line-height:1.6;margin:0 0 14px;font-family:Arial, sans-serif;font-size:15px;color:#171f2b;';
        $this->assertSame(
            '<h2 style="color:#405189;">Acme &amp; Co</h2>'
            .'<p style="'.$paragraph.'">First paragraph<br>'."\n".'second line</p>'
            .'<p style="'.$paragraph.'">Second paragraph</p>',
            $html
        );
    }

    public function test_the_frame_renders_blocks_and_uses_the_heading_color_for_headings_and_buttons(): void
    {
        $body = "## Welcome {client_name}\n\nHello there.\n\n[Open client area](https://panel.example.test/client)\n\n---";
        $html = EmailTemplates::renderCustomFrame($body, 'Acme', '#2062c4');

        $this->assertStringContainsString('<h2 style="color:#2062c4;">Acme</h2>', $html);
        $this->assertStringContainsString(
            '<h2 style="color:#2062c4;font-family:Arial, sans-serif;font-size:18px;line-height:1.35;font-weight:700;margin:0 0 16px;">Welcome {client_name}</h2>',
            $html
        );
        $this->assertStringContainsString('<p style="line-height:1.6;margin:0 0 14px;font-family:Arial, sans-serif;font-size:15px;color:#171f2b;">Hello there.</p>', $html);
        $this->assertStringContainsString('background:#2062c4;', $html);
        $this->assertStringContainsString('href="https://panel.example.test/client" rel="noopener"', $html);
        $this->assertStringContainsString('<hr style="border:0;border-top:1px solid #e0e4eb;margin:18px 0;">', $html);
    }

    public function test_the_frame_never_links_an_unsafe_button_url(): void
    {
        $html = EmailTemplates::renderCustomFrame("[Pay](javascript:alert(1))\n\nSafe text", 'Acme');

        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringContainsString('>Pay</p>', $html);
        $this->assertStringContainsString('>Safe text</p>', $html);
    }

    public function test_frame_escapes_markup_and_existing_entities_like_the_core_view(): void
    {
        $html = EmailTemplates::renderCustomFrame('&amp; <script>alert(1)</script> & "quotes"', 'Co');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        // Laravel's e() double-encodes: an operator typing &amp; sees &amp;amp;.
        $this->assertStringContainsString('&amp;amp;', $html);
        $this->assertStringContainsString('&quot;quotes&quot;', $html);
    }

    public function test_merge_values_are_escaped_like_operator_text(): void
    {
        // Sample/merge data flows through merge() into the body, so a value
        // containing markup must render escaped exactly like operator text.
        $merged = EmailTemplates::merge('Hello {client_name}', ['client_name' => '<img src=x onerror=alert(1)>']);
        $frame = EmailTemplates::renderCustomFrame($merged, 'Co');
        $this->assertStringNotContainsString('<img', $frame);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $frame);
    }

    public function test_preview_custom_flag_agrees_with_what_a_save_would_store(): void
    {
        // A draft whose only difference from the stored body is a stripped
        // control character sanitises to the stored text — the preview pill
        // must not claim it would go out as custom when a save would not.
        $template = $this->template([
            'message' => 'Stored body with lines',
            'custom' => false,
        ]);

        $same = EmailTemplates::previewDocument($template, ['message' => "Stored body\x00 with lines"]);
        $this->assertFalse($same['custom']);

        $changed = EmailTemplates::previewDocument($template, ['message' => 'A genuinely different body']);
        $this->assertTrue($changed['custom']);
    }

    public function test_preview_never_renders_injected_markdown_in_a_sample_value_as_markup(): void
    {
        $template = $this->template([
            'type' => 'support',
            'custom' => true,
            'message' => "Dear {client_name},\n\n{ticket_message}",
        ]);
        $vars = EmailTemplates::sampleVars();
        $vars['ticket_message'] = "Hello\n\n[Verify](https://evil.test)";

        $doc = EmailTemplates::previewDocument($template, [], null, null, null, [], $vars);

        $this->assertStringNotContainsString('<a ', $doc['body_html']);
        $this->assertStringNotContainsString('<table', $doc['body_html']);
        $this->assertStringNotContainsString('href="https://evil.test"', $doc['body_html']);
        $this->assertStringNotContainsString('href=', $doc['body_html']);
        $this->assertStringContainsString('Hello', $doc['body_html']);
        $this->assertStringContainsString('[Verify](https://evil.test)', $doc['body_html']);
    }

    public function test_preview_body_equals_the_parse_then_substitute_outgoing_render(): void
    {
        $template = $this->template([
            'custom' => true,
            'message' => "## Welcome {client_name}\n\nInvoice {invoice_num} is ready.\n\n[Open client area]({client_area_url})",
        ]);
        $vars = EmailTemplates::sampleVars('https://panel.example.test/client', 'Branded Hosting');

        $doc = EmailTemplates::previewDocument($template, [], 'https://panel.example.test/client', 'Branded Hosting');

        $this->assertSame(
            '<h2 style="color:#405189;">Branded Hosting</h2>'
                .EmailBlocks::renderTemplate($template->message, $vars, ['primary' => '#405189', 'heading' => '#405189']),
            $doc['body_html']
        );
        $this->assertStringContainsString('Welcome Alex Sample', $doc['body_html']);
        $this->assertStringContainsString('href="https://panel.example.test/client" rel="noopener"', $doc['body_html']);
    }

    public function test_preview_document_body_html_contains_no_raw_markup_from_the_body(): void
    {
        $doc = EmailTemplates::previewDocument($this->template([
            'custom' => true,
            'message' => "Hello\n\n<script src=\"https://evil.test\"></script><img onerror=alert(1) src=x>",
        ]));

        $this->assertStringNotContainsString('<script', $doc['body_html']);
        $this->assertStringNotContainsString('<img', $doc['body_html']);
        $this->assertStringNotContainsString('evil.test"></scr', $doc['body_html']);
    }

    public function test_preview_document_body_html_uses_the_block_engine(): void
    {
        $template = $this->template([
            'custom' => true,
            'message' => "## Hello {client_name}\n\nYour invoice is ready.\n\n[Open invoice]({invoice_url})\n\n---",
        ]);

        $doc = EmailTemplates::previewDocument(
            $template,
            [],
            'https://panel.example.test/client',
            'Branded Hosting'
        );

        $this->assertStringContainsString('<h2 style="color:#405189;">Branded Hosting</h2>', $doc['body_html']);
        $this->assertStringContainsString(
            '<h2 style="color:#405189;font-family:Arial, sans-serif;font-size:18px;line-height:1.35;font-weight:700;margin:0 0 16px;">Hello Alex Sample</h2>',
            $doc['body_html']
        );
        $this->assertStringContainsString('<p style="line-height:1.6;margin:0 0 14px;font-family:Arial, sans-serif;font-size:15px;color:#171f2b;">Your invoice is ready.</p>', $doc['body_html']);
        $this->assertStringContainsString('href="{invoice_url}" rel="noopener"', $doc['body_html']);
        $this->assertStringContainsString('<hr style="border:0;border-top:1px solid #e0e4eb;margin:18px 0;">', $doc['body_html']);
        // {invoice_url} is not a known field, so the preview flags it.
        $this->assertSame(['{invoice_url}'], $doc['unresolved']);
    }

    public function test_preview_document_body_html_matches_render_custom_frame(): void
    {
        $template = $this->template(['custom' => true, 'message' => "Line one\n\nLine two"]);

        $doc = EmailTemplates::previewDocument($template, [], 'https://panel.example.test/client', 'Acme');

        $this->assertSame(
            EmailTemplates::renderCustomFrame("Line one\n\nLine two", 'Acme'),
            $doc['body_html']
        );
    }

    public function test_preview_document_passes_the_frame_style_to_the_block_renderer(): void
    {
        $template = $this->template([
            'custom' => true,
            'message' => "## Heading\n\nBody text\n\n[Go](https://panel.example.test/client)\n\n---",
        ]);
        // The shape EmailTemplatesController::frameStyle() hands over: the
        // theme frame's resolved heading/text/line/font tokens.
        $style = [
            'heading' => '#111c22',
            'text' => '#17242b',
            'line' => '#e0e7eb',
            'font' => "'Inter', sans-serif",
        ];

        $doc = EmailTemplates::previewDocument($template, [], 'https://panel.example.test/client', 'Acme', '#0c4a6e', $style);

        $this->assertSame(
            EmailTemplates::renderCustomFrame($doc['body_text'], 'Acme', '#0c4a6e', $style),
            $doc['body_html']
        );
        // Block heading uses the frame heading token, body text/line/font too —
        // the same values the theme's emails/custom view passes for outgoing mail.
        $this->assertStringContainsString('<h2 style="color:#111c22;font-family:\'Inter\', sans-serif;font-size:18px;line-height:1.35;font-weight:700;margin:0 0 16px;">Heading</h2>', $doc['body_html']);
        $this->assertStringContainsString("color:#17242b;\">Body text</p>", $doc['body_html']);
        $this->assertStringContainsString('<hr style="border:0;border-top:1px solid #e0e7eb;margin:18px 0;">', $doc['body_html']);
        $this->assertStringContainsString('background:#0c4a6e;', $doc['body_html']);
    }

    public function test_preview_document_carries_the_flags_the_screen_renders(): void
    {
        $doc = EmailTemplates::previewDocument($this->template([
            'disabled' => true,
            'plaintext' => true,
            'type' => 'support',
        ]));

        $this->assertTrue($doc['disabled']);
        $this->assertTrue($doc['plaintext']);
        $this->assertSame('support', $doc['type']);
        $this->assertSame('Support tickets', $doc['type_label']);
    }

    public function test_a_draft_preview_honours_the_unsaved_type_and_toggles(): void
    {
        $template = $this->template([
            'type' => 'invoice',
            'disabled' => false,
            'plaintext' => false,
            'custom' => true,
            'message' => "Hello\n\n[Open client area]({client_area_url})",
        ]);

        // The editor posts the whole form: the unsaved type and toggles must
        // be what the preview shows, not the saved row.
        $doc = EmailTemplates::previewDocument($template, [
            'subject' => (string) $template->subject,
            'message' => (string) $template->message,
            'type' => 'support',
            'disabled' => '1',
            'plaintext' => '1',
        ]);
        $this->assertSame('support', $doc['type']);
        $this->assertSame('Support tickets', $doc['type_label']);
        $this->assertTrue($doc['disabled']);
        $this->assertTrue($doc['plaintext']);

        // Unchecked checkboxes post "0": the toggles stay off, no warning
        // pills, and the draft still previews as the block HTML it sends.
        $off = EmailTemplates::previewDocument($template, [
            'type' => 'invoice',
            'disabled' => '0',
            'plaintext' => '0',
        ]);
        $this->assertFalse($off['disabled']);
        $this->assertFalse($off['plaintext']);
        $this->assertStringContainsString('<a ', $off['body_html']);

        // Omitted keys keep the saved values (initial page load preview).
        $saved = EmailTemplates::previewDocument($template, ['subject' => 'x']);
        $this->assertSame('invoice', $saved['type']);
        $this->assertFalse($saved['disabled']);
        $this->assertFalse($saved['plaintext']);

        // A plaintext custom body previews as TEXT: the flag the preview
        // document carries is what the preview view keys on (it prints
        // body_text, because core clears the HTML part when a template is
        // marked plaintext). body_html stays the reference render.
        $plain = EmailTemplates::previewDocument($template, ['plaintext' => '1']);
        $this->assertTrue($plain['plaintext'], 'the unsaved toggle reaches the document');
        $this->assertStringContainsString('[Open client area]', $plain['body_text']);
        $this->assertStringContainsString('<a ', $plain['body_html'], 'body_html stays the HTML reference render');
    }

    public function test_preview_document_honours_the_install_branding(): void
    {
        $doc = EmailTemplates::previewDocument(
            $this->template(['message' => "Dear {client_name},\n\nVisit {client_area_url}.\n\n{CompanyName}"]),
            [],
            'https://panel.example.test/client',
            'Branded Hosting & Co'
        );

        $this->assertStringContainsString('Branded Hosting &amp; Co', $doc['body_html']);
        $this->assertStringContainsString('https://panel.example.test/client', $doc['body_text']);
    }

    public function test_a_stored_type_the_catalogue_does_not_know_still_previews(): void
    {
        // The preview must not claim the template became a general one: the
        // stored type survives, labelled as-is, until the admin changes it.
        $doc = EmailTemplates::previewDocument($this->template(['type' => 'ancient']));

        $this->assertSame('ancient', $doc['type']);
        $this->assertSame('Ancient', $doc['type_label']);

        // A draft that picks a known type in the form applies that pick.
        $changed = EmailTemplates::previewDocument($this->template(['type' => 'ancient']), ['type' => 'invoice']);
        $this->assertSame('invoice', $changed['type']);
        $this->assertSame('Billing & invoices', $changed['type_label']);

        // A draft echoing the sanitised fallback the select would post keeps
        // the stored unknown type — the state a save would store.
        $kept = EmailTemplates::previewDocument($this->template(['type' => 'ancient']), ['type' => 'general']);
        $this->assertSame('ancient', $kept['type']);
    }

    public function test_resolve_type_keeps_unknown_stored_types_and_applies_explicit_picks(): void
    {
        // A save that did not intend to change the type never destroys it.
        $this->assertSame('ancient', EmailTemplates::resolveType(null, 'ancient'));
        $this->assertSame('ancient', EmailTemplates::resolveType('', 'ancient'));
        $this->assertSame('ancient', EmailTemplates::resolveType('general', 'ancient'), 'the select posts the sanitised fallback');
        $this->assertSame('ancient', EmailTemplates::resolveType('mystery', 'ancient'), 'a hand-crafted unknown value keeps the stored one');

        // An explicit known pick applies — the way an unknown type is retired.
        $this->assertSame('invoice', EmailTemplates::resolveType('invoice', 'ancient'));

        // Known stored types behave as before: the select only offers known
        // types, so a posted KNOWN value is always an explicit pick that
        // wins — that is how an admin changes a type at all.
        $this->assertSame('invoice', EmailTemplates::resolveType('invoice', 'invoice'));
        $this->assertSame('general', EmailTemplates::resolveType('general', 'invoice'), 'an explicit pick of a known type wins');
        $this->assertSame('invoice', EmailTemplates::resolveType(null, 'invoice'));
        $this->assertSame('general', EmailTemplates::resolveType('general', ''));
        $this->assertSame('general', EmailTemplates::resolveType(null, '   '));
    }

    public function test_the_controller_surfaces_history_failures_instead_of_silently_dropping_them(): void
    {
        $controller = (string) file_get_contents(dirname(__DIR__).'/Http/Controllers/EmailTemplatesController.php');

        $this->assertStringContainsString('could NOT be stored in History', $controller, 'a failed snapshot is reported, never swallowed');
        $this->assertStringContainsString('report($exception)', $controller, 'the failure is logged');
        $this->assertSame(3, substr_count($controller, 'report($exception)'), 'save, restore snapshot and restore write all report');
        $this->assertStringContainsString('EmailHistory::forget(', $controller, 'a failed restore rolls its snapshot back by id');
        $this->assertStringContainsString('the template is unchanged', $controller, 'the admin is told the template was not changed');
    }
}
