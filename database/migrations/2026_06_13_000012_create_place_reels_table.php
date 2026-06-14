<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_reels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_id')->constrained()->onDelete('cascade');
            $table->string('reel_url');
            $table->string('instagram_username')->nullable();
            $table->text('caption')->nullable();
            $table->unsignedInteger('likes_count')->default(0);
            $table->string('thumbnail_url')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->enum('platform', ['instagram', 'tiktok'])->default('instagram');
            $table->timestamps();

            $table->index('place_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_reels');
    }
};
