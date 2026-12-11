<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WebViewOnly
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $allowedHosts = [
            '172.16.111.172',
            '172.16.111.65',
            '172.16.111.136',
            'pelayanan.rsabhk.co.id',
            'permintaan-it.rsabhk.co.id'
        ];

        if (!in_array($request->getHost(), $allowedHosts)) {
            abort(403, 'Host tidak diizinkan.');
        }

        $response = $next($request);

        $response->headers->remove('X-Frame-Options');

        return $response;
    }
}
