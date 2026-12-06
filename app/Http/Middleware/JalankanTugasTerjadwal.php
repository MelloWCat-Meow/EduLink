<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Fallback for hosts where the scheduler is not running (a single Railway web
 * service): after a response is sent, the scheduled jobs run at most once a
 * minute across all servers. Every job is safe to run more than once, so this
 * does no harm when schedule:work runs as well.
 */
class JalankanTugasTerjadwal
{
    /**
     * Seconds between runs.
     */
    public const JEDA = 60;

    /**
     * The jobs from routes/console.php. lepas-penahanan already runs before
     * each page through LepasPenahananKedaluwarsa.
     */
    public const PERINTAH = ['edulink:jadwal-ulang-kedaluwarsa', 'edulink:konfirmasi-otomatis', 'edulink:pengingat-sesi'];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! Cache::add('edulink:tugas-terjadwal', true, self::JEDA)) {
            return;
        }

        foreach (self::PERINTAH as $perintah) {
            try {
                Artisan::call($perintah);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
