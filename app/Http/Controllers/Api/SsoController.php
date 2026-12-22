<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\UserResource;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SsoController extends BaseApiController
{
    /**
     * Handle SSO Login from Main SSO Token (mobile/app dengan access_token SSO).
     */
    public function loginViaToken(Request $request)
    {
        $request->validate([
            'access_token' => 'required|string',
        ]);

        $ssoBaseUrl = rtrim((string) config('services.sso.base_url', 'http://127.0.0.1:8000'), '/');

        try {
            $response = Http::withToken($request->access_token)
                ->acceptJson()
                ->get($ssoBaseUrl . '/api/user');

            if ($response->failed()) {
                return $this->error('Invalid SSO token or SSO server unreachable.', 401, $response->body());
            }

            $ssoUser = $response->json();
            $ssoUserData = $ssoUser['data'] ?? $ssoUser;

            $ssoId = ! empty($ssoUserData['id']) ? (int) $ssoUserData['id'] : null;
            $nik = ! empty($ssoUserData['nik']) ? trim((string) $ssoUserData['nik']) : null;
            $username = ! empty($ssoUserData['username']) ? trim((string) $ssoUserData['username']) : null;
            $email = ! empty($ssoUserData['email']) ? trim((string) $ssoUserData['email']) : null;
            $syncVersion = isset($ssoUserData['sync_version']) ? (int) $ssoUserData['sync_version'] : null;

            if (! $ssoId && ! $nik && ! $email && ! $username) {
                return $this->error('SSO user does not have any identity (id/nik/email/username). Cannot authenticate.', 422);
            }

            // Cocokkan lokal: sso_id -> nik -> email -> username (termasuk soft-deleted).
            // Fallback identitas hanya untuk baris belum tertaut / sso_id sama agar
            // tidak membajak akun lokal milik user SSO lain.
            $user = $ssoId ? User::withTrashed()->where('sso_id', $ssoId)->first() : null;
            if (! $user) {
                $matchUnlinked = fn (string $column, ?string $value) => ($value !== null && $value !== '')
                    ? User::withTrashed()
                        ->where($column, $value)
                        ->where(fn ($q) => $q->whereNull('sso_id')->when($ssoId, fn ($q2) => $q2->orWhere('sso_id', $ssoId)))
                        ->first()
                    : null;
                $user = $matchUnlinked('nik', $nik) ?? $matchUnlinked('email', $email) ?? $matchUnlinked('username', $username);
            }

            // Akun nonaktif tidak boleh login lewat SSO (konsisten dengan login lokal).
            if ($user && (int) $user->status === 0) {
                return $this->error('Akun anda telah dinonaktifkan. Silahkan hubungi administrator.', 403);
            }

            $attributes = [
                'sso_id' => $ssoId ?: $user?->sso_id,
                'sso_sync_version' => $syncVersion ?? $user?->sso_sync_version,
                'sso_synced_at' => now(),
                'nik' => $nik ?? $user?->nik,
                'name' => ! empty($ssoUserData['name']) ? trim((string) $ssoUserData['name']) : ($user?->name ?? $nik ?? $username ?? ('sso_' . ($ssoId ?: 'user'))),
                'username' => $username ?: ($user?->username ?? $nik ?? ('sso_' . $ssoId)),
                'email' => $email ?: ($user?->email ?? (Str::slug($nik ?? $username ?? ('sso-' . $ssoId)) . '@sso.local')),
            ];

            $ssoPassword = $ssoUserData['password'] ?? null;
            if (is_string($ssoPassword) && $ssoPassword !== '') {
                $attributes['password'] = $ssoPassword;
            }

            // Role TIDAK diambil dari SSO: role dikelola lokal oleh helpdesk.
            // User lama mempertahankan role-nya; user baru mendapat role default lokal.

            if ($user) {
                $attributes['username'] = $this->safeUsername((string) $attributes['username'], $user, $ssoId);
                $attributes['email'] = $this->safeEmail((string) $attributes['email'], $user, $ssoId);

                if (empty($user->email_verified_at)) {
                    $attributes['email_verified_at'] = now();
                }

                if ($user->trashed()) {
                    $user->restore();
                }
                $user->fill($attributes)->save();
            } else {
                if (! $ssoId) {
                    return $this->error('SSO user does not have an ID. Cannot authenticate.', 422);
                }

                if ($this->valueTaken('username', $attributes['username'])) {
                    $attributes['username'] = $this->uniqueUsername((string) $attributes['username'], $ssoId);
                }
                if ($this->valueTaken('email', $attributes['email'])) {
                    $attributes['email'] = $this->uniqueEmail((string) $attributes['email'], $ssoId);
                }

                $attributes['email_verified_at'] = now();
                $attributes['password'] = $attributes['password'] ?? bcrypt(Str::random(32));
                $attributes['role'] = $this->defaultRoleSlug();
                $attributes['status'] = 1;
                $user = User::create($attributes);
            }

            $token = $user->createToken('Helpdesk SSO Token')->plainTextToken;

            return $this->success([
                'user' => new UserResource($user),
                'token' => $token,
                'token_type' => 'Bearer',
            ], 'SSO Login berhasil');
        } catch (ConnectionException $e) {
            return $this->error('SSO server is unreachable. Connection refused.', 500, $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('SSO loginViaToken failed', ['message' => $e->getMessage()]);

            return $this->error('An error occurred during SSO authentication.', 500, $e->getMessage());
        }
    }

    protected function safeUsername(string $desired, User $user, ?int $ssoId): string
    {
        if (! $this->valueTaken('username', $desired, $user->id)) {
            return $desired;
        }

        $fallback = (string) $user->username;
        if ($fallback === '' || $this->valueTaken('username', $fallback, $user->id)) {
            $fallback = $this->uniqueUsername($desired, (int) ($ssoId ?: $user->sso_id), $user->id);
        }

        Log::warning('SSO login: username bentrok dengan user lokal lain, memakai fallback', [
            'local_id' => $user->id,
            'username' => $desired,
        ]);

        return $fallback;
    }

    protected function safeEmail(string $desired, User $user, ?int $ssoId): string
    {
        if (! $this->valueTaken('email', $desired, $user->id)) {
            return $desired;
        }

        $fallback = (string) $user->email;
        if ($fallback === '' || filter_var($fallback, FILTER_VALIDATE_EMAIL) === false || $this->valueTaken('email', $fallback, $user->id)) {
            $fallback = $this->uniqueEmail($desired, (int) ($ssoId ?: $user->sso_id), $user->id);
        }

        Log::warning('SSO login: email bentrok dengan user lokal lain, memakai fallback', [
            'local_id' => $user->id,
            'email' => $desired,
        ]);

        return $fallback;
    }

    protected function valueTaken(string $column, ?string $value, ?int $ignoreId = null): bool
    {
        if ($value === null || trim($value) === '') {
            return false;
        }

        return User::withTrashed()
            ->where($column, $value)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    protected function uniqueUsername(string $desired, int $ssoId, ?int $ignoreId = null): string
    {
        $base = $desired !== '' ? $desired : 'sso';
        $candidate = $base . '_sso_' . $ssoId;
        $i = 1;
        while ($this->valueTaken('username', $candidate, $ignoreId)) {
            $candidate = $base . '_sso_' . $ssoId . '_' . $i++;
        }

        return $candidate;
    }

    protected function uniqueEmail(string $desired, int $ssoId, ?int $ignoreId = null): string
    {
        $localPart = Str::before($desired, '@');
        $localPart = $localPart !== '' ? $localPart : 'user';
        $domain = Str::contains($desired, '@') ? Str::after($desired, '@') : 'sso.local';
        $domain = $domain !== '' ? $domain : 'sso.local';

        $candidate = $localPart . '_sso_' . $ssoId . '@' . $domain;
        $i = 1;
        while ($this->valueTaken('email', $candidate, $ignoreId)) {
            $candidate = $localPart . '_sso_' . $ssoId . '_' . $i++ . '@' . $domain;
        }

        return $candidate;
    }

    protected function defaultRoleSlug(): string
    {
        $configured = strtolower(trim((string) config('services.sso.default_role', 'user')));
        if ($configured !== '' && DB::table('roles')->where('slug', $configured)->exists()) {
            return $configured;
        }

        return 'user';
    }
}
