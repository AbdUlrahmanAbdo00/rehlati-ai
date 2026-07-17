<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('itinerary_items', function (Blueprint $table) {
            $table->date('planned_date')->nullable()->after('visit_order');
            $table->time('start_time')->nullable()->after('planned_date');
            $table->time('end_time')->nullable()->after('start_time');
            $table->unsignedSmallInteger('estimated_visit_minutes')->nullable()->after('end_time');
            $table->boolean('is_locked')->default(false)->after('notes');
            $table->json('metadata')->nullable()->after('is_locked');
        });
    }

    public function down(): void
    {
        Schema::table('itinerary_items', function (Blueprint $table) {
            $table->dropColumn([
                'planned_date',
                'start_time',
                'end_time',
                'estimated_visit_minutes',
                'is_locked',
                'metadata',
            ]);
        });
    }
};
