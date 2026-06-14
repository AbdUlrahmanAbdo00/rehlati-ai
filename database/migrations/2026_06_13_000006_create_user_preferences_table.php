<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade')->unique();

            // أوزان الفئات (0.0 - 1.0)
            $table->decimal('w_historical', 3, 2)->default(0.50);
            $table->decimal('w_religious', 3, 2)->default(0.50);
            $table->decimal('w_nature', 3, 2)->default(0.50);
            $table->decimal('w_cultural', 3, 2)->default(0.50);
            $table->decimal('w_culinary', 3, 2)->default(0.50);
            $table->decimal('w_entertainment', 3, 2)->default(0.50);
            $table->decimal('w_lifestyle', 3, 2)->default(0.50);

            // القيود الصارمة في GA
            $table->enum('max_budget_tier', ['free', 'low', 'medium', 'high'])->default('medium');
            $table->unsignedTinyInteger('trip_days')->default(1);
            $table->unsignedTinyInteger('max_hours_per_day')->default(8);

            // معلومات المجموعة
            $table->enum('group_type', ['solo', 'couple', 'friends', 'family'])->default('solo');
            $table->boolean('has_children')->default(false);
            $table->boolean('mobility_limited')->default(false);

            // معلومات إضافية
            $table->string('nationality')->nullable();
            $table->unsignedTinyInteger('age')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_preferences');
    }
};
