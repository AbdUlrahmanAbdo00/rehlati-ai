<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('user_interactions');

        Schema::create('user_interactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('place_id')->nullable()->constrained()->nullOnDelete();
            $table->string('interaction_type')->nullable();
            $table->string('source')->nullable();
            $table->decimal('weight', 8, 2)->nullable();
            $table->json('metadata')->nullable();
            $table->string('action')->nullable();
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->string('session_id')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('place_id');
            $table->index('interaction_type');
            $table->index('created_at');
            $table->index(['user_id', 'interaction_type']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_interactions');

        Schema::create('user_interactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->enum('action', ['view', 'save', 'skip', 'select', 'remove', 'share']);
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->string('session_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('user_id');
            $table->index('place_id');
            $table->index('session_id');
            $table->index('action');
        });
    }
};
