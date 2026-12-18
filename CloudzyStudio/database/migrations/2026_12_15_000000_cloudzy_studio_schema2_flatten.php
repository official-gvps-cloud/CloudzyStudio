<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cloudzy Studio keeps everything in core's addon_settings table. The
 * old database tables are flattened: saved Looks are parked under a
 * legacy JSON key (Support\Settings converts them into saved styles on the
 * first read, through the new style engine), then the tables are dropped.
 *
 * On installs that never ran the 1.0 migration (the tables don't exist)
 * this is a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cloudzy_looks')) {
            return;
        }

        $legacy = [];
        foreach (DB::table('cloudzy_looks')->orderBy('name')->get() as $row) {
            $payload = json_decode((string) $row->payload, true);
            if (is_array($payload)) {
                $legacy[] = [
                    'name' => (string) $row->name,
                    'saved_at' => $row->created_at ?? null,
                    'payload' => $payload,
                ];
            }
        }

        if ($legacy !== []) {
            $existing = DB::table('addon_settings')
                ->where('addon', 'cloudzy_studio')
                ->where('setting', 'legacy_looks')
                ->value('value');
            $existing = json_decode((string) $existing, true);
            $merged = array_merge(is_array($existing['legacy'] ?? null) ? $existing['legacy'] : [], $legacy);
            DB::table('addon_settings')->updateOrCreate(
                ['addon' => 'cloudzy_studio', 'setting' => 'legacy_looks'],
                ['value' => json_encode(['schema' => 2, 'legacy' => $merged], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]
            );
        }

        Schema::dropIfExists('cloudzy_page_revisions');
        Schema::dropIfExists('cloudzy_page_settings');
        Schema::dropIfExists('cloudzy_looks');
    }

    public function down(): void
    {
        // Not reversible: the payloads survive in the legacy_looks settings
        // row, and the next Styles read converts them. Recreating empty
        // tables here would only confuse the flatten-on-read logic.
    }
};
