<?php

namespace App\Events;

use App\Models\Kunjungan;
use App\Models\Puskesmas;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Sinyal bagi layar ruang tunggu bahwa ada panggilan baru. Sengaja tanpa isi: nomor dan nama
 * pasien diambil layar lewat tautan bertokennya, tidak dikirim lewat WebSocket.
 */
class PanggilanAntrean implements ShouldBroadcastNow
{
    public function __construct(private readonly string $token) {}

    /** Nama saluran diturunkan dari token layar, jadi tidak bisa ditebak puskesmas lain. */
    public static function saluran(string $token): string
    {
        return 'layar.'.hash('sha256', $token);
    }

    /** Kegagalan siaran (Reverb mati) hanya dicatat di log; layar tetap memeriksa berkala. */
    public static function siarkan(Kunjungan $kunjungan): void
    {
        $token = Puskesmas::whereKey($kunjungan->getAttribute('puskesmas_id'))->value('layar_token');

        if ($token) {
            rescue(fn () => event(new self($token)));
        }
    }

    public function broadcastOn(): Channel
    {
        return new Channel(self::saluran($this->token));
    }

    public function broadcastAs(): string
    {
        return 'panggilan';
    }

    /** @return array<string, never> */
    public function broadcastWith(): array
    {
        return [];
    }
}
