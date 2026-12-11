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
        Schema::create('permintaan_komplains', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_no', 20);
            $table->string('unit_kerja', 100);
            $table->string('permintaan', 50);
            $table->string('no_telepon', 50)->nullable();
            $table->string('extension', 50)->nullable();
            // $table->integer('rating')->nullable();
            $table->string('pic', 100);
            $table->string('kerusakan', 100)->nullable();
            $table->text('file_dukung')->nullable();
            $table->smallInteger('status_id')->default(1);
            $table->integer('assign_to')->nullable();
            $table->date('tanggal_estimasi')->nullable();
            $table->text('keterangan')->nullable();
            $table->text('keterangan_proses')->nullable();
            $table->text('keterangan_pending')->nullable();
            $table->text('keterangan_selesai')->nullable();
            $table->text('keterangan_batal')->nullable();
            // $table->text('ulasan')->nullable();
            $table->dateTime('proses_at')->nullable();
            $table->dateTime('selesai_at')->nullable();
            $table->dateTime('pending_at')->nullable();
            $table->dateTime('batal_at')->nullable();
            // $table->dateTime('ulasan_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permintaan_komplains');
    }
};
