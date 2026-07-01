<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_raw_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->text('review_text');
            $table->timestamps();

            $table->index('place_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_raw_reviews');
    }
};
