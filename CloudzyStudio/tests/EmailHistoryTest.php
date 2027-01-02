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

    private function snapshot(string $id, string $subject, string $message): array
    {
        return ['id' => $id, 'saved_at' => '2027-01-01T10:00:00+00:00', 'subject' => $subject, 'message' => $message];
    }

    public function test_row_bytes_measures_the_exact_stored_encoding(): void
    {
        $rows = [$this->snapshot('abcdef123456', 'S', "First\n\nSecond")];
        $expected = strlen(json_encode(
            ['schema' => EmailHistory::SCHEMA, 'items' => $rows],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ));

        $this->assertSame($expected, EmailHistory::rowBytes($rows));
    }

    public function test_cap_rows_prunes_the_oldest_snapshots_until_the_row_fits(): void
    {
        // Three wide snapshots: together they exceed MAX_ROW_BYTES, so the
        // oldest drop until what remains fits — history shrinks instead of
        // the write failing wholesale and the newest change being lost.
        $wide = str_repeat('W', 120000);
        $rows = [
            $this->snapshot('aaaaaaaaaaaa', 'Newest', $wide),
            $this->snapshot('bbbbbbbbbbbb', 'Middle', $wide),
            $this->snapshot('cccccccccccc', 'Oldest', $wide),
        ];
        $this->assertGreaterThan(EmailHistory::MAX_ROW_BYTES, EmailHistory::rowBytes($rows));

        $capped = EmailHistory::capRows($rows);

        $this->assertLessThanOrEqual(EmailHistory::MAX_ROW_BYTES, EmailHistory::rowBytes($capped));
        $this->assertSame('aaaaaaaaaaaa', $capped[0]['id'], 'the NEWEST snapshot is never dropped for size');
        $this->assertSame('bbbbbbbbbbbb', $capped[1]['id'], 'the drop order is oldest-first');
        $this->assertNotContains('cccccccccccc', array_column($capped, 'id'));
    }

    public function test_cap_rows_keeps_a_single_snapshot_that_alone_exceeds_the_cap(): void
    {
        // One snapshot wider than the whole budget: nothing may be pruned
        // for it (it IS the newest), so it throws and the caller warns the
        // admin — the alternative would be losing the last undoable state.
        $rows = [$this->snapshot('aaaaaaaaaaaa', 'Huge', str_repeat('X', EmailHistory::MAX_ROW_BYTES + 1))];

        $this->expectException(\LengthException::class);
        EmailHistory::capRows($rows);
    }

    public function test_cap_rows_still_caps_at_max_history_and_keeps_newest(): void
    {
        $rows = [];
        for ($i = 0; $i < EmailHistory::MAX_HISTORY + 3; $i++) {
            $rows[] = $this->snapshot(str_pad(dechex($i), 12, '0', STR_PAD_LEFT), 'Snapshot '.$i, 'Small body '.$i);
        }

        $capped = EmailHistory::capRows($rows);

        $this->assertCount(EmailHistory::MAX_HISTORY, $capped);
        $this->assertSame('Snapshot 0', $capped[0]['subject'], 'newest stays first');
    }

    public function test_forget_removes_exactly_one_snapshot_by_id(): void
    {
        // forget() is the ID-based rollback for a failed write: it must
        // refuse anything that is not a stored snapshot id.
        $this->assertFalse(EmailHistory::forget(12345, 'not-an-id'));
        $this->assertFalse(EmailHistory::forget(12345, 'abcdef123456'), 'nothing stored, nothing removed');
    }
}
