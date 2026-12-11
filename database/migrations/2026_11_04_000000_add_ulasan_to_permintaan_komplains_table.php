<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permintaan_komplains', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('ulasan')->nullable();
            $table->timestamp('ulasan_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('permintaan_komplains', function (Blueprint $table) {
            $table->dropColumn(['rating', 'ulasan', 'ulasan_at']);
        });
    }
};
