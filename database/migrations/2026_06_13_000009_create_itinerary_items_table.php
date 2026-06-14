<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itinerary_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_id')->constrained()->onDelete('cascade');
            $table->foreignId('place_id')->constrained()->onDelete('cascade');
            $table->unsignedTinyInteger('day_number');
            $table->unsignedTinyInteger('visit_order');
            $table->time('estimated_arrival')->nullable();
            $table->unsignedSmallInteger('transit_minutes_from_prev')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('itinerary_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itinerary_items');
    }
};
