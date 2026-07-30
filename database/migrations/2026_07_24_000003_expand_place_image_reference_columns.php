<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('place_images', function (Blueprint $table): void {
            $table->text('image_url')->change();
            $table->text('photo_name')->nullable()->change();
            $table->text('wikimedia_url')->nullable()->change();
            $table->text('wikimedia_attribution')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('place_images', function (Blueprint $table): void {
            $table->string('image_url')->change();
            $table->string('photo_name', 500)->nullable()->change();
            $table->string('wikimedia_url')->nullable()->change();
            $table->string('wikimedia_attribution')->nullable()->change();
        });
    }
};
