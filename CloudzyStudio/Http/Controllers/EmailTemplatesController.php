<?php

namespace Modules\Addons\CloudzyStudio\Http\Controllers;

use App\Models\EmailTemplate;
use App\Models\Language;
use App\Models\Setting;
use Illuminate\Http\Request;
use Modules\Addons\CloudzyStudio\Support\Branding;
use Modules\Addons\CloudzyStudio\Support\EmailHistory;
use Modules\Addons\CloudzyStudio\Support\EmailTemplates;
use Modules\Addons\CloudzyStudio\Support\Palette;
use Modules\Addons\CloudzyStudio\Support\Settings;
use Modules\Addons\CloudzyStudio\Support\Style;

/**
 * The Studio "Emails" tab: the SAME core `email_templates` rows the core
 * Setup → Email Templates screen edits, presented in the Studio skin with a
 * live, safe preview.
 *
 * Boundaries, on purpose:
 *   - Nothing is sent. Not here, not through a queue, not through a mailable.
 *     The only mail pipeline in PNLCS is core's ApplyEmailTemplate listener;
 *     this screen edits the rows that listener reads, nothing more.
 *   - The permission is the core screen's own (manage_email_templates), on
 *     top of the Studio group's settings guard — never instead of it.
 *   - Writes go through the engine's sanitisers and repeat core's custom-flag
 *     decision, so a Studio save behaves exactly like a core save.
 *   - A save that changes the subject or body snapshots the wording it
 *     replaced into per-template history (EmailHistory, encrypted addon
 *     settings); restoring one goes through the same save semantics.
 *   - The preview renders what the theme would send, filled with sample data,
 *     inside the site's branding. Everything dynamic is escaped before it is
 *     printed; the iframe embeds it with sandbox="" on top.
 */
class EmailTemplatesController
{
    public function index(Request $request)
    {
        $languages = Language::orderBy('sort_order')->get();

        $lang = (string) $request->query('lang', '');
        if ($lang === '' || ! $languages->contains('code', $lang)) {
            $lang = Language::getDefault()->code ?? 'en';
        }

        $templates = EmailTemplate::where('language', $lang)
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        // The editor shows one template at a time; `edit` must be one of the
        // listed rows, otherwise the first one is shown.
        $selected = null;
        $editId = (int) $request->query('edit', '0');
        foreach ($templates as $template) {
            if ($template->id === $editId) {
                $selected = $template;
                break;
            }
        }
        $selected ??= $templates->first();

        $groups = [];
        foreach ($templates as $template) {
            $type = EmailTemplates::sanitizeType($template->type);
            $groups[$type] ??= [];
            $groups[$type][] = $template;
        }

        $historyCount = $selected
            ? count(EmailHistory::summaries((int) $selected->id))
            : 0;

        return view('cloudzy-studio::admin.emails', [
            'templates' => $templates,
            'groups' => $groups,
            'languages' => $languages,
            'selectedLang' => $lang,
            'selected' => $selected,
            'historyCount' => $historyCount,
            'fields' => collect(EmailTemplates::TYPES)
                ->mapWithKeys(fn (string $type) => [$type => EmailTemplates::fieldsFor($type)])
                ->all(),
            'frame' => $this->frame(),
            'fromEmail' => (string) config('mail.from.address', ''),
            'fromName' => (string) config('mail.from.name', ''),
        ]);
    }

    /**
     * Save one template. The name is deliberately not editable: core maps
     * mailables to templates by name (EmailTemplateService::MAP), so a
     * renamed row silently stops applying to outgoing mail. The core screen
     * allows it; Studio refuses to, and says why on the screen.
     */
    public function save(Request $request, EmailTemplate $template)
    {
        $validated = $request->validate([
            'subject' => ['nullable', 'string', 'max:'.EmailTemplates::MAX_SUBJECT],
            'message' => ['nullable', 'string', 'max:'.EmailTemplates::MAX_MESSAGE],
            'type' => ['nullable', 'string'],
            'from_name' => ['nullable', 'string', 'max:'.EmailTemplates::MAX_FROM_NAME],
            'from_email' => ['nullable', 'email', 'max:'.EmailTemplates::MAX_FROM_EMAIL],
            'copy_to' => ['nullable', 'string', 'max:'.EmailTemplates::MAX_COPY_TO],
            'disabled' => ['nullable', 'boolean'],
            'plaintext' => ['nullable', 'boolean'],
        ]);

        $subject = EmailTemplates::sanitizeSubject((string) ($validated['subject'] ?? ''));
        $message = EmailTemplates::sanitizeMessage((string) ($validated['message'] ?? ''));
        $rawCopyTo = (string) ($validated['copy_to'] ?? '');
        $copyTo = EmailTemplates::sanitizeCopyTo($rawCopyTo);

        // Copy-to uses core's EmailList semantics: commas or semicolons,
        // every non-empty part must be an address. The engine says WHICH
        // part failed so the error can name it.
        $invalid = EmailTemplates::parseCopyTo($rawCopyTo)['invalid'];
        if ($invalid !== []) {
            return back()->withInput()->withErrors([
                'copy_to' => __('validation.email', ['attribute' => 'copy to']).' ('.implode(', ', $invalid).')',
            ]);
        }

        // A list that parses but whose joined form does not fit in the
        // column: sanitizeCopyTo() refuses to cut inside an address and
        // returns '' instead of truncating to a different address. Only a
        // list that still holds an address is "too long" — separator-only
        // input (",", ";", spaces) parses to nothing and simply clears the
        // field, exactly what core's EmailList rule accepts.
        if ($copyTo === '' && EmailTemplates::parseCopyTo($rawCopyTo)['valid'] !== []) {
            return back()->withInput()->withErrors([
                'copy_to' => 'The copy-to list is too long: every address must fit in '.EmailTemplates::MAX_COPY_TO.' characters.',
            ]);
        }

        if (array_key_exists('from_email', $validated)
            && $validated['from_email'] !== null
            && $validated['from_email'] !== ''
            && ! EmailTemplates::isEmail($validated['from_email'])) {
            return back()->withInput()->withErrors(['from_email' => __('validation.email', ['attribute' => 'from address'])]);
        }

        $update = [
            'subject' => $subject,
            'message' => $message,
            // resolveType() keeps a stored type the catalogue does not know
            // unless the admin explicitly picked a different one — the type
            // select only offers known types, so a save that did not touch it
            // must never silently rewrite the stored value to 'general'.
            'type' => EmailTemplates::resolveType($validated['type'] ?? null, (string) $template->type),
            'from_name' => EmailTemplates::sanitizeFromName((string) ($validated['from_name'] ?? '')),
            'from_email' => EmailTemplates::sanitizeFromEmail((string) ($validated['from_email'] ?? '')),
            'copy_to' => $copyTo,
            'disabled' => array_key_exists('disabled', $validated) ? (bool) $validated['disabled'] : (bool) $template->disabled,
            'plaintext' => array_key_exists('plaintext', $validated) ? (bool) $validated['plaintext'] : (bool) $template->plaintext,
            // Only a changed body makes the template the operator's own —
            // the same rule ConfigController::updateEmailTemplate applies,
            // so a Studio save and a core save agree on every row.
            'custom' => EmailTemplates::bodyChanged($template, $message),
        ];

        $previousSubject = (string) $template->subject;
        $previousMessage = (string) $template->message;

        $template->update($update);

        // Remember the wording this save replaced, but only when the subject
        // or body really changed — a toggle-only save has nothing to undo.
        // History is a convenience: a storage hiccup must never block a save,
        // but it is never silent either — the admin is told the last change
        // could not be recorded so they can copy the wording before moving on.
        $historyNote = '';
        if ($subject !== $previousSubject || $message !== $previousMessage) {
            try {
                EmailHistory::push((int) $template->id, $previousSubject, $previousMessage);
            } catch (\Throwable $exception) {
                report($exception);
                $historyNote = ' The previous wording could NOT be stored in History'
                    .' — copy it somewhere safe before your next change.';
            }
        }

        return back()
            ->with('success', '"'.$template->name.'" saved. '
                .($update['custom'] ? 'Your wording now replaces the built-in design.' : 'The built-in design is still sent.')
                .$historyNote);
    }

    /**
     * Back to the built-in email: the stored wording stays for later, but is
     * no longer sent — exactly what core's reset does (custom = false).
     */
    public function reset(Request $request, EmailTemplate $template)
    {
        $template->update(['custom' => false]);

        return back()->with('success', '"'.$template->name.'" uses the built-in design again. Your wording is kept for later.');
    }

    /**
     * History list for the editor's History panel (JSON), newest first:
     * saved time, truncated subject and a short excerpt per snapshot.
     */
    public function history(Request $request, EmailTemplate $template)
    {
        return response()->json([
            'success' => true,
            'items' => EmailHistory::summaries((int) $template->id),
        ]);
    }

    /**
     * Bring one history snapshot back into the template through the normal
     * save semantics: the values pass through the same sanitisers and the
     * custom flag is decided by EmailTemplates::bodyChanged(), exactly like
     * save(). The wording being replaced is snapshotted first, so a restore
     * is itself reversible.
     *
     * Failure handling mirrors the corrected SitePages pattern: a snapshot
     * that could not be stored is reported to the admin, never silently
     * dropped; a template write that fails AFTER the new snapshot landed
     * rolls that snapshot back by id (only the one this action created — a
     * pre-existing snapshot is never deleted).
     */
    public function restoreHistory(Request $request, EmailTemplate $template, string $id)
    {
        if (preg_match('/^[a-f0-9]{12}$/', $id) !== 1) {
            abort(404);
        }
        $request->validate(['confirm' => ['required', 'accepted']]);

        $snapshot = EmailHistory::find((int) $template->id, $id);
        if ($snapshot === null) {
            return $this->historyResponse($request, false, 'That snapshot no longer exists.', 404);
        }

        $subject = EmailTemplates::sanitizeSubject($snapshot['subject']);
        $message = EmailTemplates::sanitizeMessage($snapshot['message']);

        $previousSubject = (string) $template->subject;
        $previousMessage = (string) $template->message;

        $newSnapshotId = null;
        $historyNote = '';
        if ($subject !== $previousSubject || $message !== $previousMessage) {
            try {
                $newSnapshotId = self::pushSnapshot((int) $template->id, $previousSubject, $previousMessage);
            } catch (\Throwable $exception) {
                report($exception);
                $historyNote = ' The wording being replaced could NOT be stored in History'
                    .' — restoring again after the next change cannot bring it back.';
            }
        }

        try {
            $template->update([
                'subject' => $subject,
                'message' => $message,
                'custom' => EmailTemplates::bodyChanged($template, $message),
            ]);
        } catch (\Throwable $exception) {
            // Roll the snapshot this restore created back by id so a failed
            // restore leaves the history exactly as it was.
            if ($newSnapshotId !== null) {
                try {
                    EmailHistory::forget((int) $template->id, $newSnapshotId);
                } catch (\Throwable) {
                    // The history read itself failed; report the primary error only.
                }
            }
            report($exception);

            return $this->historyResponse(
                $request,
                false,
                'The snapshot could not be restored — the template is unchanged.',
                500
            );
        }

        return $this->historyResponse(
            $request,
            true,
            '"'.$template->name.'" restored to a saved snapshot. '
                .($template->custom ? 'Your wording now replaces the built-in design.' : 'The built-in design is still sent.')
                .$historyNote,
            200,
            ['items' => EmailHistory::summaries((int) $template->id)]
        );
    }

    /**
     * Push one snapshot and return its id (the rollback handle), or null
     * when history storage answered nothing readable. Throws through on
     * failure so the caller can warn the admin.
     *
     * @return string|null
     */
    private function pushSnapshot(int $templateId, string $subject, string $message): ?string
    {
        EmailHistory::push($templateId, $subject, $message);
        foreach (EmailHistory::snapshots($templateId) as $row) {
            if ($row['subject'] === $subject && $row['message'] === $message) {
                return $row['id'];
            }
        }

        return null;
    }

    /**
     * JSON for the History panel; a plain form post gets a flash instead.
     *
     * @param  array<string, mixed>  $extra
     */
    private function historyResponse(Request $request, bool $success, string $message, int $status, array $extra = [])
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => $success, 'message' => $message] + $extra, $status);
        }

        return $success ? back()->with('success', $message) : back()->with('error', $message);
    }

    /**
     * The safe preview of the SAVED state — the iframe's initial src.
     * Sample merge data, the site's brand frame, no mail anywhere.
     */
    public function preview(Request $request, EmailTemplate $template)
    {
        $frame = $this->frame();

        return $this->previewResponse(
            EmailTemplates::previewDocument($template, [], url('/client'), $frame['company'], $frame['primary'], $this->frameStyle($frame)),
            $frame
        );
    }

    /**
     * The safe preview of the editor's UNSAVED draft. The engine runs every
     * value through the save-time sanitisers first, so the preview shows the
     * exact text a save would store. The type select and the two toggles
     * travel with the form, so the preview honours them too — the same way
     * save() resolves the type (an unknown stored type survives a save that
     * did not touch it). Still no mail.
     */
    public function previewDraft(Request $request, EmailTemplate $template)
    {
        // Same caps as save(): never let an oversized draft reach the
        // sanitisers/renderer just because it is not being stored yet.
        $validated = $request->validate([
            'subject' => ['nullable', 'string', 'max:'.EmailTemplates::MAX_SUBJECT],
            'message' => ['nullable', 'string', 'max:'.EmailTemplates::MAX_MESSAGE],
            'type' => ['nullable', 'string', 'max:100'],
            'disabled' => ['nullable', 'boolean'],
            'plaintext' => ['nullable', 'boolean'],
        ]);

        $frame = $this->frame();

        return $this->previewResponse(
            EmailTemplates::previewDocument($template, [
                'subject' => (string) ($validated['subject'] ?? ''),
                'message' => (string) ($validated['message'] ?? ''),
                'type' => (string) ($validated['type'] ?? ''),
                'disabled' => (bool) ($validated['disabled'] ?? false),
                'plaintext' => (bool) ($validated['plaintext'] ?? false),
            ], url('/client'), $frame['company'], $frame['primary'], $this->frameStyle($frame)),
            $frame
        );
    }

    /**
     * The theme frame's resolved tokens passed into the shared block
     * renderer, so the preview body uses the exact colours and font the
     * Cloudzy `emails/custom` view uses for outgoing mail (heading colour,
     * body text, lines, font stack).
     *
     * @param  array<string, string>  $frame
     * @return array<string, string>
     */
    private function frameStyle(array $frame): array
    {
        return [
            'heading' => (string) $frame['heading'],
            'text' => (string) $frame['ink'],
            'line' => (string) $frame['line'],
            'font' => (string) $frame['font'],
        ];
    }

    /**
     * The preview page answers as a standalone document with a locked-down
     * CSP: no scripts, no frames, no remote anything except the brand logo
     * the site itself publishes. The editor additionally embeds it with
     * sandbox="" — defence in depth, not either/or.
     */
    private function previewResponse(array $document, array $frame)
    {
        return response()
            ->view('cloudzy-studio::admin.emails-preview', [
                'doc' => $document,
                'frame' => $frame,
            ])
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' https: data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'")
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * The site's brand for the preview chrome: company name the way mail
     * resolves it (white-label aware), the Studio brand logo, and the
     * resolved theme tokens for accent colour and font. Token values are
     * re-validated before they are printed into a style attribute.
     *
     * @return array{company: string, logo: string, primary: string, primary_deep: string, primary_soft: string, font: string, heading: string, ink: string, muted: string, line: string, card: string, surface: string}
     */
    private function frame(): array
    {
        $tokens = Settings::style()['tokens']['light'] ?? [];

        $color = static function (string $key, string $fallback) use ($tokens): string {
            $value = $tokens[$key] ?? '';
            if (is_string($value) && Style::tokenIsValid($key, $value)) {
                $hex = Palette::normalize($value);
                if ($hex !== null) {
                    return $hex;
                }
            }

            return $fallback;
        };

        $primary = $color('primary', '#2062c4');
        $font = (string) ($tokens['font_family'] ?? '');
        // Theme font stacks are quoted lists ("'Inter', system-ui, ..."),
        // so accept balanced quotes but reject markup, controls and url().
        if ($font === '' || strlen($font) > 200
            || preg_match('/^[A-Za-z0-9 ,\'"_-]+$/', $font) !== 1
            || substr_count($font, "'") % 2 !== 0
            || substr_count($font, '"') % 2 !== 0) {
            $font = 'Arial, sans-serif';
        }

        return [
            // The same helper the real emails resolve their heading with.
            'company' => company_name(),
            'logo' => Branding::assetUrl(Settings::branding()['logo']),
            'primary' => $primary,
            'primary_deep' => Palette::darken($primary, 22),
            'primary_soft' => Palette::mix($primary, '#ffffff', 0.88),
            'font' => $font,
            'heading' => $color('heading_color', '#111822'),
            'ink' => $color('text_color', '#171f2b'),
            'muted' => $color('muted_color', '#5a687c'),
            'line' => $color('border_color', '#e0e4eb'),
            'card' => $color('card_bg', '#ffffff'),
            'surface' => $color('body_bg', '#f5f7f9'),
        ];
    }
}
