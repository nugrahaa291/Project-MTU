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
        $mail = (new MailMessage)
            ->subject($this->judul)
            ->greeting('Halo, '.($notifiable->nama ?? 'Pelamar'))
            ->line($this->pesan);

        if (isset($this->data['status'])) {
            $mail->line('Status lamaran: '.$this->data['status']);
        }

        if (isset($this->data['jadwal'])) {
            $mail->line('Jadwal: '.$this->data['jadwal'])
                ->line('Alamat: '.$this->data['alamat'])
                ->line('Narahubung: '.$this->data['narahubung']);
        }

        return $mail->action('Lihat Lamaran Saya', route('pelamar.riwayat'));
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
