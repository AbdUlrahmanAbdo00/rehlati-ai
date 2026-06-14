<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('place_id')->constrained()->onDelete('cascade');
            $table->enum('action', ['view', 'save', 'skip', 'select', 'remove', 'share']);
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->string('session_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('user_id');
            $table->index('place_id');
            $table->index('session_id');
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_interactions');
    }
};
