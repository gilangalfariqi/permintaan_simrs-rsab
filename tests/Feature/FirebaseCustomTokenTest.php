<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\FirebaseCustomTokenIssuer;
use App\Support\MobileTokenManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FirebaseCustomTokenTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(int $roleId = 0, int $isTeknisi = 0): array
    {
        $suffix = uniqid();
        $user = User::create([
            'name' => "Firebase User {$suffix}",
            'username' => "fb_{$suffix}",
            'email' => "fb_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => $roleId,
            'is_teknisi' => $isTeknisi,
            'is_active' => 1,
            'is_on_duty' => false,
        ]);

        return [$user, MobileTokenManager::issue($user)['token']];
    }

    public function test_firebase_token_endpoint_requires_auth_and_handles_unconfigured_gracefully(): void
    {
        Config::set('firebase.enabled', false);
        Config::set('firebase.credentials', '');

        $this->postJson('/api/v1/auth/firebase-token')->assertStatus(401);

        [$user, $token] = $this->makeUser(0, 0);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/firebase-token')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.configured', false);

        // Login tetap berjalan normal meski Firebase belum dikonfigurasi.
        $this->postJson('/api/v1/login', [
            'username' => $user->username,
            'password' => 'Secret#123',
        ])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.firebase_custom_token', null);
    }

    public function test_firebase_custom_token_mints_valid_rs256_jwt_when_configured(): void
    {
        $tmpCnf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'openssl_test_' . uniqid() . '.cnf';
        file_put_contents($tmpCnf, "[req]\ndistinguished_name = dn\n[dn]\n");

        $keyPair = openssl_pkey_new([
            'config' => $tmpCnf,
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($keyPair);

        openssl_pkey_export($keyPair, $privateKeyPem, null, ['config' => $tmpCnf]);
        $details = openssl_pkey_get_details($keyPair);
        $publicKeyPem = $details['key'];
        @unlink($tmpCnf);

        $tmpFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'firebase_sa_' . uniqid() . '.json';
        file_put_contents($tmpFile, json_encode([
            'type' => 'service_account',
            'project_id' => 'simrs-rsab-dev',
            'client_email' => 'firebase-adminsdk@simrs-rsab-dev.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
        ]));

        try {
            Config::set('firebase.enabled', true);
            Config::set('firebase.project_id', 'simrs-rsab-dev');
            Config::set('firebase.credentials', $tmpFile);
            Config::set('firebase.token_ttl_seconds', 1800);

            $this->assertTrue(FirebaseCustomTokenIssuer::isConfigured());

            [$adminTech, $token] = $this->makeUser(1, 1);

            $res = $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/v1/auth/firebase-token')
                ->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.configured', true)
                ->assertJsonPath('data.uid', (string) $adminTech->id)
                ->assertJsonPath('data.project_id', 'simrs-rsab-dev');

            $jwt = (string) $res->json('data.firebase_custom_token');
            $parts = explode('.', $jwt);
            $this->assertCount(3, $parts);

            [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
            $signature = base64_decode(strtr($encodedSignature, '-_', '+/'));
            $verified = openssl_verify(
                "{$encodedHeader}.{$encodedPayload}",
                $signature,
                $publicKeyPem,
                OPENSSL_ALGO_SHA256
            );
            $this->assertSame(1, $verified, 'RS256 signature must verify with public key');

            $payload = json_decode(base64_decode(strtr($encodedPayload, '-_', '+/')), true);
            $this->assertSame((string) $adminTech->id, $payload['uid']);
            $this->assertSame('firebase-adminsdk@simrs-rsab-dev.iam.gserviceaccount.com', $payload['iss']);
            $this->assertSame('https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit', $payload['aud']);
            $this->assertTrue($payload['claims']['is_admin']);
            $this->assertTrue($payload['claims']['is_teknisi']);
            $this->assertSame($adminTech->username, $payload['claims']['username']);
        } finally {
            @unlink($tmpFile);
        }
    }
}
