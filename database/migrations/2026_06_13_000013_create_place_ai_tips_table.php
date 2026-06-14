<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_ai_tips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_id')->constrained()->onDelete('cascade')->unique();
            $table->json('practical_tips')->nullable();
            $table->json('warnings')->nullable();
            $table->json('what_to_bring')->nullable();
            $table->json('best_for')->nullable();
            $table->json('not_recommended_for')->nullable();
            $table->string('ai_summary_tip')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_ai_tips');
    }
};
