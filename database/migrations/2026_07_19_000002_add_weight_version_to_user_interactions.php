<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_interactions', function (Blueprint $table): void {
            $table->string('weight_version', 50)->nullable()->after('weight');
            $table->index('weight_version');
        });
    }

    public function down(): void
    {
        Schema::table('user_interactions', function (Blueprint $table): void {
            $table->dropIndex(['weight_version']);
            $table->dropColumn('weight_version');
        });
    }
};
