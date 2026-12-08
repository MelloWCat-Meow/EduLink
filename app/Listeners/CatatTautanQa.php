<?php

namespace App\Listeners;

use App\Support\ModeQa;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Cache;

/**
 * Mode QA: keeps the latest tutor activation and password reset links that
 * were emailed, so testers find them on /qa instead of in the mail log.
 * Admin reset links are included; Mode QA never runs in production.
 */
class CatatTautanQa
{
    public const KUNCI = 'qa:tautan-terbaru';

    public const BATAS = 10;

    public function handle(MessageSent $event): void
    {
        if (! ModeQa::aktif()) {
            return;
        }

        $isi = html_entity_decode((string) ($event->message->getHtmlBody() ?: $event->message->getTextBody()));

        if (! preg_match_all('~https?://[^\s"\'<>]+/(?:lupa-kata-sandi|aktivasi-tutor)/[^\s"\'<>]+~', $isi, $cocok)) {
            return;
        }

        $kepada = collect($event->message->getTo())->map->getAddress()->implode(', ');
        $baru = collect(array_unique($cocok[0]))->map(fn (string $url): array => [
            'jenis' => str_contains($url, '/aktivasi-tutor/') ? 'Aktivasi tutor' : 'Atur ulang kata sandi',
            'kepada' => $kepada,
            'url' => $url,
            'waktu' => now()->toIso8601String(),
        ]);

        Cache::forever(self::KUNCI, $baru->concat(Cache::get(self::KUNCI, []))->take(self::BATAS)->values()->all());
    }

    /**
     * @return list<array{jenis: string, kepada: string, url: string, waktu: string}>
     */
    public static function terbaru(): array
    {
        return Cache::get(self::KUNCI, []);
    }
}
