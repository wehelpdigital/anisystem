<?php

namespace App\Http\Middleware;

use App\Support\FarmPulse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every save, from the website or the app, moves the farm's mark, so phones looking at that farm read it again. */
class BeatsFarmPulse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        try {
            FarmPulse::after($request, $response->getStatusCode());
        } catch (\Throwable $e) {
            // Never in the way of the save itself.
        }

        return $response;
    }
}
