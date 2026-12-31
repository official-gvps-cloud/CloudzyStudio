<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use Modules\Addons\CloudzyStudio\Support\EmailHistory;
use PHPUnit\Framework\TestCase;

/**
 * The per-template email history helpers that do not touch the database:
 * the storage contract and the History panel summaries. Storage-backed
 * save/restore runs in the PNLCS integration checks.
 */
final class EmailHistoryTest extends TestCase
{
    public function test_history_lives_in_encrypted_addon_settings_rows_capped_at_twelve(): void
    {
        $this->assertSame('cloudzy_studio', EmailHistory::ADDON);
        $this->assertSame('email_history.', EmailHistory::KEY_PREFIX);
        $this->assertSame(12, EmailHistory::MAX_HISTORY);
        $this->assertSame(300000, EmailHistory::MAX_ROW_BYTES);
    }

    public function test_summaries_truncate_the_subject_and_keep_a_one_line_excerpt(): void
    {
        $subject = str_repeat('S', 100);
        $message = "\n\n   First line   with\tspaces  \nSecond line";
        $items = EmailHistory::summarize([[
            'id' => 'abcdef123456',
            'saved_at' => '2026-12-30T10:20:30+00:00',
            'subject' => $subject,
            'message' => $message,
        ]]);

        $this->assertCount(1, $items);
        $this->assertSame('abcdef123456', $items[0]['id']);
        $this->assertSame('2026-12-30T10:20:30+00:00', $items[0]['saved_at']);
        $this->assertSame(str_repeat('S', EmailHistory::SUBJECT_PREVIEW - 1).'…', $items[0]['subject']);
        $this->assertSame(mb_strlen($items[0]['subject']), EmailHistory::SUBJECT_PREVIEW);
        $this->assertSame('First line with spaces', $items[0]['excerpt']);
    }

    public function test_summaries_truncate_long_excerpts_and_accept_empty_fields(): void
    {
        $items = EmailHistory::summarize([
            ['id' => 'abcdef123456', 'saved_at' => '', 'subject' => '', 'message' => str_repeat('x', 300)],
            ['id' => 'abcdef123457'],
        ]);

        $this->assertSame('', $items[0]['subject']);
        $this->assertSame(str_repeat('x', EmailHistory::EXCERPT_LENGTH - 1).'…', $items[0]['excerpt']);
        $this->assertSame(mb_strlen($items[0]['excerpt']), EmailHistory::EXCERPT_LENGTH);

        $this->assertSame('', $items[1]['subject']);
        $this->assertSame('', $items[1]['excerpt']);
        $this->assertSame('', $items[1]['saved_at']);
    }

    public function test_unreadable_storage_degrades_to_no_history(): void
    {
        // No database is connected here: the history helpers must never
        // break the Emails screen, they answer an empty list instead.
        $this->assertSame([], EmailHistory::snapshots(12345));
        $this->assertSame([], EmailHistory::summaries(12345));
        $this->assertNull(EmailHistory::find(12345, 'abcdef123456'));
    }
}
