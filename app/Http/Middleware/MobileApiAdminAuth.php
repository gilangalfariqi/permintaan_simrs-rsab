<?php

namespace App\Http\Middleware;

use App\Support\MobileRoles;
use App\Support\MobileTokenManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MobileApiAdminAuth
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

        if (!MobileRoles::isStaff($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini khusus Admin / Teknisi IT.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        $request->setUserResolver(static fn () => $user);

        return $next($request);
    }
}
