<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('catatan_bukti_order')]
#[Fillable(['kegiatan_id', 'user_id', 'aksi', 'pesan', 'lampiran'])]
class CatatanBuktiOrder extends Model
{
    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
