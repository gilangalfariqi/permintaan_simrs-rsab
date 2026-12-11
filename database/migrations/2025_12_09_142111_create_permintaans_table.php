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
        Schema::create('permintaans', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_no', 20)->unique();
            $table->string('unit_kerja', 100);
            $table->string('permintaan', 50)->index();
            $table->string('pic', 100);
            $table->string('email', 100);
            $table->string('no_telpon', 20);
            $table->text('keterangan')->nullable();
            $table->text('file_dukung')->nullable();
            $table->tinyInteger('status_id')->default(1);
            $table->integer('assign_to')->nullable();
            $table->date('tanggal_estimasi')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permintaans');
    }
};
