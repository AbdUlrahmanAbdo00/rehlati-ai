<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_distances', function (Blueprint $table) {
            $table->foreignId('place_a_id')->constrained('places')->onDelete('cascade');
            $table->foreignId('place_b_id')->constrained('places')->onDelete('cascade');
            $table->decimal('distance_km', 8, 3);
            $table->unsignedSmallInteger('travel_time_minutes');

            $table->primary(['place_a_id', 'place_b_id']);
            $table->index('place_a_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_distances');
    }
};
