<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('place_id')->constrained()->onDelete('cascade');
            $table->unsignedTinyInteger('rating');       // 1-5
            $table->text('review_text')->nullable();
            $table->date('visited_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'place_id']);     // تقييم واحد لكل مستخدم لكل مكان
            $table->index('place_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_ratings');
    }
};
