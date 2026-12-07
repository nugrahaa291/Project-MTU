<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NotifikasiRekrutmen extends Notification
{
    use Queueable;

    public function __construct(
        public string $judul,
        public string $pesan,
        public array $data = [],
        private ?array $channels = null,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if ($this->channels !== null) {
            return $this->channels;
        }

        return $notifiable instanceof AnonymousNotifiable ? ['mail'] : ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $warna = $this->data['warna'] ?? null;
        $level = match ($warna) {
            'green' => 'success',
            'red' => 'error',
            default => 'info',
        };
        $isAcceptance = $this->judul === 'Lamaran Diterima';
        $actionUrl = route('pelamar.riwayat');

        if ($isAcceptance && isset($this->data['lamaran_id'])) {
            $actionUrl .= '#buat-akun-karyawan-'.$this->data['lamaran_id'];
        }

        $mail = (new MailMessage)
            ->subject($this->judul)
            ->greeting('Yth. '.($notifiable->nama ?? 'Pelamar').',')
            ->line($this->pesan)
            ->salutation('Hormat kami, HRD PT MTU')
            ->level($level)
            ->view(['mail.rekrutmen', 'mail.rekrutmen-text'], [
                'statusLamaran' => $this->data['status'] ?? null,
                'warnaStatus' => $warna,
            ]);

        if (isset($this->data['jadwal'])) {
            if (!empty($this->data['posisi'])) $mail->line('Posisi: '.$this->data['posisi']);
            $mail->line('Jadwal interview (WIB): '.$this->data['jadwal'])
                ->line('Alamat interview: '.$this->data['alamat'])
                ->line('Narahubung: '.$this->data['narahubung']);
        }

        if (isset($this->data['jadwal_kerja'])) {
            $mail->line('Jadwal mulai kerja (WIB): '.$this->data['jadwal_kerja'])
                ->line('Lokasi kerja: '.$this->data['lokasi_kerja'])
                ->line('Narahubung: '.$this->data['narahubung_kerja']);
        }

        return $mail->action(
            $isAcceptance ? 'Buat Akun Karyawan' : 'Lihat Lamaran Saya',
            $actionUrl,
        );
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['judul' => $this->judul, 'pesan' => $this->pesan, ...$this->data];
    }
}
