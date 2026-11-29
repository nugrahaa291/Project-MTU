<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_driver', function (Blueprint $table) {
            $table->unsignedInteger('revisi')->default(0);
        });
        Schema::table('kegiatan_absensi', function (Blueprint $table) {
            $table->foreignId('order_driver_id')->nullable()->constrained('order_driver')->restrictOnDelete();
            $table->string('tahap_order', 12)->nullable();
            $table->unique(['order_driver_id', 'tahap_order']);
        });
        Schema::create('catatan_bukti_order', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kegiatan_id')->constrained('kegiatan_absensi')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('aksi', 25);
            $table->text('pesan')->nullable();
            $table->string('lampiran')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catatan_bukti_order');
        Schema::table('kegiatan_absensi', function (Blueprint $table) {
            $table->dropForeign(['order_driver_id']);
            $table->dropUnique(['order_driver_id', 'tahap_order']);
            $table->dropColumn(['order_driver_id', 'tahap_order']);
        });
        Schema::table('order_driver', fn (Blueprint $table) => $table->dropColumn('revisi'));
    }
};
