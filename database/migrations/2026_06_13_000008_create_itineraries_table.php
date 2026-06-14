<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itineraries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('title');
            $table->string('governorate');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();

            // بيانات الخوارزمية الجينية
            $table->decimal('fitness_score', 8, 4)->nullable();
            $table->unsignedSmallInteger('ga_generation')->nullable();
            $table->boolean('was_selected')->default(false);

            $table->timestamps();

            $table->index('user_id');
            $table->index('was_selected');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itineraries');
    }
};
