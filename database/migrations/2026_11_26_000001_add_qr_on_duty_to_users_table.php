<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom status tugas (on-duty) pada tabel users khusus untuk fitur
     * QR Petugas & QR Ruangan aplikasi mobile.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'is_on_duty')) {
                $table->boolean('is_on_duty')->default(false);
            }
            if (!Schema::hasColumn('users', 'on_duty_since')) {
                $table->timestamp('on_duty_since')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['is_on_duty', 'on_duty_since'],
                fn ($col) => Schema::hasColumn('users', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
