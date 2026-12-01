<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One address for every page (2026-10-07): www.anee.io answered with the
 * same pages as anee.io, so a crawler saw every page twice. Any www. host
 * is sent, for good, to the same path on the bare domain.
 *
 * The front controller in the address is the same trap (2026-11-29, Search
 * Console: "Duplicate, Google chose different canonical than user", 132
 * pages): /index.php/pests/leafminer answered 200 with the same page, and
 * every link and the canonical on it were built under /index.php too, so one
 * such address led a crawler to all the others. Any address that starts with
 * /index.php is sent, for good, to the same path without it.
 *
 * The same goes for two more spellings of one page (2026-12-01, Search
 * Console "Crawled, currently not indexed"): /pests/ and //pests answered 200
 * with the /pests page. A path that ends in a slash, or holds two slashes in a
 * row, is sent to the plain path. Only the path is touched, never the query
 * (?read=/crop-varieties/x keeps its slashes).
 */
class DropWww
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }
        $host = strtolower((string) $request->getHost());
        $uri = (string) $request->getRequestUri();
        $bare = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        $cut = strpos($uri, '?');
        $path = $cut === false ? $uri : substr($uri, 0, $cut);
        $query = $cut === false ? '' : substr($uri, $cut);
        $path = preg_replace('#^/index\.php(?=/|$)#i', '', $path);
        $path = preg_replace('#/{2,}#', '/', $path);
        $path = rtrim($path, '/');
        $clean = ($path === '' ? '/' : $path) . $query;
        if ($bare !== $host || $clean !== $uri) {
            return redirect()->to($request->getScheme() . '://' . $bare . $clean, 301);
        }

        return $next($request);
    }
}
