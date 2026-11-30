<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lamaran', function (Blueprint $table) {
            $table->string('pas_foto')->nullable()->change();
            $table->string('ktp')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('lamaran', function (Blueprint $table) {
            $table->string('pas_foto')->nullable(false)->change();
            $table->string('ktp')->nullable(false)->change();
        });
    }
};
