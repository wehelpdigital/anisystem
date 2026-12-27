<?php

namespace App\Http\Middleware;

use App\Support\Mobile\Mobile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The farm the phone app's member chose, put where the website keeps it (WorkerContext). */
class MobileFarm
{
    public function handle(Request $request, Closure $next): Response
    {
        // Only a farm this member holds a grant for is honoured: WorkerContext checks the id against their grants.
        if (Mobile::on($request) && ctype_digit((string) $request->header('X-Farm'))) {
            $request->session()->put('activeBossId', (int) $request->header('X-Farm'));
        }

        return $next($request);
    }
}
