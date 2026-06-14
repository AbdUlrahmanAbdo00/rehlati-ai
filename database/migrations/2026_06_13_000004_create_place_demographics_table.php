<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_demographics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_id')->constrained()->onDelete('cascade')->unique();
            $table->boolean('family_friendly')->default(false);
            $table->boolean('couples_romantic')->default(false);
            $table->boolean('friends_social')->default(false);
            $table->boolean('adventure_solo')->default(false);
            $table->boolean('wheelchair_accessible')->default(false);
            $table->boolean('child_friendly')->default(false);
            $table->boolean('elderly_friendly')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_demographics');
    }
};
