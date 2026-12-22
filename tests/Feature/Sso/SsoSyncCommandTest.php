<?php

namespace Tests\Feature\Sso;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

class SsoSyncCommandTest extends TestCase
{
    use RefreshDatabase;
    use SeedsAccessControl;

    protected array $captured = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        Cache::flush();
        $this->captured = [];

        config([
            'services.sso.base_url' => 'http://sso.test',
            'services.sso.client_id' => 'client-id',
            'services.sso.client_secret' => 'client-secret',
            'services.sso.sync_enabled' => true,
            'services.sso.default_role' => 'user',
        ]);
    }

    protected function fakeSso(array $results, array $pullData = []): void
    {
        Http::fake([
            'http://sso.test/oauth/token' => Http::response([
                'access_token' => 'token-abc',
                'expires_in' => 3600,
            ]),
            'http://sso.test/api/sync/reconcile' => function (ClientRequest $request) use ($results, $pullData) {
                $this->captured[] = $request->data();

                return Http::response([
                    'results' => $results,
                    'data' => $pullData,
                    'meta' => ['next_cursor' => 'cursor-next', 'has_more' => false],
                ]);
            },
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

    public function test_push_tanpa_role_nik_apa_adanya_dan_baris_invalid_dilewati(): void
    {
        $valid = $this->makeUser([
            'name' => 'Valid User',
            'username' => 'valid.user',
            'email' => 'valid@example.com',
            'role' => 'ipsrs',
            'nik' => null,
        ]);

        $this->makeUser(['name' => 'No Username', 'username' => null, 'email' => 'nouser@example.com']);
        $this->makeUser(['name' => 'Bad Email', 'username' => 'bad.email', 'email' => 'not-an-email']);
        $this->makeUser(['name' => '', 'username' => 'empty.name', 'email' => 'empty.name@example.com']);

        $this->fakeSso([
            [
                'index' => 0,
                'operation' => 'create',
                'status' => 'succeeded',
                'code' => 'created',
                'data' => [
                    'sso_id' => 77,
                    'sync_version' => 1,
                    'name' => 'Valid User',
                    'nik' => '123456',
                    'username' => 'valid.user',
                    'email' => 'valid@example.com',
                    'role' => ['name' => 'admin'],
                    'deleted_at' => null,
                ],
            ],
        ]);

        $this->artisan('sso:sync')->assertSuccessful();

        $this->assertCount(1, $this->captured);
        $push = $this->captured[0]['push'];
        $this->assertCount(1, $push);
        $this->assertArrayNotHasKey('role', $push[0]['data']);
        $this->assertArrayNotHasKey('password', $push[0]['data']);
        $this->assertNull($push[0]['data']['nik']);
        $this->assertNull($push[0]['sso_id']);
        $this->assertNull($push[0]['base_version']);

        $valid->refresh();
        $this->assertSame(77, (int) $valid->sso_id);
        $this->assertSame('123456', $valid->nik);
        $this->assertSame(1, (int) $valid->sso_sync_version);
        // Role lokal tidak boleh tertimpa role dari SSO.
        $this->assertSame('ipsrs', $valid->role);
    }

    public function test_konflik_tidak_menimpa_data_lokal_dan_dikecualikan_dari_pull(): void
    {
        $local = $this->makeUser([
            'name' => 'Local Nine',
            'username' => 'nine',
            'email' => 'nine@example.com',
            'role' => 'ipsrs',
            'nik' => '999',
            'sso_id' => 9,
            'sso_sync_version' => 3,
        ]);

        $this->fakeSso(
            [[
                'index' => 0,
                'operation' => 'update',
                'status' => 'conflict',
                'code' => 'conflict',
                'details' => ['code' => 'conflict', 'conflict_id' => 123],
            ]],
            [[
                'sso_id' => 9,
                'sync_version' => 4,
                'name' => 'Server Nine',
                'nik' => '999',
                'username' => 'nine',
                'email' => 'server-nine@example.com',
                'deleted_at' => null,
            ]]
        );

        $this->artisan('sso:sync')->assertSuccessful();

        $local->refresh();
        $this->assertSame('Local Nine', $local->name);
        $this->assertSame('nine@example.com', $local->email);
        $this->assertSame(3, (int) $local->sso_sync_version);
        $this->assertSame('ipsrs', $local->role);

        $lastAt = Carbon::parse(Cache::get('sso_sync_last_at'));
        $this->assertTrue($lastAt->gt(now()->subMinutes(5)), 'sso_sync_last_at tidak boleh mundur ke masa lalu.');
    }

    public function test_item_gagal_tidak_mundurkan_jendela_global_dan_diretry_per_id(): void
    {
        $local = $this->makeUser([
            'name' => 'Fail Twelve',
            'username' => 'fail12',
            'email' => 'fail12@example.com',
            'sso_id' => 12,
            'sso_sync_version' => 5,
        ]);
        DB::table('users')->where('id', $local->id)->update(['updated_at' => now()->subDays(3)]);

        $this->fakeSso([[
            'index' => 0,
            'operation' => 'update',
            'status' => 'failed',
            'code' => 'validation_failed',
            'message' => 'Data tidak valid.',
        ]]);

        $this->artisan('sso:sync')->assertSuccessful();

        $lastAt = Carbon::parse(Cache::get('sso_sync_last_at'));
        $this->assertTrue($lastAt->gt(now()->subMinutes(5)), 'sso_sync_last_at tidak boleh di-rewind ke item gagal lama.');

        $retry = Cache::get('sso_sync_retry_ids');
        $this->assertIsArray($retry);
        $this->assertSame(1, $retry[$local->id]['attempts']);
        $this->assertGreaterThan(now()->timestamp, $retry[$local->id]['next_at']);

        // Siklus berikutnya sebelum backoff: item tidak dipush ulang.
        $this->captured = [];
        $this->artisan('sso:sync')->assertSuccessful();
        $this->assertCount(1, $this->captured);
        $this->assertSame([], $this->captured[0]['push']);
    }

    public function test_pull_mengadopsi_user_lokal_belum_tertaut_dan_user_baru_dapat_role_default(): void
    {
        $local = $this->makeUser([
            'name' => 'Local Adopt',
            'username' => 'adopt.me',
            'email' => 'adopt.local@example.com',
            'role' => 'ipsrs',
            'nik' => null,
        ]);

        $this->fakeSso(
            [[
                'index' => 0,
                'operation' => 'update',
                'status' => 'succeeded',
                'code' => 'linked',
                'data' => [
                    'sso_id' => 55,
                    'sync_version' => 2,
                    'name' => 'Server Adopt',
                    'nik' => '555',
                    'username' => 'adopt.me',
                    'email' => 'adopt.server@example.com',
                    'deleted_at' => null,
                ],
            ]],
            [[
                'sso_id' => 56,
                'sync_version' => 1,
                'name' => 'New Remote',
                'nik' => null,
                'username' => 'new.remote',
                'email' => 'new.remote@example.com',
                'role' => 'admin',
                'deleted_at' => null,
            ]]
        );

        $this->artisan('sso:sync')->assertSuccessful();

        $local->refresh();
        $this->assertSame(55, (int) $local->sso_id);
        $this->assertSame('555', $local->nik);
        $this->assertSame('adopt.server@example.com', $local->email);
        $this->assertSame(2, (int) $local->sso_sync_version);
        // Baris hasil adopsi mempertahankan role lokalnya.
        $this->assertSame('ipsrs', $local->role);

        $created = User::where('sso_id', 56)->first();
        $this->assertNotNull($created);
        $this->assertSame('user', $created->role);
        $this->assertNull($created->nik);
        $this->assertSame(1, (int) $created->status);
        $this->assertNotNull($created->email_verified_at);
    }

    public function test_pull_user_ssos_lain_dengan_username_sama_tidak_membajak_baris_lokal(): void
    {
        $existing = $this->makeUser([
            'name' => 'Existing',
            'username' => 'same.name',
            'email' => 'existing@example.com',
            'sso_id' => 55,
            'sso_sync_version' => 1,
        ]);

        $this->fakeSso([], [[
            'sso_id' => 56,
            'sync_version' => 1,
            'name' => 'Other Remote',
            'nik' => '565656',
            'username' => 'same.name',
            'email' => 'other@example.com',
            'deleted_at' => null,
        ]]);

        $this->artisan('sso:sync')->assertSuccessful();

        $existing->refresh();
        $this->assertSame(55, (int) $existing->sso_id);
        $this->assertSame('Existing', $existing->name);

        $created = User::where('sso_id', 56)->first();
        $this->assertNotNull($created);
        $this->assertNotSame($existing->id, $created->id);
        $this->assertSame('same.name_sso_56', $created->username);
        $this->assertSame('other@example.com', $created->email);
    }
}
