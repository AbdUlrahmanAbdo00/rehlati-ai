<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('algorithm_version', 100);
            $table->string('algorithm_name')->nullable();
            $table->string('interaction_weights_version', 50)->nullable();
            $table->string('user_state', 50)->nullable();
            $table->decimal('profile_confidence', 6, 5)->nullable();
            $table->json('weights_snapshot');
            $table->json('context')->nullable();
            $table->string('status', 30)->default('processing');
            $table->boolean('fallback_used')->default(false);
            $table->string('fallback_reason')->nullable();
            $table->unsignedInteger('candidate_count')->default(0);
            $table->unsignedInteger('result_count')->default(0);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'requested_at']);
            $table->index(['algorithm_version', 'requested_at']);
            $table->index(['status', 'requested_at']);
        });

        Schema::create('recommendation_results', function (Blueprint $table): void {
            $table->id();
            $table->uuid('result_uuid')->unique();
            $table->foreignId('recommendation_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('place_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('raw_rank');
            $table->unsignedInteger('final_rank');
            $table->decimal('raw_score', 8, 6);
            $table->decimal('final_score', 8, 6);
            $table->json('score_breakdown');
            $table->json('reason_codes');
            $table->timestamps();

            $table->unique(['recommendation_request_id', 'place_id']);
            $table->unique(['recommendation_request_id', 'final_rank']);
            $table->index(['place_id', 'created_at']);
        });

        Schema::create('recommendation_impression_batches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_uuid')->unique();
            $table->foreignId('recommendation_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('source')->nullable();
            $table->unsignedSmallInteger('impressions_count')->default(0);
            $table->timestamp('visible_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::table('user_interactions', function (Blueprint $table): void {
            $table->foreignId('recommendation_request_id')->nullable()->after('place_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('recommendation_result_id')->nullable()->after('recommendation_request_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('impression_batch_id')->nullable()->after('recommendation_result_id')
                ->constrained('recommendation_impression_batches')->nullOnDelete();
            $table->index(['recommendation_request_id', 'interaction_type']);
            $table->index(['recommendation_result_id', 'interaction_type']);
        });
    }

    public function down(): void
    {
        Schema::table('user_interactions', function (Blueprint $table): void {
            $table->dropIndex(['recommendation_request_id', 'interaction_type']);
            $table->dropIndex(['recommendation_result_id', 'interaction_type']);
            $table->dropConstrainedForeignId('impression_batch_id');
            $table->dropConstrainedForeignId('recommendation_result_id');
            $table->dropConstrainedForeignId('recommendation_request_id');
        });

        Schema::dropIfExists('recommendation_impression_batches');
        Schema::dropIfExists('recommendation_results');
        Schema::dropIfExists('recommendation_requests');
    }
};
