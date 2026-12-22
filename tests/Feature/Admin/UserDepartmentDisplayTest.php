<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

class UserDepartmentDisplayTest extends TestCase
{
    use RefreshDatabase, SeedsAccessControl;

    public function test_users_table_displays_department_name_for_code_and_name_values(): void
    {
        $this->seedRolePermissions();

        Department::create(['name' => 'Maintenance', 'code' => 'UNIT031', 'status' => 1]);
        Department::create(['name' => 'Farmasi', 'code' => 'UNIT021', 'status' => 1]);

        $admin = User::create([
            'name' => 'Admin IT',
            'username' => 'admin.it',
            'email' => 'admin@example.com',
            'password' => Hash::make('rahasia'),
            'phone' => '0811',
            'position' => 'IT',
            'department' => 'IT',
            'role' => 'admin',
            'status' => 1,
        ]);

        User::create([
            'name' => 'User Kode Departemen',
            'username' => 'user.kode',
            'email' => 'kode@example.com',
            'password' => Hash::make('rahasia'),
            'phone' => '0812',
            'position' => 'Staff',
            'department' => 'UNIT031',
            'role' => 'user',
            'status' => 1,
        ]);

        User::create([
            'name' => 'User Nama Departemen',
            'username' => 'user.nama',
            'email' => 'nama@example.com',
            'password' => Hash::make('rahasia'),
            'phone' => '0813',
            'position' => 'Staff',
            'department' => 'Farmasi',
            'role' => 'user',
            'status' => 1,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk()
            ->assertSee('Maintenance')
            ->assertSee('Farmasi')
            ->assertDontSee('Unit031');
    }
}
