<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_interactions', function (Blueprint $table): void {
            $table->uuid('event_uuid')->nullable()->unique()->after('id');
            $table->unsignedInteger('duration_ms')->nullable()->after('metadata');
            $table->timestamp('occurred_at')->nullable()->after('duration_ms');
            $table->index(['user_id', 'interaction_type', 'occurred_at']);
        });

        Schema::table('places', function (Blueprint $table): void {
            $table->decimal('combined_rating', 3, 2)->nullable()->after('google_reviews_count');
            $table->unsignedBigInteger('combined_reviews_count')->default(0)->after('combined_rating');
        });

        DB::table('places')->orderBy('id')->each(function (object $place): void {
            $localCount = DB::table('place_ratings')->where('place_id', $place->id)->count();
            $localSum = (float) DB::table('place_ratings')->where('place_id', $place->id)->sum('rating');
            $googleRating = $place->google_rating !== null ? (float) $place->google_rating : null;
            $googleCount = $googleRating !== null
                ? max(0, (int) ($place->google_reviews_count ?? 0))
                : 0;
            $combinedCount = $googleCount + $localCount;
            $combinedRating = $combinedCount > 0
                ? ((($googleRating ?? 0.0) * $googleCount) + $localSum) / $combinedCount
                : $googleRating;

            DB::table('places')->where('id', $place->id)->update([
                'combined_rating' => $combinedRating !== null ? round((float) $combinedRating, 2) : null,
                'combined_reviews_count' => $combinedCount,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('user_interactions', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'interaction_type', 'occurred_at']);
            $table->dropUnique(['event_uuid']);
            $table->dropColumn(['event_uuid', 'duration_ms', 'occurred_at']);
        });

        Schema::table('places', function (Blueprint $table): void {
            $table->dropColumn(['combined_rating', 'combined_reviews_count']);
        });
    }
};
