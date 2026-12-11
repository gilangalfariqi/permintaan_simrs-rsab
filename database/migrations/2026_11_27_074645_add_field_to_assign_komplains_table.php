<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('assign_komplains', function (Blueprint $table) {
            //
            $table->timestamp('proses_at')->nullable();
            $table->timestamp('selesai_at')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('ulasan')->nullable();
            $table->timestamp('ulasan_at')->nullable();
            $table->integer('is_end')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assign_komplains', function (Blueprint $table) {
            //
            $table->dropColumn(['proses_at', 'selesai_at', 'rating', 'ulasan', 'ulasan_at', 'is_end']);
        });
    }
};
