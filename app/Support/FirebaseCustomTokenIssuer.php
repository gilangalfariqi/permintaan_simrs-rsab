<?php

namespace App\Support;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Penerbit Firebase Auth Custom Token (RS256 JWT) berbasis Service Account JSON
 * tanpa ketergantungan package eksternal.
 *
 * Spesifikasi resmi Google Identity Toolkit:
 * https://firebase.google.com/docs/auth/admin/create-custom-tokens#create_custom_tokens_using_a_third-party_jwt_library
 */
class FirebaseCustomTokenIssuer
{
    private const AUDIENCE = 'https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit';

    /**
     * Cek apakah konfigurasi Firebase aktif & kredensial Service Account valid.
     */
    public static function isConfigured(): bool
    {
        return self::loadServiceAccount() !== null;
    }

    /**
     * Terbitkan Custom Token untuk user Laravel terautentikasi.
     * Mengembalikan null jika Firebase belum diaktifkan/dikonfigurasi.
     *
     * @return array{token: string, uid: string, project_id: string, expires_at: string}|null
     */
    public static function issueForUser(User $user): ?array
    {
        $sa = self::loadServiceAccount();
        if ($sa === null) {
            return null;
        }

        $now = time();
        $ttl = (int) config('firebase.token_ttl_seconds', 3600);
        $ttl = max(60, min(3600, $ttl));
        $exp = $now + $ttl;

        $uid = (string) $user->id;
        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
        ];
        $payload = [
            'iss' => $sa['client_email'],
            'sub' => $sa['client_email'],
            'aud' => self::AUDIENCE,
            'iat' => $now,
            'exp' => $exp,
            'uid' => $uid,
            'claims' => [
                'role_id' => (int) ($user->role_id ?? 0),
                'is_admin' => MobileRoles::isAdmin($user),
                'is_teknisi' => ((int) ($user->is_teknisi ?? 0)) === 1,
                'username' => (string) $user->username,
            ],
        ];

        $signingInput = self::base64UrlEncode((string) json_encode($header))
            . '.'
            . self::base64UrlEncode((string) json_encode($payload));

        $privateKey = openssl_pkey_get_private($sa['private_key']);
        if ($privateKey === false) {
            Log::warning('FirebaseCustomTokenIssuer: private_key tidak valid.');
            return null;
        }

        $signature = '';
        $ok = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$ok) {
            Log::warning('FirebaseCustomTokenIssuer: gagal menandatangani JWT RS256.');
            return null;
        }

        $jwt = $signingInput . '.' . self::base64UrlEncode($signature);

        return [
            'token' => $jwt,
            'uid' => $uid,
            'project_id' => $sa['project_id'],
            'expires_at' => Carbon::createFromTimestamp($exp)->toIso8601String(),
        ];
    }

    /**
     * @return array{client_email: string, private_key: string, project_id: string}|null
     */
    private static function loadServiceAccount(): ?array
    {
        if (!config('firebase.enabled', false)) {
            return null;
        }

        $rawPath = trim((string) config('firebase.credentials', ''));
        if ($rawPath === '') {
            return null;
        }

        $path = self::resolvePath($rawPath);
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $rawJson = file_get_contents($path);
        if ($rawJson === false) {
            return null;
        }

        $decoded = json_decode($rawJson, true);
        if (!is_array($decoded)) {
            return null;
        }

        $clientEmail = trim((string) ($decoded['client_email'] ?? ''));
        $privateKey = (string) ($decoded['private_key'] ?? '');
        $projectId = trim((string) (config('firebase.project_id') ?: ($decoded['project_id'] ?? '')));

        if ($clientEmail === '' || $privateKey === '' || $projectId === '') {
            return null;
        }

        return [
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'project_id' => $projectId,
        ];
    }

    private static function resolvePath(string $path): string
    {
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1) {
            return $path;
        }

        return base_path($path);
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
