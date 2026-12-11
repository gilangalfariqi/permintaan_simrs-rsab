<?php

namespace App\Support;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Manajemen Bearer token mobile berbasis Laravel Sanctum (`personal_access_tokens`).
 *
 * - Token disimpan sebagai hash SHA-256 di database PostgreSQL (multi-instance safe).
 * - Dilengkapi expires_at (TTL 12 jam) dan role abilities (`mobile:admin`, `mobile:teknisi`, `mobile:user`).
 * - Tidak mengganggu autentikasi sesi web (`ceklogin` / `routes/web.php`).
 */
class MobileTokenManager
{
    private const DEFAULT_TTL_HOURS = 12;
    private const TOKEN_NAME = 'mobile-rsab';

    /**
     * Terbitkan Bearer token Laravel Sanctum untuk user aktif.
     *
     * @return array{token: string, token_type: string, expires_at: string}
     */
    public static function issue(User $user, int $ttlHours = self::DEFAULT_TTL_HOURS): array
    {
        $expiresAt = now()->addHours($ttlHours);
        $abilities = self::abilitiesFor($user);
        $newToken = $user->createToken(self::TOKEN_NAME, $abilities, $expiresAt);

        return [
            'token' => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * Verifikasi Bearer token Sanctum dan kembalikan User aktif, atau null jika tidak valid/kedaluwarsa.
     */
    public static function verify(?string $plainToken): ?User
    {
        if (!$plainToken) {
            return null;
        }

        $trimmed = trim($plainToken);
        if ($trimmed === '') {
            return null;
        }

        $accessToken = PersonalAccessToken::findToken($trimmed);
        if (!$accessToken) {
            return null;
        }

        if ($accessToken->expires_at !== null && $accessToken->expires_at->isPast()) {
            $accessToken->delete();
            return null;
        }

        $user = $accessToken->tokenable;
        if (!$user instanceof User || (int) ($user->is_active ?? 0) !== 1) {
            return null;
        }

        $accessToken->forceFill(['last_used_at' => now()])->save();
        $user->withAccessToken($accessToken);

        return $user;
    }

    /**
     * Cabut (revoke) Bearer token Sanctum saat logout.
     */
    public static function revoke(?string $plainToken): void
    {
        if (!$plainToken) {
            return;
        }

        $trimmed = trim($plainToken);
        if ($trimmed === '') {
            return;
        }

        PersonalAccessToken::findToken($trimmed)?->delete();
    }

    /**
     * Cabut seluruh token Sanctum aktif milik user tertentu (mis. saat reset password oleh Admin).
     */
    public static function revokeAllForUser(int $userId): void
    {
        PersonalAccessToken::where('tokenable_type', User::class)
            ->where('tokenable_id', $userId)
            ->delete();
    }

    /**
     * Daftar abilities Sanctum berdasarkan peran akun.
     *
     * @return list<string>
     */
    private static function abilitiesFor(User $user): array
    {
        $abilities = ['mobile:user'];
        if (MobileRoles::isTechnician($user)) {
            $abilities[] = 'mobile:teknisi';
        }
        if (MobileRoles::isAdmin($user)) {
            $abilities[] = 'mobile:admin';
        }

        return $abilities;
    }
}
