<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('order_driver')]
#[Fillable(['karyawan_id', 'dibuat_oleh', 'pemberi_instruksi', 'instruksi', 'nomor_surat', 'surat_jalan', 'tujuan', 'berangkat'])]
class OrderDriver extends Model
{
    public function bukti(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(KegiatanAbsensi::class)->orderBy('id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }
}
