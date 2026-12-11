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
        Schema::create('history_permintaan_komplain', function (Blueprint $table) {
            $table->id();
            $table->integer('permintaan_id')->index();
            $table->tinyInteger('status_id')->index();
            $table->text('keterangan')->nullable();
            $table->integer('user_input')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('history_permintaan_komplain');
    }
};
