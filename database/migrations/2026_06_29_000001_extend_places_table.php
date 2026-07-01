<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('places', function (Blueprint $table) {
            // قلب نظام التوصية
            $table->json('scores')->nullable()->after('popularity_score');
            $table->json('group_suitability')->nullable()->after('scores');
            $table->text('ai_recommendation_reason')->nullable()->after('group_suitability');

            // حقول تفاصيل إضافية
            $table->string('sub_category_ar')->nullable()->after('sub_category');
            $table->enum('safety_status', ['open', 'temporarily_closed', 'permanently_closed'])
                ->default('open')->after('status');
            $table->boolean('outdoor_seating')->default(false)->after('has_live_events');
            $table->boolean('has_restroom')->default(false)->after('outdoor_seating');

            // بيانات Google
            $table->string('google_place_id')->nullable()->unique()->after('has_restroom');
            $table->decimal('google_rating', 2, 1)->nullable()->after('google_place_id');
            $table->unsignedInteger('google_reviews_count')->nullable()->after('google_rating');
            $table->string('phone')->nullable()->after('google_reviews_count');
            $table->string('website')->nullable()->after('phone');
            $table->json('google_types')->nullable()->after('website');
        });
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $table->dropColumn([
                'scores', 'group_suitability', 'ai_recommendation_reason',
                'sub_category_ar', 'safety_status',
                'outdoor_seating', 'has_restroom',
                'google_place_id', 'google_rating', 'google_reviews_count',
                'phone', 'website', 'google_types',
            ]);
        });
    }
};
