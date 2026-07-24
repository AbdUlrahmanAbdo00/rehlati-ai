<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_embeddings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->string('model_name', 150);
            $table->string('model_version', 100);
            $table->string('document_version', 100);
            $table->unsignedInteger('embedding_dimension')->nullable();
            $table->json('embedding')->nullable();
            $table->char('content_hash', 64);
            $table->string('source_locale', 20)->default('ar-en');
            $table->string('status', 20)->default('pending');
            $table->text('failure_reason')->nullable();
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->uuid('request_uuid')->nullable();
            $table->char('active_key', 64)->nullable()->unique();
            $table->timestamps();

            $table->unique(
                ['place_id', 'model_name', 'model_version', 'content_hash'],
                'place_embeddings_content_unique'
            );
            $table->index(['place_id', 'model_name', 'model_version', 'status'], 'place_embeddings_lookup_index');
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_embeddings');
    }
};
