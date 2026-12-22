<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SsoSyncCommand extends Command
{
    protected $signature = 'sso:sync {--limit=100 : Jumlah maksimum user lokal yang dipush per siklus}';

    protected $description = 'Sinkronisasi user dua arah dengan SSO (POST /api/sync/reconcile)';

    /** Batas percobaan ulang item gagal sebelum berhenti otomatis. */
    protected const MAX_RETRY_ATTEMPTS = 5;

    public function handle(): int
    {
        if (! config('services.sso.sync_enabled')) {
            $this->components->warn('SSO_SYNC_ENABLED=false, sinkronisasi dilewati.');

            return self::SUCCESS;
        }

        $base = rtrim((string) config('services.sso.base_url'), '/');
        $clientId = (string) config('services.sso.client_id');
        $clientSecret = (string) config('services.sso.client_secret');

        if ($base === '' || $clientId === '' || $clientSecret === '') {
            $this->components->error('Konfigurasi SSO belum lengkap (SSO_BASE_URL/SSO_CLIENT_ID/SSO_CLIENT_SECRET).');

            return self::FAILURE;
        }

        $token = $this->getAccessToken($base, $clientId, $clientSecret);

        if (! $token) {
            $this->components->error('Gagal mengambil token client_credentials dari SSO.');

            return self::FAILURE;
        }

        $cursor = Cache::get('sso_sync_cursor');
        $last = Cache::get('sso_sync_last_at');

        // Retry per-ID untuk item gagal; jendela global sso_sync_last_at tidak
        // pernah di-rewind ke updated_at lama (mencegah push berulang/starvation).
        $retry = Cache::get('sso_sync_retry_ids', []);
        if (! is_array($retry)) {
            $retry = [];
        }
        $nowTs = now()->timestamp;
        $dueRetryIds = [];
        foreach ($retry as $id => $info) {
            if (is_array($info) && ($info['next_at'] ?? 0) <= $nowTs) {
                $dueRetryIds[] = (int) $id;
            }
        }

        $locals = User::withTrashed()
            ->when($last, fn ($q) => $q->where(fn ($w) => $w
                ->where('updated_at', '>=', $last)
                ->orWhereNull('sso_id')
                ->when($dueRetryIds !== [], fn ($q2) => $q2->orWhereIn('id', $dueRetryIds))))
            ->orderBy('updated_at')
            ->limit((int) $this->option('limit'))
            ->get();

        // Lewati baris yang pasti ditolak validasi SSO (username/name kosong,
        // email bukan format email valid) agar tidak memicu item gagal berulang.
        $skipped = 0;
        $pushLocals = $locals->filter(function (User $user) use (&$skipped) {
            if ($this->isPushable($user)) {
                return true;
            }

            $skipped++;
            Log::warning('sso:sync user dilewati (data wajib tidak valid)', [
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
            ]);

            return false;
        })->values();

        $push = $pushLocals->map(fn (User $user) => $this->mapLocalUser($user))->all();

        $response = Http::withToken($token)->acceptJson()->asJson()->post($base . '/api/sync/reconcile', [
            'cursor' => $cursor,
            'limit' => (int) $this->option('limit'),
            'push' => $push,
        ]);

        if ($response->status() === 401) {
            Cache::forget('sso_sync_token');
            $token = $this->getAccessToken($base, $clientId, $clientSecret, true);
            if ($token) {
                $response = Http::withToken($token)->acceptJson()->asJson()->post($base . '/api/sync/reconcile', [
                    'cursor' => $cursor,
                    'limit' => (int) $this->option('limit'),
                    'push' => $push,
                ]);
            }
        }

        if (! $response->successful()) {
            $this->components->error('Sync gagal: HTTP ' . $response->status() . ' ' . $response->body());
            Log::warning('sso:sync gagal', ['status' => $response->status(), 'body' => $response->body()]);

            return self::FAILURE;
        }

        $body = $response->json();
        $results = $body['results'] ?? [];
        $conflicts = 0;
        $failed = 0;
        $deferred = [];

        foreach ($results as $index => $result) {
            $local = $pushLocals[$index] ?? null;
            $status = $result['status'] ?? null;

            if ($status === 'conflict') {
                $conflicts++;
                Log::warning('sso:sync konflik', ['index' => $index, 'result' => $result]);

                // Konflik sudah tercatat di SSO (di-dedupe per client+user).
                // JANGAN ubah data lokal maupun sso_sync_version di sini: keputusan
                // ada di admin SSO. User yang konflik juga dikecualikan dari pull
                // di bawah agar snapshot server tidak menimpa perubahan lokal yang
                // sedang dipersengketakan sebelum admin memutuskan (K5).
                if ($local) {
                    unset($retry[$local->id]);
                    if ($local->sso_id) {
                        $deferred[(int) $local->sso_id] = true;
                    }
                }
                continue;
            }

            if ($status !== 'succeeded' || ! $local || ! is_array($result['data'] ?? null)) {
                if ($status === 'failed') {
                    $failed++;
                    Log::warning('sso:sync item gagal', ['index' => $index, 'result' => $result]);

                    if ($local) {
                        if (($result['code'] ?? null) === 'identity_exists' && ! empty($result['existing_sso_id'])) {
                            $this->linkExistingSsoId($local, (int) $result['existing_sso_id']);
                            unset($retry[$local->id]);
                        } else {
                            $this->scheduleRetry($retry, $local);
                        }
                    }
                }
                continue;
            }

            unset($retry[$local->id]);

            // Snapshot hasil push: role TIDAK disentuh (dikelola lokal oleh helpdesk).
            $snapshot = $result['data'];
            if (! $this->applyRemoteUser($snapshot)) {
                // Fallback: simpan marker tanpa mengubah updated_at (bukan perubahan lokal).
                $local->timestamps = false;
                $local->forceFill([
                    'sso_id' => $snapshot['sso_id'] ?? $local->sso_id,
                    'sso_sync_version' => $snapshot['sync_version'] ?? $local->sso_sync_version,
                    'sso_synced_at' => now(),
                ])->saveQuietly();
                $local->timestamps = true;
            }
        }

        $applied = 0;
        foreach (($body['data'] ?? []) as $remote) {
            // User yang push-nya berkonflik tidak boleh ditimpa snapshot server
            // sebelum admin memutuskan resolusi di SSO (K5).
            if (isset($deferred[(int) ($remote['sso_id'] ?? 0)])) {
                continue;
            }

            if ($this->applyRemoteUser($remote)) {
                $applied++;
            }
        }

        if (! empty($body['meta']['next_cursor'])) {
            Cache::put('sso_sync_cursor', $body['meta']['next_cursor']);
        }

        // Jendela push berikutnya selalu maju (now-2mnt). Item gagal dicoba ulang
        // per-ID lewat sso_sync_retry_ids dengan backoff, bukan me-rewind global.
        Cache::put('sso_sync_last_at', now()->subMinutes(2)->toIso8601String());

        if ($retry === []) {
            Cache::forget('sso_sync_retry_ids');
        } else {
            Cache::put('sso_sync_retry_ids', $retry, now()->addDays(7));
        }

        $this->components->info(sprintf(
            'SSO sync selesai. push=%d, pull_diterapkan=%d, konflik=%d, gagal=%d, dilewati=%d, has_more=%s',
            count($push),
            $applied,
            $conflicts,
            $failed,
            $skipped,
            ! empty($body['meta']['has_more']) ? 'ya' : 'tidak'
        ));

        return self::SUCCESS;
    }

    protected function getAccessToken(string $base, string $clientId, string $clientSecret, bool $force = false): ?string
    {
        if ($force) {
            Cache::forget('sso_sync_token');
        }

        $cached = Cache::get('sso_sync_token');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::asForm()->acceptJson()->post($base . '/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'scope' => '',
        ]);

        if (! $response->successful()) {
            Log::warning('sso:sync gagal ambil token', ['status' => $response->status(), 'body' => $response->body()]);

            return null;
        }

        $token = $response->json('access_token');
        if (is_string($token) && $token !== '') {
            Cache::put('sso_sync_token', $token, 3300);

            return $token;
        }

        return null;
    }

    protected function isPushable(User $user): bool
    {
        if (trim((string) $user->name) === '') {
            return false;
        }
        if (trim((string) $user->username) === '') {
            return false;
        }
        $email = trim((string) $user->email);

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    protected function mapLocalUser(User $user): array
    {
        return [
            'sso_id' => $user->sso_id,
            'base_version' => $user->sso_sync_version,
            'deleted' => $user->trashed(),
            'data' => [
                'name' => (string) ($user->name ?? ''),
                'nik' => $user->nik,
                'username' => $user->username,
                'email' => $user->email,
                // Password sengaja tidak dipush (SSO = source of truth untuk password).
                // Role sengaja tidak dipush: role dikelola lokal oleh helpdesk (K1).
                'organization_unit' => null,
            ],
        ];
    }

    protected function applyRemoteUser(array $remote): bool
    {
        $ssoId = $remote['sso_id'] ?? null;
        if (! $ssoId) {
            return false;
        }

        $local = User::withTrashed()->where('sso_id', $ssoId)->first();

        if (! $local) {
            // Fallback identitas hanya untuk baris yang belum tertaut atau yang
            // sso_id-nya sama; jangan membajak baris milik user SSO lain.
            $matchUnlinked = fn () => User::withTrashed()
                ->where(fn ($q) => $q->whereNull('sso_id')->orWhere('sso_id', $ssoId));

            $local ??= ! empty($remote['nik']) ? $matchUnlinked()->where('nik', $remote['nik'])->first() : null;
            $local ??= ! empty($remote['email']) ? $matchUnlinked()->where('email', $remote['email'])->first() : null;
            $local ??= ! empty($remote['username']) ? $matchUnlinked()->where('username', $remote['username'])->first() : null;
        }

        $remoteVersion = (int) ($remote['sync_version'] ?? 0);
        if ($local && $local->sso_sync_version !== null && (int) $local->sso_sync_version >= $remoteVersion && (int) $local->sso_id === (int) $ssoId) {
            if (empty($remote['deleted_at']) === ! $local->trashed()) {
                return false;
            }
        }

        $desiredUsername = ! empty($remote['username'])
            ? trim((string) $remote['username'])
            : ($local?->username ?? ($remote['nik'] ?? ('sso_' . $ssoId)));
        $desiredEmail = ! empty($remote['email'])
            ? trim((string) $remote['email'])
            : ($local?->email ?? $this->generateEmail($desiredUsername, $remote['nik'] ?? null));

        $attributes = [
            'sso_id' => $ssoId,
            'sso_sync_version' => $remote['sync_version'] ?? $local?->sso_sync_version,
            'sso_synced_at' => now(),
            'nik' => ! empty($remote['nik']) ? $remote['nik'] : $local?->nik,
            'name' => ! empty($remote['name']) ? $remote['name'] : ($local?->name ?? ($remote['nik'] ?? ('sso_' . $ssoId))),
            'email' => $desiredEmail,
            'username' => $desiredUsername,
        ];

        $password = $remote['password'] ?? null;
        if (is_string($password) && $password !== '') {
            $attributes['password'] = $password;
        }

        // Role TIDAK diambil dari SSO: role dikelola lokal oleh helpdesk (K1).
        // User baru mendapat role default lokal; user lama mempertahankan role-nya.

        if (! $local) {
            if (! empty($remote['deleted_at'])) {
                return false;
            }

            // Cegah bentrok unique (username/email) dengan user lokal yang belum
            // tertaut: adopsi baris itu. Bila sudah milik user SSO lain, pakai
            // username/email unik agar tidak melempar UniqueConstraintViolation.
            $usernameOwner = User::withTrashed()->where('username', $attributes['username'])->first();
            $emailOwner = ! empty($attributes['email']) ? User::withTrashed()->where('email', $attributes['email'])->first() : null;

            $adopt = null;
            foreach ([$usernameOwner, $emailOwner] as $owner) {
                if ($owner && (empty($owner->sso_id) || (int) $owner->sso_id === (int) $ssoId)) {
                    $adopt = $owner;
                    break;
                }
            }

            if ($adopt) {
                $local = $adopt;
            } else {
                if ($usernameOwner) {
                    $attributes['username'] = $this->uniqueUsername((string) $attributes['username'], (int) $ssoId);
                }
                if ($emailOwner) {
                    $attributes['email'] = $this->uniqueEmail((string) $attributes['email'], (int) $ssoId);
                }

                $attributes['email_verified_at'] = now();
                $attributes['password'] = $attributes['password'] ?? bcrypt(Str::random(32));
                $attributes['role'] = $this->defaultRoleSlug();
                $attributes['status'] = 1;
                User::create($attributes);

                return true;
            }
        }

        // Guard untuk semua jalur update/adopsi: jangan menimpa username/email
        // milik user lokal lain (unique constraint). Pertahankan nilai lokal atau
        // pakai fallback unik.
        if ($this->valueTaken('username', $attributes['username'], $local->id)) {
            $fallback = (string) $local->username;
            if ($fallback === '' || $this->valueTaken('username', $fallback, $local->id)) {
                $fallback = $this->uniqueUsername((string) $attributes['username'], (int) $ssoId, $local->id);
            }
            Log::warning('sso:sync username bentrok dengan user lokal lain, dipertahankan', [
                'local_id' => $local->id,
                'sso_id' => $ssoId,
                'username' => $attributes['username'],
            ]);
            $attributes['username'] = $fallback;
        }

        if ($this->valueTaken('email', $attributes['email'], $local->id)) {
            $fallback = (string) $local->email;
            if ($fallback === '' || filter_var($fallback, FILTER_VALIDATE_EMAIL) === false || $this->valueTaken('email', $fallback, $local->id)) {
                $fallback = $this->uniqueEmail((string) $attributes['email'], (int) $ssoId, $local->id);
            }
            Log::warning('sso:sync email bentrok dengan user lokal lain, dipertahankan', [
                'local_id' => $local->id,
                'sso_id' => $ssoId,
                'email' => $attributes['email'],
            ]);
            $attributes['email'] = $fallback;
        }

        // Data dari SSO bukan perubahan lokal: jangan bump updated_at agar user
        // tidak ter-push ulang tanpa henti pada siklus berikutnya.
        $local->timestamps = false;
        $local->fill($attributes);

        if (! empty($remote['deleted_at'])) {
            if (! $local->trashed()) {
                $local->saveQuietly();
                $local->delete();
            } else {
                $local->saveQuietly();
            }
        } else {
            if ($local->trashed()) {
                $local->restore();
            }
            $local->saveQuietly();
        }
        $local->timestamps = true;

        return true;
    }

    /**
     * Tindak lanjut failed/identity_exists: tautkan user lokal ke akun SSO yang
     * sudah ada (existing_sso_id). Data lokal tidak dipaksa ke SSO; snapshot
     * server akan menyamakan data pada pull berikutnya.
     */
    protected function linkExistingSsoId(User $local, int $existingSsoId): void
    {
        $owner = User::withTrashed()->where('sso_id', $existingSsoId)->first();
        if ($owner && (int) $owner->id !== (int) $local->id) {
            Log::warning('sso:sync identity_exists sudah dipakai user lokal lain', [
                'local_id' => $local->id,
                'existing_sso_id' => $existingSsoId,
                'owner_id' => $owner->id,
            ]);

            return;
        }

        $local->timestamps = false;
        $local->forceFill(['sso_id' => $existingSsoId])->saveQuietly();
        $local->timestamps = true;

        Log::info('sso:sync identity_exists ditautkan ke sso_id', [
            'local_id' => $local->id,
            'existing_sso_id' => $existingSsoId,
        ]);
    }

    protected function scheduleRetry(array &$retry, User $local): void
    {
        $attempts = (int) ($retry[$local->id]['attempts'] ?? 0) + 1;

        if ($attempts > self::MAX_RETRY_ATTEMPTS) {
            unset($retry[$local->id]);
            Log::error('sso:sync user gagal melebihi batas retry, dihentikan', ['id' => $local->id]);

            return;
        }

        $delayMinutes = min(60, 5 * (2 ** ($attempts - 1)));
        $retry[$local->id] = [
            'attempts' => $attempts,
            'next_at' => now()->addMinutes($delayMinutes)->timestamp,
        ];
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
        foreach (array_filter([$this->defaultRoleName(), 'user']) as $candidate) {
            $slug = strtolower(trim((string) $candidate));
            if ($slug !== '' && DB::table('roles')->where('slug', $slug)->exists()) {
                return $slug;
            }
        }

        return 'user';
    }

    protected function defaultRoleName(): ?string
    {
        $name = config('services.sso.default_role');

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    protected function generateEmail(?string $username = null, ?string $nik = null): string
    {
        $base = $username ?: $nik;
        if (! $base) {
            return 'user@sso.local';
        }

        $slug = Str::slug($base);

        return ($slug !== '' ? $slug : 'user') . '@sso.local';
    }
}
