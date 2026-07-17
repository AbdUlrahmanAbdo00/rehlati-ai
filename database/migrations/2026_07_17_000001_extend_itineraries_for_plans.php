<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('itineraries', function (Blueprint $table) {
            $table->string('city')->nullable()->after('governorate');
            $table->string('trip_type')->nullable()->after('city');
            $table->string('budget_tier')->nullable()->after('trip_type');
            $table->string('language')->default('ar')->after('budget_tier');
            $table->string('status')->default('draft')->after('language');
            $table->string('source')->nullable()->after('status');
            $table->string('share_token')->nullable()->unique()->after('source');
            $table->boolean('is_public')->default(false)->after('share_token');
            $table->timestamp('shared_at')->nullable()->after('is_public');
            $table->string('pdf_path')->nullable()->after('shared_at');
            $table->text('summary')->nullable()->after('pdf_path');
            $table->json('metadata')->nullable()->after('summary');

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('itineraries', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropUnique(['share_token']);
            $table->dropColumn([
                'city',
                'trip_type',
                'budget_tier',
                'language',
                'status',
                'source',
                'share_token',
                'is_public',
                'shared_at',
                'pdf_path',
                'summary',
                'metadata',
            ]);
        });
    }
};
