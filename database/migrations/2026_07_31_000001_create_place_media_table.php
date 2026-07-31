<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->string('media_type', 20)->default('video');
            $table->string('provider', 50)->default('cloudinary');
            $table->text('source_url');
            $table->text('caption')->nullable();
            $table->string('cloudinary_public_id')->nullable()->unique();
            $table->text('cloudinary_secure_url')->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->decimal('duration_seconds', 10, 2)->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('failure_reason')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('provider_meta')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();

            $table->index(['place_id', 'media_type', 'status']);
            $table->index(['place_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_media');
    }
};
