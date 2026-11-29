<?php

use App\Models\Karyawan;
use App\Services\KelayakanLamaran;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kunci_nik_rekrutmen', function (Blueprint $table) {
            $table->char('kunci', 64)->primary();
        });
        Schema::table('lamaran', function (Blueprint $table) {
            $table->string('status_sebelum_ditutup', 20)->nullable();
        });
        Karyawan::aktif()->with('lamaran')->chunkById(200, function ($daftar) {
            foreach ($daftar as $pegawai) {
                KelayakanLamaran::tutupLamaranLain($pegawai);
            }
        });
    }

    public function down(): void
    {
        DB::table('lamaran')->where('status', 'ditutup')->whereNotNull('status_sebelum_ditutup')
            ->update(['status' => DB::raw('status_sebelum_ditutup')]);
        Schema::table('lamaran', fn (Blueprint $table) => $table->dropColumn('status_sebelum_ditutup'));
        Schema::dropIfExists('kunci_nik_rekrutmen');
    }
};
