<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('places', function (Blueprint $table) {
            $table->id();

            // الهوية
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('short_description_ar')->nullable();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();

            // الموقع الجغرافي
            $table->string('governorate');
            $table->string('city');
            $table->enum('area_type', ['city_center', 'suburban', 'rural', 'coastal', 'mountain'])->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->decimal('distance_to_center_km', 6, 2)->nullable();

            // التصنيف
            $table->enum('category', [
                'Historical', 'Religious', 'Nature', 'Cultural_Hub',
                'Culinary', 'Entertainment', 'Lifestyle', 'Accommodation',
            ]);
            $table->string('sub_category')->nullable();

            // الجو والشخصية
            $table->enum('cultural_vibe', [
                'Traditional_Tarab', 'Modern_Fusion', 'Youth_Hub',
                'Bohemian_Art', 'Historical_Educational',
                'Quiet_Contemplative', 'Vibrant_Nightlife',
            ])->nullable();

            // البيانات العملية
            $table->enum('budget_tier', ['free', 'low', 'medium', 'high'])->nullable();
            $table->unsignedInteger('average_budget_syp_min')->nullable();
            $table->unsignedInteger('average_budget_syp_max')->nullable();
            $table->unsignedInteger('duration_min_minutes')->nullable();
            $table->unsignedInteger('duration_max_minutes')->nullable();

            // الوقت والموسم
            $table->json('best_seasons')->nullable();
            $table->enum('best_time_of_day', ['morning', 'afternoon', 'evening', 'anytime'])->nullable();
            $table->enum('physical_difficulty', ['easy', 'moderate', 'challenging'])->default('easy');

            // بيانات AI
            $table->text('ai_recommendation_triggers')->nullable();
            $table->string('global_counterpart')->nullable();
            $table->boolean('has_live_events')->default(false);
            $table->unsignedTinyInteger('popularity_score')->default(50);

            // حالة النشر
            $table->enum('status', ['Pending', 'Approved', 'Rejected'])->default('Pending');
            $table->foreignId('added_by')->constrained('users')->onDelete('cascade');

            $table->timestamps();

            $table->index('governorate');
            $table->index('category');
            $table->index('cultural_vibe');
            $table->index('budget_tier');
            $table->index('status');
            $table->index(['latitude', 'longitude']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('places');
    }
};
