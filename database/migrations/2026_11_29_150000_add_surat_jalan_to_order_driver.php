<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_driver', function (Blueprint $table) {
            $table->string('nomor_surat', 100)->nullable();
            $table->string('surat_jalan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_driver', fn (Blueprint $table) => $table->dropColumn(['nomor_surat', 'surat_jalan']));
    }
};
