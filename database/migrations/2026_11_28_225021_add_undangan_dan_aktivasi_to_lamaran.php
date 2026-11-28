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
        Schema::table('lowongan', function (Blueprint $table) {
            $table->json('berkas_tambahan')->nullable();
        });
        Schema::table('lamaran', function (Blueprint $table) {
            $table->dateTime('jadwal_interview')->nullable();
            $table->string('lokasi_interview')->nullable();
            $table->string('kontak_interview')->nullable();
            $table->timestamp('konfirmasi_pada')->nullable();
            $table->string('kehadiran', 20)->nullable();
            $table->dateTime('mulai_kerja')->nullable();
            $table->string('lokasi_kerja')->nullable();
            $table->string('kontak_kerja')->nullable();
            $table->string('lokasi_seragam')->nullable();
            $table->timestamp('aktivasi_pada')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lowongan', function (Blueprint $table) {
            $table->dropColumn('berkas_tambahan');
        });
        Schema::table('lamaran', function (Blueprint $table) {
            $table->dropColumn(['jadwal_interview', 'lokasi_interview', 'kontak_interview', 'konfirmasi_pada',
                'kehadiran', 'mulai_kerja', 'lokasi_kerja', 'kontak_kerja', 'lokasi_seragam', 'aktivasi_pada']);
        });
    }
};
