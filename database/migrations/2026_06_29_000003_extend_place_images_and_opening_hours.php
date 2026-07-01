<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('place_images', function (Blueprint $table) {
            $table->string('photo_name', 500)->nullable()->after('photo_source');
            $table->unsignedInteger('width')->nullable()->after('photo_name');
            $table->unsignedInteger('height')->nullable()->after('width');
            $table->string('wikimedia_url')->nullable()->after('height');
            $table->string('wikimedia_attribution')->nullable()->after('wikimedia_url');
        });

        Schema::table('opening_hours', function (Blueprint $table) {
            $table->string('raw_text')->nullable()->after('special_note');
        });
    }

    public function down(): void
    {
        Schema::table('place_images', function (Blueprint $table) {
            $table->dropColumn(['photo_name', 'width', 'height', 'wikimedia_url', 'wikimedia_attribution']);
        });

        Schema::table('opening_hours', function (Blueprint $table) {
            $table->dropColumn('raw_text');
        });
    }
};
