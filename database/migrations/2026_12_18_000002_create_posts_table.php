<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('content');
            $table->string('status', 20)->default('active'); // active | paused | completed
            $table->string('schedule_type', 20)->default('once'); // once | recurring
            $table->dateTime('scheduled_at')->nullable();
            $table->unsignedInteger('interval_seconds')->nullable();
            $table->unsignedInteger('random_offset_seconds')->default(0);
            $table->unsignedInteger('max_runs')->nullable();
            $table->unsignedInteger('runs_count')->default(0);
            $table->dateTime('next_run_at')->nullable();
            $table->dateTime('last_run_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_run_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
