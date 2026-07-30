<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
        }

        Schema::create('place_embeddings', function (Blueprint $table) use ($driver): void {
            $table->id();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->string('model_name', 150);
            $table->string('model_version', 100);
            $table->string('document_version', 100);
            $table->unsignedInteger('embedding_dimension')->nullable();
            if ($driver !== 'pgsql') {
                $table->json('embedding')->nullable();
            }
            $table->char('content_hash', 64);
            $table->string('source_locale', 20)->default('ar-en');
            $table->string('status', 20)->default('pending');
            $table->text('failure_reason')->nullable();
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->uuid('request_uuid')->nullable();
            $table->timestamps();

            $table->unique(
                ['place_id', 'model_name', 'model_version', 'content_hash'],
                'place_embeddings_content_unique'
            );
            $table->index(['place_id', 'model_name', 'model_version', 'status'], 'place_embeddings_lookup_index');
            $table->index(['status', 'updated_at']);
        });

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE place_embeddings ADD COLUMN embedding vector(1024) NULL');
            DB::statement(
                'ALTER TABLE place_embeddings ADD CONSTRAINT place_embeddings_dimension_check '
                .'CHECK (embedding IS NULL OR vector_dims(embedding) = 1024)'
            );
        }

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement(
                'CREATE UNIQUE INDEX place_embeddings_one_active_index '
                ."ON place_embeddings (place_id, model_name, model_version) WHERE status = 'active'"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('place_embeddings');
    }
};
