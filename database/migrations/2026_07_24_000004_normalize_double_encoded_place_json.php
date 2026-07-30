<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach (['scores', 'group_suitability', 'best_seasons', 'google_types'] as $column) {
            DB::statement(
                "UPDATE places
                 SET {$column} = ({$column} #>> '{}')::json
                 WHERE json_typeof({$column}) = 'string'"
            );
        }
    }

    public function down(): void
    {
        // This migration repairs invalid double encoding and is intentionally irreversible.
    }
};
