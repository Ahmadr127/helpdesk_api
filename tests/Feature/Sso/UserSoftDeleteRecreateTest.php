<?php

namespace Tests\Feature\Sso;

use App\Models\Department;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

class UserSoftDeleteRecreateTest extends TestCase
{
    use RefreshDatabase;
    use SeedsAccessControl;

    protected User $admin;

    protected Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolePermissions();

        $this->department = Department::create(['name' => 'IT', 'code' => 'IT', 'status' => 1]);
        Position::create(['name' => 'Staff', 'code' => 'staff', 'status' => true]);

        $this->admin = User::create([
            'name' => 'Admin IT',
            'username' => 'admin.it',
            'email' => 'admin@example.com',
            'password' => Hash::make('rahasia'),
            'phone' => '0811',
            'position' => 'staff',
            'department' => 'IT',
            'role' => 'admin',
            'status' => 1,
        ]);
    }

    private function makeTrashedUser(array $overrides = []): User
    {
        $user = User::create(array_merge([
            'name' => 'Budi Lama',
            'username' => 'budi',
            'email' => 'budi@example.com',
            'password' => Hash::make('lama123'),
            'phone' => '0812',
            'position' => 'staff',
            'department' => 'IT',
            'role' => 'user',
            'status' => 1,
            'nik' => '3201000000000001',
            'sso_id' => 777,
            'sso_sync_version' => 3,
            'sso_synced_at' => now(),
        ], $overrides));

        $user->delete();

        return $user;
    }

    private function makeActiveUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'User Aktif',
            'username' => 'aktif',
            'email' => 'aktif@example.com',
            'password' => Hash::make('rahasia'),
            'phone' => '0812',
            'position' => 'staff',
            'department' => 'IT',
            'role' => 'user',
            'status' => 1,
        ], $overrides));
    }

    private function adminHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->admin->createToken('test')->plainTextToken];
    }

    private function adminStorePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Budi Baru',
            'username' => 'budi',
            'email' => 'budi.baru@example.com',
            'password' => 'baru123',
            'password_confirmation' => 'baru123',
            'role' => 'user',
            'department' => 'IT',
            'status' => true,
            'phone' => '0813',
            'position' => 'staff',
        ], $overrides);
    }

    public function test_api_admin_store_restores_trashed_user_matched_by_username(): void
    {
        $trashed = $this->makeTrashedUser();

        $response = $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/users', $this->adminStorePayload());

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'User yang sebelumnya dihapus telah dipulihkan dan diperbarui!')
            ->assertJsonPath('data.id', $trashed->id)
            ->assertJsonPath('data.name', 'Budi Baru')
            ->assertJsonPath('data.email', 'budi.baru@example.com');

        $restored = User::withTrashed()->findOrFail($trashed->id);
        $this->assertFalse($restored->trashed());
        $this->assertSame('budi', $restored->username);
        $this->assertSame('budi.baru@example.com', $restored->email);
        $this->assertSame('3201000000000001', $restored->nik);
        $this->assertSame(777, (int) $restored->sso_id);
        $this->assertSame(3, (int) $restored->sso_sync_version);
        $this->assertTrue(Hash::check('baru123', $restored->password));
        $this->assertDatabaseCount('users', 2);
    }

    public function test_api_admin_store_restores_trashed_user_matched_by_email(): void
    {
        $trashed = $this->makeTrashedUser();

        $response = $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/users', $this->adminStorePayload([
                'username' => 'budi.baru',
                'email' => 'budi@example.com',
            ]));

        $response->assertStatus(201)
            ->assertJsonPath('data.id', $trashed->id)
            ->assertJsonPath('message', 'User yang sebelumnya dihapus telah dipulihkan dan diperbarui!');

        $restored = User::withTrashed()->findOrFail($trashed->id);
        $this->assertFalse($restored->trashed());
        $this->assertSame('budi.baru', $restored->username);
        $this->assertSame('budi@example.com', $restored->email);
        $this->assertSame(777, (int) $restored->sso_id);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_api_admin_store_generates_unique_username_against_trashed_rows(): void
    {
        $trashed = $this->makeTrashedUser();

        $response = $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/users', $this->adminStorePayload([
                'username' => null,
                'email' => 'budi@new.example.com',
            ]));

        $response->assertStatus(201)->assertJsonPath('message', 'User berhasil dibuat');
        $this->assertNotSame($trashed->id, $response->json('data.id'));

        $created = User::findOrFail($response->json('data.id'));
        $this->assertSame('budi1', $created->username);
        $this->assertTrue(User::withTrashed()->findOrFail($trashed->id)->trashed());
        $this->assertDatabaseCount('users', 3);
    }

    public function test_api_admin_store_rejects_identity_of_another_active_user(): void
    {
        $this->makeActiveUser(['username' => 'budi', 'email' => 'aktif@example.com']);

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/users', $this->adminStorePayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username']);

        // Email milik user terhapus tidak boleh meloloskan username yang
        // dimiliki user aktif lain (hanya id user terhapus yang diabaikan).
        $trashed = $this->makeTrashedUser(['username' => 'budi.lama']);

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/users', $this->adminStorePayload([
                'username' => 'budi',
                'email' => 'budi@example.com',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username']);

        $this->assertTrue(User::withTrashed()->findOrFail($trashed->id)->trashed());
    }

    public function test_api_admin_update_rejects_identity_of_trashed_user(): void
    {
        $trashed = $this->makeTrashedUser();
        $target = $this->makeActiveUser(['username' => 'target', 'email' => 'target@example.com']);

        $this->withHeaders($this->adminHeaders())
            ->putJson('/api/admin/users/'.$target->id, $this->adminStorePayload([
                'username' => 'budi',
                'email' => 'budi@example.com',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username', 'email']);

        $target->refresh();
        $this->assertSame('target', $target->username);
        $this->assertSame('target@example.com', $target->email);
        $this->assertTrue(User::withTrashed()->findOrFail($trashed->id)->trashed());
    }

    public function test_web_admin_store_restores_trashed_user(): void
    {
        $trashed = $this->makeTrashedUser();

        $response = $this->actingAs($this->admin)->post('/users', $this->adminStorePayload());

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success', 'User yang sebelumnya dihapus telah dipulihkan dan diperbarui!');

        $restored = User::withTrashed()->findOrFail($trashed->id);
        $this->assertFalse($restored->trashed());
        $this->assertSame('budi.baru@example.com', $restored->email);
        $this->assertSame(777, (int) $restored->sso_id);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_api_register_restores_trashed_user_and_resets_role_to_default(): void
    {
        $trashed = $this->makeTrashedUser(['role' => 'admin']);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Budi Daftar Ulang',
            'email' => 'budi@example.com',
            'password' => 'baru123',
            'password_confirmation' => 'baru123',
            'phone' => '0814',
            'position' => 'staff',
            'department' => 'IT',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.id', $trashed->id)
            ->assertJsonPath('data.user.name', 'Budi Daftar Ulang')
            ->assertJsonPath('data.user.role', 'user');
        $this->assertNotEmpty($response->json('data.token'));

        $restored = User::withTrashed()->findOrFail($trashed->id);
        $this->assertFalse($restored->trashed());
        $this->assertSame('budi', $restored->username);
        $this->assertSame('user', $restored->role);
        $this->assertSame(1, (int) $restored->status);
        $this->assertSame(777, (int) $restored->sso_id);
        $this->assertSame('3201000000000001', $restored->nik);
        $this->assertTrue(Hash::check('baru123', $restored->password));
        $this->assertDatabaseCount('users', 2);
    }

    public function test_api_register_generates_unique_username_against_trashed_rows(): void
    {
        $trashed = $this->makeTrashedUser();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Budi Lain',
            'email' => 'budi@new.example.com',
            'password' => 'baru123',
            'password_confirmation' => 'baru123',
            'phone' => '0815',
            'position' => 'staff',
        ]);

        $response->assertStatus(201);

        $created = User::findOrFail($response->json('data.user.id'));
        $this->assertNotSame($trashed->id, $created->id);
        $this->assertSame('budi1', $created->username);
        $this->assertTrue(User::withTrashed()->findOrFail($trashed->id)->trashed());
    }

    public function test_web_register_restores_trashed_user(): void
    {
        $trashed = $this->makeTrashedUser([
            'role' => 'admin',
            'sso_id' => 555,
            'department_id' => $this->department->id,
        ]);

        $response = $this->post('/register', [
            'name' => 'Budi Web',
            'username' => '',
            'email' => 'budi@example.com',
            'phone' => '0816',
            'position' => 'staff',
            'password' => 'baru123',
            'password_confirmation' => 'baru123',
        ]);

        $response->assertRedirect(route('user.dashboard'));

        $restored = User::withTrashed()->findOrFail($trashed->id);
        $this->assertFalse($restored->trashed());
        $this->assertAuthenticatedAs($restored);
        $this->assertSame('budi', $restored->username);
        $this->assertSame('Budi Web', $restored->name);
        $this->assertSame('user', $restored->role);
        $this->assertSame(1, (int) $restored->status);
        $this->assertSame(555, (int) $restored->sso_id);
        $this->assertSame($this->department->id, (int) $restored->department_id);
        $this->assertNull($restored->deleted_at);
        $this->assertTrue(Hash::check('baru123', $restored->password));
        $this->assertDatabaseCount('users', 2);
    }

    public function test_api_profile_update_rejects_email_of_trashed_user(): void
    {
        $trashed = $this->makeTrashedUser();

        $user = $this->makeActiveUser(['username' => 'profile.user', 'email' => 'profile@example.com']);
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson('/api/user/profile', [
                'name' => 'Profile User',
                'email' => 'budi@example.com',
                'phone' => '0817',
                'position' => 'staff',
                'department' => 'IT',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertSame('profile@example.com', $user->fresh()->email);
        $this->assertTrue(User::withTrashed()->findOrFail($trashed->id)->trashed());
    }
}
