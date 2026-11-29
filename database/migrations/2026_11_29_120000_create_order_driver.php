<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_driver', function (Blueprint $table) {
            $table->id();
            $table->foreignId('karyawan_id')->constrained('karyawan')->restrictOnDelete();
            $table->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $table->string('pemberi_instruksi');
            $table->string('instruksi');
            $table->string('tujuan');
            $table->dateTime('berangkat');
            $table->foreignId('kegiatan_id')->nullable()->unique()->constrained('kegiatan_absensi')->restrictOnDelete();
            $table->timestamp('dibatalkan_pada')->nullable();
            $table->timestamps();
            $table->index(['karyawan_id', 'berangkat']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_driver');
    }
};
