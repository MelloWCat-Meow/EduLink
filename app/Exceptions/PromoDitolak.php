<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A promo code that cannot be used on this order, with the reason the parent sees.
 */
class PromoDitolak extends RuntimeException
{
    public const KODE = 'PROMO_DITOLAK';

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['kode' => self::KODE, 'pesan' => $this->getMessage()], 422);
        }

        return back()
            ->withInput()
            ->withErrors(['kode_promo' => $this->getMessage()])
            ->with('kode_galat', self::KODE);
    }
}
