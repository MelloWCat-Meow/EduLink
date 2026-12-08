<?php

namespace App\Http\Middleware;

use App\Support\ModeQa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every /qa route answers 404 unless Mode QA is on (see ModeQa).
 */
class PastikanModeQa
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(ModeQa::aktif(), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
