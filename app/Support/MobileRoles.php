<?php

namespace App\Support;

use App\Models\User;

/**
 * Pemisahan peran Helpdesk v3:
 * - Admin IT   : role_id > 0 (memiliki akses dashboard, monitoring & master)
 * - Teknisi IT : is_teknisi = 1 (memiliki akses antrean & aksi tiket)
 * - Pelapor    : role_id = 0 dan is_teknisi = 0
 *
 * Keduanya boleh melakukan aksi tiket (staff), tetapi tidak otomatis
 * mendapatkan seluruh menu Admin seperti Monitoring/Master.
 */
class MobileRoles
{
    public static function isAdmin(?User $user): bool
    {
        return $user !== null && (int) ($user->role_id ?? 0) > 0;
    }

    public static function isTechnician(?User $user): bool
    {
        return $user !== null && (int) ($user->is_teknisi ?? 0) === 1;
    }

    public static function isStaff(?User $user): bool
    {
        return self::isAdmin($user) || self::isTechnician($user);
    }

    /**
     * Bersihkan sufiks label peran dalam tanda kurung seperti
     * "(Teknisi IT)", "(TeknisiIT)", "(Unit RS)", "(Mobile)", "(Admin IT)", "(Pelapor)".
     */
    public static function cleanDisplayName(?string $name): string
    {
        $raw = trim((string) ($name ?? ''));
        if ($raw === '') {
            return '';
        }
        $cleaned = preg_replace(
            '/\s*\((?:teknisi(?:\s*it)?|admin(?:\s*it)?|unit(?:\s*rs)?|pelapor|mobile)\)\s*$/iu',
            '',
            $raw
        );
        $cleaned = trim((string) ($cleaned ?? $raw));
        return $cleaned !== '' ? $cleaned : $raw;
    }
}
