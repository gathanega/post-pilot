<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->json('discord_embed')->nullable();
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->json('discord_embed')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn('discord_embed');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('discord_embed');
        });
    }
};
