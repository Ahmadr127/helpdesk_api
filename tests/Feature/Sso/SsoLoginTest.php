<?php

namespace Tests\Feature\Sso;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

class SsoLoginTest extends TestCase
{
    use RefreshDatabase;
    use SeedsAccessControl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();

        config([
            'services.sso.base_url' => 'http://sso.test',
            'services.sso.client_id' => 'client-id',
            'services.sso.client_secret' => 'client-secret',
            'services.sso.redirect_uri' => 'http://localhost/auth/sso-callback',
            'services.sso.sync_enabled' => false,
            'services.sso.default_role' => 'user',
        ]);
    }

    protected function makeUser(array $attributes): User
    {
        return User::create(array_merge([
            'name' => 'User Test',
            'username' => 'user.test',
            'email' => 'user.test@example.com',
            'password' => 'secret',
            'role' => 'user',
            'status' => 1,
        ], $attributes));
    }

    public function test_api_sso_login_user_lama_mempertahankan_role_dan_nik_lokal(): void
    {
        $local = $this->makeUser([
            'name' => 'Local User',
            'username' => 'local.user',
            'email' => 'local@example.com',
            'role' => 'ipsrs',
            'nik' => '999888',
            'sso_id' => 10,
            'sso_sync_version' => 2,
        ]);

        Http::fake([
            'http://sso.test/api/user' => Http::response([
                'data' => [
                    'id' => 10,
                    'name' => 'SSO User',
                    'nik' => null,
                    'username' => null,
                    'email' => 'local@example.com',
                    'password' => bcrypt('secret'),
                    'role' => 'admin',
                    'sync_version' => 3,
                ],
            ]),
        ]);

        $response = $this->postJson('/api/sso-login', ['access_token' => 'valid-token']);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertNotEmpty($response->json('data.token'));

        $local->refresh();
        $this->assertSame('ipsrs', $local->role);
        $this->assertSame('999888', $local->nik);
        $this->assertSame(3, (int) $local->sso_sync_version);
    }

    public function test_api_sso_login_user_baru_tanpa_nik_dapat_role_default(): void
    {
        Http::fake([
            'http://sso.test/api/user' => Http::response([
                'data' => [
                    'id' => 20,
                    'name' => 'SSO Baru',
                    'nik' => null,
                    'username' => null,
                    'email' => 'baru@example.com',
                    'role' => 'admin',
                    'sync_version' => 1,
                ],
            ]),
        ]);

        $response = $this->postJson('/api/sso-login', ['access_token' => 'valid-token']);

        $response->assertOk()->assertJsonPath('success', true);

        $created = User::where('sso_id', 20)->first();
        $this->assertNotNull($created);
        $this->assertSame('baru@example.com', $created->email);
        $this->assertSame('user', $created->role);
        $this->assertNull($created->nik);
        $this->assertSame(1, (int) $created->status);
        $this->assertNotNull($created->email_verified_at);
    }

    public function test_api_sso_login_menolak_user_nonaktif(): void
    {
        $local = $this->makeUser([
            'username' => 'nonaktif',
            'email' => 'nonaktif@example.com',
            'status' => 0,
            'sso_id' => 30,
        ]);

        Http::fake([
            'http://sso.test/api/user' => Http::response([
                'data' => [
                    'id' => 30,
                    'name' => 'Nonaktif',
                    'nik' => '123',
                    'username' => 'nonaktif',
                    'email' => 'nonaktif@example.com',
                ],
            ]),
        ]);

        $this->postJson('/api/sso-login', ['access_token' => 'valid-token'])
            ->assertStatus(403);

        $local->refresh();
        $this->assertSame(0, (int) $local->status);
    }

    public function test_api_sso_login_menangani_connection_exception(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection refused');
        });

        $this->postJson('/api/sso-login', ['access_token' => 'valid-token'])
            ->assertStatus(500)
            ->assertJsonPath('message', 'SSO server is unreachable. Connection refused.');
    }

    public function test_web_callback_sso_user_lama_mempertahankan_role_lokal_dan_bisa_login(): void
    {
        $local = $this->makeUser([
            'name' => 'Web Local',
            'username' => 'weblocal',
            'email' => 'weblocal@example.com',
            'role' => 'admin',
            'nik' => '777',
            'sso_id' => 40,
            'status' => 1,
        ]);

        Http::fake([
            'http://sso.test/oauth/token' => Http::response(['access_token' => 'sso-token']),
            'http://sso.test/api/user' => Http::response([
                'data' => [
                    'id' => 40,
                    'name' => 'Web Local SSO',
                    'nik' => null,
                    'username' => 'weblocal',
                    'email' => 'weblocal@example.com',
                    'password' => bcrypt('secret'),
                    'role' => 'user',
                    'sync_version' => 4,
                ],
            ]),
        ]);

        $response = $this->get('/auth/sso-callback?code=abc123');
        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($local);

        $local->refresh();
        // Role admin lokal tidak boleh turun/berubah mengikuti role SSO.
        $this->assertSame('admin', $local->role);
        $this->assertSame('777', $local->nik);
        $this->assertSame(4, (int) $local->sso_sync_version);
    }

    public function test_web_callback_menolak_user_nonaktif(): void
    {
        $local = $this->makeUser([
            'username' => 'webnonaktif',
            'email' => 'webnonaktif@example.com',
            'status' => 0,
            'sso_id' => 41,
        ]);

        Http::fake([
            'http://sso.test/oauth/token' => Http::response(['access_token' => 'sso-token']),
            'http://sso.test/api/user' => Http::response([
                'data' => [
                    'id' => 41,
                    'name' => 'Web Nonaktif',
                    'nik' => '888',
                    'username' => 'webnonaktif',
                    'email' => 'webnonaktif@example.com',
                ],
            ]),
        ]);

        $this->get('/auth/sso-callback?code=abc123')->assertRedirect('/login');
        $this->assertGuest();
    }
}
