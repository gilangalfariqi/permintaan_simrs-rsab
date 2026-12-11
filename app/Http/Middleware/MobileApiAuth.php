<?php

namespace App\Http\Middleware;

use App\Support\MobileTokenManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware autentikasi Bearer token untuk semua pengguna aktif (pelapor, teknisi, admin).
 */
class MobileApiAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $user = MobileTokenManager::verify($token);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi tidak valid atau telah berakhir. Silakan login kembali.',
                'data' => null,
                'meta' => null,
            ], 401);
        }

        $request->setUserResolver(static fn () => $user);

        return $next($request);
    }
}
