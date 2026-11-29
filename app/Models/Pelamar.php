<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Table('pelamar')]
#[Fillable(['nama', 'email', 'password'])]
class Pelamar extends Authenticatable
{
    use Notifiable;

    protected $hidden = ['password', 'google_id'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function karyawanAktif(): bool
    {
        return $this->karyawanAktifTerkait()->exists();
    }

    public function karyawanAktifTerkait(): Builder
    {
        return Karyawan::aktif()->where(function ($query) {
            $query->whereHas('lamaran', fn ($asal) => $asal->where('pelamar_id', $this->id));
            if ($this->user_id) {
                $query->orWhere('user_id', $this->user_id);
            }
        });
    }

    public function sidikPasswordKaryawan(): ?string
    {
        $user = $this->user;
        if (! $user?->isKaryawan() || ! $user->is_active || $user->must_change_password || ! $user->karyawan) {
            return null;
        }

        return hash_hmac('sha256', $user->password, config('app.key'));
    }

    public function lamaran(): HasMany
    {
        return $this->hasMany(Lamaran::class);
    }
}
