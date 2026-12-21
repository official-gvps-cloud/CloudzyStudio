<?php

use App\Models\AddonSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Addons\CloudzyStudio\Support\Settings;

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
            if ($row->payload === null) {
                continue;
            }
            $payload = json_decode($row->payload, true, Settings::MAX_IMPORT_DEPTH, JSON_THROW_ON_ERROR);
            if (! is_array($payload)) {
                throw new RuntimeException("Invalid Cloudzy Studio Look payload in cloudzy_looks row {$row->id}.");
            }
            $legacy[] = [
                'name' => (string) $row->name,
                'saved_at' => $row->created_at ?? null,
                'payload' => $payload,
            ];
        }

        if ($legacy !== []) {
            // The core cast reads encrypted and pre-encryption rows. Fail before
            // dropping the source tables if the parked document is unreadable.
            $raw = AddonSetting::getSetting('cloudzy_studio', 'legacy_looks', '{}');
            $existing = json_decode($raw, true, Settings::MAX_IMPORT_DEPTH, JSON_THROW_ON_ERROR);
            if (! is_array($existing) || ! is_array($existing['legacy'] ?? [])) {
                throw new RuntimeException('Invalid Cloudzy Studio legacy Looks document.');
            }
            $existing['schema'] = 2;
            // A retry after a partial run must not park the same Looks twice.
            $parked = is_array($existing['legacy'] ?? null) ? $existing['legacy'] : [];
            foreach ($legacy as $look) {
                $duplicate = false;
                foreach ($parked as $item) {
                    if (is_array($item) && $item == $look) {
                        $duplicate = true;
                        break;
                    }
                }
                if (! $duplicate) {
                    $parked[] = $look;
                }
            }
            $existing['legacy'] = array_values($parked);
            AddonSetting::setSetting(
                'cloudzy_studio',
                'legacy_looks',
                json_encode($existing, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR, Settings::MAX_IMPORT_DEPTH)
            );
            Settings::clearCache();
        }

        // Only after the merge is durably stored: the payloads now live in
        // addon_settings and a later Styles read converts them.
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
