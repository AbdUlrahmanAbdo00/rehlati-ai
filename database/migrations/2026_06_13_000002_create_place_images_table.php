<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_id')->constrained()->onDelete('cascade');
            $table->string('image_url');
            $table->boolean('is_main_image')->default(false);
            $table->unsignedTinyInteger('photo_order')->default(0);
            $table->string('photo_source')->nullable(); // user_upload, admin, google
            $table->timestamps();

            $table->index('place_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_images');
    }
};
