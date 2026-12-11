<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\InteractsWithHelpdeskTickets;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\FirebaseCustomTokenIssuer;
use App\Support\HelpdeskTicketRules;
use App\Support\MobileProfileStore;
use App\Support\MobileRoles;
use App\Support\MobileTokenManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    use InteractsWithHelpdeskTickets;

    public function ping(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'API is operational',
            'data' => ['status' => 'ok'],
            'meta' => null,
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $username = trim((string) $request->input('username'));
        $password = (string) $request->input('password');

        $user = User::where('username', $username)
            ->where('is_active', 1)
            ->first();

        if (!$user || !Hash::check($password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah.',
                'data' => null,
                'meta' => null,
            ], 401);
        }

        // Di sistem web RSAB, user aktif pada tabel `users` (role_id / is_teknisi)
        // langsung diarahkan ke /admin/dashboard_komplain.
        $isAdmin = MobileRoles::isAdmin($user);
        $issued = MobileTokenManager::issue($user);
        $firebase = FirebaseCustomTokenIssuer::issueForUser($user);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data' => [
                'id' => $user->id,
                'name' => MobileRoles::cleanDisplayName($user->name),
                'username' => $user->username,
                'email' => $user->email,
                'role_id' => $user->role_id,
                'is_teknisi' => (int) ($user->is_teknisi ?? 0),
                'is_admin' => $isAdmin,
                'is_on_duty' => (bool) ($user->is_on_duty ?? false),
                'profile' => HelpdeskTicketRules::serializeUserProfile($user),
                'token' => $issued['token'],
                'token_type' => $issued['token_type'],
                'expires_at' => $issued['expires_at'],
                'firebase_custom_token' => $firebase['token'] ?? null,
            ],
            'meta' => null,
        ]);
    }

    /**
     * Registrasi akun pengguna / unit RS baru dari halaman Login.
     * Keamanan: role selalu dipaksa pelapor biasa (role_id=0, is_teknisi=0).
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'username' => 'required|string|alpha_dash|min:3|max:50|unique:users,username',
            'email' => 'required|email|max:150|unique:users,email',
            'password' => 'required|string|min:6|max:100',
            'jenis_pelapor' => 'nullable|in:Internal,External',
            'unit_kerja' => 'nullable|string|max:150',
            'ruangan' => 'nullable|string|max:150',
            'no_telepon' => 'nullable|string|max:30',
            'extension' => 'nullable|string|max:30',
        ], [
            'username.unique' => 'Username sudah terdaftar. Silakan gunakan username lain.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.min' => 'Password minimal 6 karakter.',
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'username' => trim($validated['username']),
            'email' => trim($validated['email']),
            'password' => Hash::make($validated['password']),
            // Keamanan: jangan pernah percaya role dari client
            'role_id' => 0,
            'is_teknisi' => 0,
            'is_active' => 1,
            'is_on_duty' => false,
        ]);

        MobileProfileStore::save($user, [
            'jenis_pelapor' => $validated['jenis_pelapor'] ?? 'Internal',
            'unit_kerja' => $validated['unit_kerja'] ?? '',
            'ruangan' => $validated['ruangan'] ?? '',
            'no_telepon' => $validated['no_telepon'] ?? '',
            'extension' => $validated['extension'] ?? '',
        ]);

        $issued = MobileTokenManager::issue($user);
        $firebase = FirebaseCustomTokenIssuer::issueForUser($user);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dibuat.',
            'data' => [
                'id' => $user->id,
                'name' => MobileRoles::cleanDisplayName($user->name),
                'username' => $user->username,
                'email' => $user->email,
                'role_id' => 0,
                'is_teknisi' => 0,
                'is_admin' => false,
                'is_on_duty' => false,
                'profile' => HelpdeskTicketRules::serializeUserProfile($user),
                'qr' => HelpdeskTicketRules::buildOnDutyQrPayload(),
                'token' => $issued['token'],
                'token_type' => $issued['token_type'],
                'expires_at' => $issued['expires_at'],
                'firebase_custom_token' => $firebase['token'] ?? null,
            ],
            'meta' => null,
        ], 201);
    }

    public function logout(Request $request): JsonResponse
    {
        MobileTokenManager::revoke($request->bearerToken());

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
            'data' => null,
            'meta' => null,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $isAdmin = MobileRoles::isAdmin($user);

        return response()->json([
            'success' => true,
            'message' => 'Sesi valid.',
            'data' => [
                'id' => $user->id,
                'name' => MobileRoles::cleanDisplayName($user->name),
                'username' => $user->username,
                'email' => $user->email,
                'role_id' => $user->role_id,
                'is_teknisi' => (int) ($user->is_teknisi ?? 0),
                'is_admin' => $isAdmin,
                'is_on_duty' => (bool) ($user->is_on_duty ?? false),
                'profile' => HelpdeskTicketRules::serializeUserProfile($user),
            ],
            'meta' => null,
        ]);
    }

    /**
     * Terbitkan Firebase Auth Custom Token untuk sesi mobile aktif.
     * Mengembalikan 503 secara aman jika Service Account belum dikonfigurasi.
     */
    public function firebaseToken(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $issued = FirebaseCustomTokenIssuer::issueForUser($user);

        if ($issued === null) {
            return response()->json([
                'success' => false,
                'message' => 'Integrasi Firebase belum diaktifkan di server.',
                'data' => [
                    'configured' => false,
                    'firebase_custom_token' => null,
                ],
                'meta' => null,
            ], 503);
        }

        return response()->json([
            'success' => true,
            'message' => 'Firebase custom token berhasil diterbitkan.',
            'data' => [
                'configured' => true,
                'firebase_custom_token' => $issued['token'],
                'uid' => $issued['uid'],
                'project_id' => $issued['project_id'],
                'expires_at' => $issued['expires_at'],
            ],
            'meta' => null,
        ]);
    }

    public function getProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        return response()->json([
            'success' => true,
            'message' => 'Profil pengguna berhasil dimuat.',
            'data' => HelpdeskTicketRules::serializeUserProfile($user),
            'meta' => null,
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'jenis_pelapor' => 'nullable|in:Internal,External',
            'unit_kerja' => 'nullable|string|max:150',
            'ruangan' => 'nullable|string|max:150',
            'no_telepon' => 'nullable|string|max:30',
            'extension' => 'nullable|string|max:30',
        ]);

        /** @var User $user */
        $user = $request->user();
        $oldName = trim((string) $user->name);
        $newName = trim($validated['name']);
        $user->update([
            'name' => $newName,
        ]);

        $profilePayload = $validated;
        if ($oldName !== '' && strcasecmp($oldName, $newName) !== 0) {
            $profilePayload['previous_name'] = $oldName;
        }
        MobileProfileStore::save($user, $profilePayload);

        return response()->json([
            'success' => true,
            'message' => 'Profil pengguna berhasil disimpan.',
            'data' => HelpdeskTicketRules::serializeUserProfile($user->fresh()),
            'meta' => null,
        ]);
    }
}
