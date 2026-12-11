<?php

namespace App\Support;

use App\Models\User;
use Carbon\Carbon;

/**
 * Penyimpanan profil pelapor mobile secara persisten tanpa mengubah skema
 * tabel `users` Web RSAB (zero extra DB migrations).
 *
 * Disimpan per-akun pada `storage/app/mobile_profiles/user_{id}.json`
 * (terisolasi ke `storage/framework/testing/mobile_profiles/` saat unit test)
 * sehingga tahan terhadap `php artisan cache:clear` maupun restart server.
 */
class MobileProfileStore
{
    private static function directory(): string
    {
        if (app()->runningUnitTests()) {
            return storage_path('framework/testing/mobile_profiles');
        }

        return storage_path('app/mobile_profiles');
    }

    private static function filePath(int $userId): string
    {
        return self::directory() . DIRECTORY_SEPARATOR . "user_{$userId}.json";
    }

    /**
     * @return array{
     *   jenis_pelapor: string,
     *   unit_kerja: string,
     *   ruangan: string,
     *   no_telepon: string,
     *   extension: string,
     *   updated_at: ?string
     * }
     */
    public static function get(User $user): array
    {
        $defaults = [
            'jenis_pelapor' => 'Internal',
            'unit_kerja' => '',
            'ruangan' => '',
            'no_telepon' => '',
            'extension' => '',
            'previous_names' => [],
            'updated_at' => null,
        ];

        $userId = (int) ($user->id ?? 0);
        if ($userId <= 0) {
            return $defaults;
        }

        $path = self::filePath($userId);
        if (!is_file($path)) {
            return $defaults;
        }

        try {
            $raw = @file_get_contents($path);
            if ($raw === false || trim($raw) === '') {
                return $defaults;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return $defaults;
            }

            $jenis = trim((string) ($decoded['jenis_pelapor'] ?? 'Internal'));
            if (!in_array($jenis, ['Internal', 'External'], true)) {
                $jenis = 'Internal';
            }

            $prevRaw = is_array($decoded['previous_names'] ?? null) ? $decoded['previous_names'] : [];
            $prevNames = array_values(array_unique(array_filter(
                array_map(static fn ($v) => trim((string) $v), $prevRaw),
                static fn ($v) => $v !== ''
            )));

            return [
                'jenis_pelapor' => $jenis,
                'unit_kerja' => trim((string) ($decoded['unit_kerja'] ?? '')),
                'ruangan' => trim((string) ($decoded['ruangan'] ?? '')),
                'no_telepon' => trim((string) ($decoded['no_telepon'] ?? '')),
                'extension' => trim((string) ($decoded['extension'] ?? '')),
                'previous_names' => array_slice($prevNames, 0, 10),
                'updated_at' => isset($decoded['updated_at']) ? (string) $decoded['updated_at'] : null,
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }

    /**
     * Simpan (merge) atribut profil pelapor ke file JSON persisten.
     *
     * @param array<string, mixed> $input
     * @return array{
     *   jenis_pelapor: string,
     *   unit_kerja: string,
     *   ruangan: string,
     *   no_telepon: string,
     *   extension: string,
     *   updated_at: ?string
     * }
     */
    public static function save(User $user, array $input): array
    {
        $userId = (int) ($user->id ?? 0);
        $current = self::get($user);
        if ($userId <= 0) {
            return $current;
        }

        $merged = $current;
        if (array_key_exists('jenis_pelapor', $input) && $input['jenis_pelapor'] !== null) {
            $jenis = trim((string) $input['jenis_pelapor']);
            if (in_array($jenis, ['Internal', 'External'], true)) {
                $merged['jenis_pelapor'] = $jenis;
            }
        }
        foreach (['unit_kerja', 'ruangan', 'no_telepon', 'extension'] as $field) {
            if (array_key_exists($field, $input) && $input[$field] !== null) {
                $merged[$field] = trim((string) $input[$field]);
            }
        }
        $prevNames = is_array($merged['previous_names'] ?? null) ? $merged['previous_names'] : [];
        if (array_key_exists('previous_name', $input) && $input['previous_name'] !== null) {
            $oldName = trim((string) $input['previous_name']);
            if ($oldName !== '' && !in_array($oldName, $prevNames, true)) {
                array_unshift($prevNames, $oldName);
            }
        }
        $merged['previous_names'] = array_values(array_slice(array_unique($prevNames), 0, 10));
        $merged['updated_at'] = Carbon::now()->toIso8601String();

        $dir = self::directory();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $encoded = json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($encoded !== false) {
            @file_put_contents(self::filePath($userId), $encoded, LOCK_EX);
        }

        return $merged;
    }

    public static function forget(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }
        $path = self::filePath($userId);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Profil pelapor dianggap lengkap bila nama, nomor telepon, dan unit/ruangan terisi.
     * Staf IT (Admin/Teknisi) tidak wajib mengisi form data diri pelapor.
     *
     * @param array{jenis_pelapor?: string, unit_kerja?: string, ruangan?: string, no_telepon?: string, extension?: string} $stored
     */
    public static function isCompleted(User $user, array $stored): bool
    {
        if (MobileRoles::isStaff($user)) {
            return true;
        }

        $name = trim(MobileRoles::cleanDisplayName((string) ($user->name ?? '')));
        $phone = trim((string) ($stored['no_telepon'] ?? ''));
        $unit = trim((string) ($stored['unit_kerja'] ?? ''));
        $ruangan = trim((string) ($stored['ruangan'] ?? ''));

        return $name !== '' && $phone !== '' && ($unit !== '' || $ruangan !== '');
    }

    /**
     * Daftar seluruh alias identitas (lowercase) milik user untuk pencocokan kepemilikan tiket
     * (`name`, `cleanDisplayName(name)`, `username`, serta `previous_names` sebelum ubah profil).
     * Zero DB migration: menjaga tiket lama tetap terhubung meski user mengganti nama profil.
     *
     * @return list<string>
     */
    public static function identityNamesForUser(User $user): array
    {
        $stored = self::get($user);
        $candidates = [
            (string) ($user->name ?? ''),
            MobileRoles::cleanDisplayName((string) ($user->name ?? '')),
            (string) ($user->username ?? ''),
            ...(is_array($stored['previous_names'] ?? null) ? $stored['previous_names'] : []),
        ];

        $normalized = [];
        foreach ($candidates as $raw) {
            $clean = mb_strtolower(trim((string) $raw));
            if ($clean !== '' && !in_array($clean, $normalized, true)) {
                $normalized[] = $clean;
            }
        }

        return $normalized;
    }

    /**
     * Cari user_id yang memiliki nama lama (`previous_names`) cocok dengan $nameLower.
     * Dipakai oleh HelpdeskNotifier agar notifikasi tiket lama tetap terkirim setelah ubah nama profil.
     *
     * @return list<int>
     */
    public static function findUserIdsByPreviousName(string $nameLower): array
    {
        $needle = mb_strtolower(trim($nameLower));
        if ($needle === '' || $needle === '-') {
            return [];
        }

        $dir = self::directory();
        if (!is_dir($dir)) {
            return [];
        }

        $matchedIds = [];
        $files = @glob($dir . DIRECTORY_SEPARATOR . 'user_*.json') ?: [];
        foreach ($files as $file) {
            if (!preg_match('/user_(\d+)\.json$/', basename($file), $m)) {
                continue;
            }
            $raw = @file_get_contents($file);
            if ($raw === false || $raw === '') {
                continue;
            }
            $decoded = json_decode($raw, true);
            $prev = is_array($decoded['previous_names'] ?? null) ? $decoded['previous_names'] : [];
            foreach ($prev as $p) {
                if (mb_strtolower(trim((string) $p)) === $needle) {
                    $matchedIds[] = (int) $m[1];
                    break;
                }
            }
        }

        return array_values(array_unique($matchedIds));
    }
}
