<?php

namespace App\Services\Api;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserService
{
    /**
     * Apakah create() terakhir memulihkan user yang sebelumnya soft-deleted.
     */
    protected bool $lastCreateRestored = false;

    public function wasRestored(): bool
    {
        return $this->lastCreateRestored;
    }

    public function list(array $filters = [], int $perPage = 15)
    {
        $query = User::query();
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $like = (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                    ->orWhere('email', $like, "%{$search}%")
                    ->orWhere('username', $like, "%{$search}%")
                    ->orWhere('phone', $like, "%{$search}%")
                    ->orWhere('department', $like, "%{$search}%")
                    ->orWhere('position', $like, "%{$search}%");
            });
        }
        if (! empty($filters['role'])) {
            $query->where('role', $filters['role']);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['department'])) {
            $deptFilter = $filters['department'];
            // department filter bisa code (UNIT007) atau name (Rawat jalan) — handle keduanya
            $dept = \App\Models\Department::where('code', $deptFilter)->orWhere('name', $deptFilter)->first();
            $deptName = $dept ? $dept->name : $deptFilter;
            $deptCode = $dept ? $dept->code : null;
            $query->where(function ($q) use ($deptFilter, $deptName, $deptCode, $dept) {
                $like = (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') ? 'ilike' : 'like';
                $q->where('department', $like, "%{$deptFilter}%")
                    ->orWhere('department', $like, "%{$deptName}%");
                if ($deptCode) {
                    $q->orWhere('department', $deptCode);
                }
                // juga via department_id jika ada
                if ($dept?->id) {
                    $q->orWhere('department_id', $dept->id);
                }
            });
        }
        if (! empty($filters['position'])) {
            $posFilter = $filters['position'];
            $like = (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') ? 'ilike' : 'like';
            $query->where('position', $like, "%{$posFilter}%");
        }

        return $query->latest()->paginate($perPage);
    }

    public function create(array $data): User
    {
        // User ter-soft-delete dengan username/email/nik sama dipulihkan
        // (restore) dan diperbarui: ID, riwayat, dan sso_id tetap.
        $trashed = User::findTrashedByIdentity(
            $data['username'] ?? null,
            $data['email'] ?? null,
            $data['nik'] ?? null,
        );

        $payload = [
            'name' => $data['name'],
            'username' => $this->resolveUsername($data['email'], $data['username'] ?? null, $trashed?->id),
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'department' => $data['department'],
            'status' => (int) $data['status'],
            'phone' => $data['phone'],
            'position' => $data['position'] ?? null,
        ];

        if ($trashed) {
            $trashed->restore();
            $trashed->update($payload);
            $this->lastCreateRestored = true;

            return $trashed->fresh();
        }

        $this->lastCreateRestored = false;

        return User::create($payload);
    }

    public function update(User $user, array $data): User
    {
        $payload = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'department' => $data['department'],
            'status' => (int) $data['status'],
            'phone' => $data['phone'],
            'position' => $data['position'] ?? null,
        ];
        if (! empty($data['username'])) {
            $payload['username'] = $data['username'];
        } elseif (empty($user->username)) {
            $payload['username'] = $this->resolveUsername($data['email'], null, $user->id);
        }
        if (! empty($data['password'])) {
            $payload['password'] = Hash::make($data['password']);
        }
        $user->update($payload);

        return $user->fresh();
    }

    public function delete(User $user): void
    {
        $user->delete();
    }

    public function dashboardStats(User $user): array
    {
        if ($user->hasPermission('dashboard.it')) {
            $sirs = \App\Models\Pengajuan::query()->sirs();

            return [
                'users' => User::count(),
                'tickets_total' => (clone $sirs)->count(),
                'tickets_open' => (clone $sirs)->where('status', 'open')->count(),
                'tickets_in_progress' => (clone $sirs)->where('status', 'in_progress')->count(),
                'tickets_confirmed' => (clone $sirs)->where('status', 'confirmed')->count(),
                'orders_total' => \App\Models\Pengajuan::query()->umum()->count(),
            ];
        }

        // default user stats
        return [
            'my_tickets' => \App\Models\Pengajuan::query()->sirs()->where('pemohon_id', $user->id)->count(),
            'my_orders' => \App\Models\Pengajuan::query()->umum()->where('pemohon_id', $user->id)->count(),
        ];
    }

    private function resolveUsername(string $email, ?string $wanted, ?int $ignoreId = null): string
    {
        if (! empty($wanted)) {
            return $wanted;
        }

        return User::generateUsernameFromEmail($email, $ignoreId);
    }
}
