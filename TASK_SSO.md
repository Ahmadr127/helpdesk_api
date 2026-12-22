# Integrasi SSO — Audit & Perbaikan (Helpdesk API)

> Dibuat: 2026-12-22. Sumber acuan: `main-sso/resources/views/sso/integration-guide.blade.php`
> (Ketetapan K1–K12) + referensi pola reconcile `pum/app/Console/Commands/SsoSyncCommand.php`.
> Audit terhadap kode `helpdesk_api`, `.env`, DB lokal `helpdesk` & `main_sso`.

## Status Singkat
- [x] Fondasi terpasang: migration kolom SSO, `User` (SoftDeletes), `config/services.sso`,
  `.env`/`.env.example`, route web (`/auth/sso/redirect`, `/auth/sso/callback`, `/auth/sso-callback`),
  `POST /api/sso-login`, `app/Console/Commands/SsoSyncCommand.php`, scheduler tiap menit,
  tombol "Login via SSO" di halaman login.
- [x] Client `helpdesk` terdaftar di main-sso: client id `01a297a9-3308-73c0-8a33-f4364395b91d`,
  redirect `http://127.0.0.1:8005/auth/sso-callback`, sync enabled + create/update/delete = true.
- [x] Role lokal di tabel `roles`: `user`, `admin`, `ipsrs`; `SSO_DEFAULT_ROLE=user` valid.
- [x] Kepatuhan K1–K12 (kode): pelanggaran P0/P1 sudah diperbaiki 2026-12-22 (lihat bagian Progres).
- [ ] Verifikasi end-to-end sesuai bagian 6 guide (Fase 3 lokal selesai 2026-12-22; butuh deploy server + uji E2E).

## Progres Implementasi (2026-12-22)
- [x] `SsoSyncCommand.php`: role TIDAK dipush & TIDAK ditulis dari snapshot/pull (K1); user baru
      hasil pull dapat role default lokal; `nik` dipush apa adanya (bukan username); konflik
      di-defer dari pull & tidak di-retry (K5); retry per-ID (`sso_sync_retry_ids` + backoff)
      menggantikan rewind `sso_sync_last_at`; baris invalid (username/name kosong, email tidak
      valid) dilewati + dihitung `dilewati`; guard unique create/adopt/update; fallback
      pencocokan hanya untuk baris `sso_id NULL`/sama; `identity_exists` menautkan `sso_id`;
      `sso_sync_version` fallback ke nilai lokal; simpan remote tanpa bump `updated_at`;
      `email_verified_at` untuk user baru.
- [x] `routes/web.php` callback SSO: role SSO diabaikan (user lama tetap, user baru default lokal);
      tanpa NIK tetap bisa login; cek user nonaktif; guard unique username/email; `Auth::login(..., true)`;
      fallback pencocokan tidak membajak akun ber-`sso_id` lain.
- [x] `app/Http/Controllers/Api/SsoController.php`: sama seperti callback web; catch
      `Illuminate\Http\Client\ConnectionException`; respons tetap memakai key `token`.
- [x] `app/Models/User.php`: `email_verified_at` ditambahkan ke `$fillable`.
- [x] Migration `2026_12_22_000001_add_unique_sso_id_to_users_table.php`: unique index `users.sso_id`
      (sudah dijalankan di DB lokal `helpdesk`).
- [x] Test SSO: `tests/Feature/Sso/SsoSyncCommandTest.php` + `SsoLoginTest.php` (11 test lulus).
- [x] Fase 4 (SoftDeletes & validasi user, guide §8): selesai (2026-12-22).
      Test `tests/Feature/Sso/UserSoftDeleteRecreateTest.php` (10 test, 87 assertion) lulus.
      Test lama `MasterDataAndUserApiTest::test_admin_can_crud_users` disesuaikan ke `assertSoftDeleted`
      karena user kini di-soft-delete (bukan hard delete).
- [x] Pembersihan data (Fase 3) lokal selesai 2026-12-22 (lihat bagian Fase 3).
- [ ] Deploy & verifikasi (Fase 5–6) — belum (menunggu deploy server).

## Ringkasan Temuan

| # | Prioritas | Aturan | Temuan | Lokasi / Bukti |
|---|---|---|---|---|
| T1 | P0 | K1 | Login web membaca role SSO lalu menimpanya ke role user lama. SSO role `admin` → lokal `admin` (Admin IT) = eskalasi. | `routes/web.php:127-145` |
| T2 | P0 | K1 | API `sso-login` sama: role remote diprioritaskan di atas default; user lama ikut tertimpa. | `app/Http/Controllers/Api/SsoController.php:74-90` |
| T3 | P0 | K1 | `sso:sync` mem-push `role` dan menulis `role` dari snapshot. Push role ditolak SSO (`Role 'ipsrs' tidak ditemukan`) → 8 user gagal; 48 konflik role client helpdesk `resolved_client`. | `SsoSyncCommand.php:202,243-244,298-335`; log 2026-12-21 16:02–16:03; `sync_conflicts` |
| T4 | P0 | K5 | Push `conflict` tetap masuk `failedAt` (di-push ulang tiap siklus) dan user tidak di-defer dari pull `data[]` → snapshot server menimpa data lokal yang sedang disengketakan. | `SsoSyncCommand.php:90-96,121-125` |
| T5 | P0 | — | `sso_sync_last_at` terjebak di `2026-04-15T08:28:31+07:00` karena item gagal lama (id 4 username NULL; id 2 email `administrasi`) me-rewind jendela push ke `updated_at` lama. Tiap siklus push 100 user tertua berulang; 90 user sukses ter-bump `updated_at` → dipush ulang terus; user lain tidak pernah maju (starvation). | cache `laravel_cache_sso_sync_last_at`; `SsoSyncCommand.php:46-52,133-140`; log |
| T6 | P0 | K3/K4 | Push `nik => $user->nik ?? $user->username` mengisi NIK SSO dengan username. Terbukti 5 user SSO dibuat helpdesk (id 350–354) dengan `nik = username`; 9 konflik `open` helpdesk semuanya memuat `nik` (client kirim username, server NIK asli). | `SsoSyncCommand.php:198`; DB `main_sso` |
| T7 | P1 | Guide 5.3 | Guard bentrok unique hanya di cabang create; update path & login upsert bisa melempar unique violation (username/email). `users.sso_id` belum unique index. | `SsoSyncCommand.php:248-268`; `routes/web.php:151-160`; `SsoController.php:99-105`; migration |
| T8 | P1 | Kontrak | `failed / identity_exists` tidak ditindaklanjuti (tidak menautkan `sso_id = existing_sso_id`). | `SsoSyncCommand.php:98-104` |
| T9 | P1 | — | Login SSO (web & API) tidak mengecek `users.status` nonaktif, padahal login lokal menolak `status=0`. | `routes/web.php:101-165`; `SsoController.php:45-107` vs `LoginController.php:47-53`, `AuthService.php:39-45` |
| T10 | P1 | K9 | `sso_sync_version` ditulis `null` bila snapshot tanpa `sync_version` → menimpa marker lokal. | `SsoSyncCommand.php:229` |
| T11 | P2 | Kontrak | Login menolak keras SSO user tanpa NIK; guide: `nik` nullable (minimal NIK/email/username). | `routes/web.php:97-99`; `SsoController.php:38-40` |
| T12 | P2 | Gotcha §8 | SoftDeletes baru: validasi `unique:users` tetap menghitung baris terhapus; pembuatan user dengan username/email bekas user terhapus gagal; belum ada pola restore. | `Admin/StoreUserRequest.php`, `Api/User/StoreUserRequest.php`, `RegisterController`, `AuthService`, `UserService` |
| T13 | P2 | — | `SsoController` menangkap `GuzzleHttp\Exception\ConnectException`, padahal Laravel `Http` melempar `Illuminate\Http\Client\ConnectionException`. | `SsoController.php:115` |
| T14 | P2 | Guide 1 | `.env` lokal: `APP_URL=http://127.0.0.1:8000` vs `SSO_REDIRECT_URI=http://127.0.0.1:8005/auth/sso-callback`. Pastikan port tempat app benar-benar dijalankan. | `.env:5,71` |

## Fase 0 — Baseline (sebelum ubah)
- [ ] Jalankan `php artisan test`, catat jumlah passed/failed baseline.
- [ ] Backup DB `helpdesk` & `main_sso` sebelum cleanup data.
- [ ] Catat distribusi role lokal: `SELECT role, COUNT(*) FROM users GROUP BY role ORDER BY role;`
      (saat audit: user=306, admin=38, ipsrs=9; total 353).
- [ ] Catat kondisi awal: 343 user tertaut, 10 belum; 9 konflik `open` client helpdesk
      (id 782, 686, 685, 680, 674, 661, 658, 657, 653 — semua memuat `nik`).

## Fase 1 — Perbaikan Kode P0
### 1.1 K1 — Role TIDAK disinkronkan (dua arah)
- [x] Login web (`routes/web.php`): hapus pembacaan role SSO. User lama → role tetap.
      User baru → hanya `config('services.sso.default_role')` yang ada di tabel `roles` (fallback `user`).
- [x] API `sso-login` (`SsoController.php`): sama.
- [x] `SsoSyncCommand`:
  - hapus `'role' => $this->mapRoleForSso($roleName)` dari `mapLocalUser`;
  - hapus penulisan role dari `applyRemoteUser`;
  - hapus `mapRoleForSso` & `resolveLocalRole` & `remoteRoleName`;
  - user baru hasil pull: set default role lokal secara eksplisit (validasi ada di `roles`;
    `users.role` default DB `'user'` + FK `roles.slug`) — hanya untuk user baru, jangan pernah user lama.
- [x] Cek: tidak ada kata `role` di payload push maupun penulisan role dari `$remote`.

### 1.2 K5 — Conflict handling di `sso:sync`
- [x] Tambah `$deferred = []`. Saat `status === 'conflict'`: catat
      `$deferred[(int) $local->sso_id] = true; continue;` — **jangan** masukkan ke `$failedAt`
      (konflik tidak di-retry otomatis; tunggu admin resolve → snapshot hasil resolusi ditarik siklus berikutnya).
- [x] Pull loop `foreach ($body['data'] as $remote)`: skip bila
      `isset($deferred[(int) ($remote['sso_id'] ?? 0)])`.
- [x] Acuan pola: `pum/app/Console/Commands/SsoSyncCommand.php:115-170`.

### 1.3 Loop retry & validasi push (T5)
- [x] Jangan rewind global `sso_sync_last_at` ke `updated_at` item gagal yang lama. Diganti retry
      per-ID (cache `sso_sync_retry_ids` + backoff eksponensial 5–60 menit, maks 5 percobaan,
      disertakan eksplisit di query push berikutnya).
- [x] Sebelum push, skip baris yang pasti gagal validasi SSO: `username` kosong, `email` bukan format
      email valid, `name` kosong. `Log::warning` + hitung `dilewati` di ringkasan command; tidak masuk `push`.
- [x] Pastikan `applyRemoteUser` tidak memicu push ulang berulang (tidak bump `updated_at` saat
      menerapkan data/marker dari SSO; andalkan window `now-2m`).
- [ ] Setelah deploy: `php artisan cache:clear` untuk membuang `sso_sync_last_at`/`cursor`/`token` lama.
      (Belum dijalankan — menunggu keputusan cleanup data Fase 3.)

### 1.4 K3/K4 — NIK jangan diisi username (T6, T11)
- [x] `mapLocalUser`: `'nik' => $user->nik` (nullable).
- [x] Login/apply: `nik` null dari SSO tidak menimpa `nik` lokal (`$ssoUser['nik'] ?? $local->nik`);
      matching ke `nik` hanya bila NIK tidak kosong.
- [x] Hapus penolakan wajib NIK di callback web & `SsoController`; lanjut match
      `sso_id → nik → email → username` (fallback nik/email/username hanya untuk baris `sso_id NULL`/sama);
      error hanya bila tidak ada identitas sama sekali.

### 1.5 Keunikan identitas (T7)
- [x] Migration baru `2026_12_22_000001_add_unique_sso_id_to_users_table.php`: unique index `users.sso_id`
      (sudah dijalankan di DB lokal `helpdesk`).
- [x] Guard bentrok di `applyRemoteUser` untuk **semua** jalur (create, adopsi, update):
  - username milik user lokal lain: bila belum tertaut (`sso_id null`) saat create → adopsi baris;
    selain itu → `<username>_sso_<ssoId>` (create) atau pertahankan username lokal (update/adopsi) + log;
  - email milik user lokal lain: saat create adopsi bila belum tertaut; bila milik user SSO lain atau saat
    update → jangan timpa; pertahankan email lokal + `Log::warning` (atau fallback `..._sso_<id>@sso.local`).
- [x] Guard yang sama di upsert login web callback & `POST /api/sso-login`.

### 1.6 Lain-lain P1
- [x] `status`: tolak login SSO (web & API) bila user lokal ada dan `(int) $user->status === 0`
      (konsisten `LoginController`/`AuthService`). User baru tetap `status=1`.
- [x] `sso_sync_version` di `applyRemoteUser`: `$remote['sync_version'] ?? $local?->sso_sync_version`.
- [x] `identity_exists`: bila `status=failed` & `code=identity_exists` & ada `existing_sso_id`:
      tautkan `sso_id` lokal ke nilai itu (cek bentrok baris lokal lain) + log; tidak menimpa data SSO.
- [x] `SsoController`: tangkap `Illuminate\Http\Client\ConnectionException` (bukan `GuzzleHttp\...`).
- [x] `email_verified_at`: set `now()` untuk user baru hasil pull/login bila kosong (`email_verified_at`
      ditambahkan ke `$fillable` User).

## Fase 2 — Login Web & API (verifikasi ulang)
- [x] Callback web: `Auth::login($localUser, true)` (remember), `session()->regenerate()`,
      redirect via dispatcher `/dashboard` (sudah ada). Restore soft-deleted user sebelum fill/save (sudah).
- [x] Callback: jangan akses array key tanpa fallback (`$ssoUser['name'] ?? ''`).
- [x] API `/api/sso-login`: pertahankan bentuk respons helpdesk
      `{success, message, data:{user, token, token_type}}` (`token` konsisten dengan `POST /api/auth/login`).
      Dokumentasikan di `README_API.md`.
- [x] `SSO_DEFAULT_ROLE=user` (ada di tabel `roles`) hanya untuk user baru.

## Fase 3 — Pembersihan Data (lokal selesai 2026-12-22)
- [x] Backup DB lokal sebelum perubahan: `C:\programming\backups\2026-12-22-phase3\`
      (`helpdesk_before_phase3.sql` 10,6 MB, `main_sso_before_phase3.sql` 3,1 MB).
- [x] **9 konflik `open` client helpdesk** → resolve "Gunakan Server" lewat
      `UserSyncService::resolveConflict($conflict, 'use_server', actor Admin System id 17, note)`
      (bukan SQL mentah): id 653, 657, 658, 661, 674, 680, 685, 686, 782 → semua `resolved_server`;
      `sync_version` naik (13→9; 315/343/322/323/331/329/289/319→4); audit
      `sync.conflict.resolved` + `user.conflict_resolved` (9 pasang) tercatat.
      Verifikasi helpdesk menarik NIK asli untuk 9 user (mis. `siti.khoiriah`/sso 13 → NIK 20020462);
      `sync_conflicts` open = 0 (total: resolved_server=198, resolved_client=48, ignored=5).
- [x] **5 user SSO ber-NIK = username (id 350–354)**: keputusan user = **biarkan sementara**
      (`User Regular`/`user`, `Ardini Oktavia`/`ardini.oktavia`, `Erlan Rifaldi`/`erlan.rifaldi`,
      `Tri Lestari`/`tri.lestari`, `dr. Rukoyatur Rochmah`/`rukoyatur.rochmah`). Tidak memblokir sync;
      isi NIK asli nanti di SSO (lalu ikut pull ke helpdesk).
- [x] **10 user lokal belum tertaut** → selesai semua (352/352 user tertaut, 0 unlinked):
  - id 4 `Administrator`: `username=administrator` → dibuat di SSO id 362 lalu tertaut.
  - id 2 `Admin Administrasi`: `email=administrasi@rsazra.co.id` → dibuat di SSO id 363 lalu tertaut.
  - id 18 THORIQ/THORIO: di-merge ke SSO user 14 (`thorio.faried`, `thorio.faried@azra.com`,
    NIK `20253070`, sync_version 6); role lokal tetap `ipsrs`, riwayat tetap (6 `pengajuan_pesan`,
    1 `pengajuan_penugasan`, 2 `audit_logs`). Duplikat id 351 (sso_id 14, 0 referensi di semua tabel)
    di-`forceDelete` agar tidak mengirim sinyal hapus ke SSO 14.
  - id 336–342 (7 user `ipsrs`): dibuat di SSO id 355–361 lalu tertaut.
  - id 193 (`nida.ussa’adah`, apostrof non-ASCII sehingga dilewati `isPushable`)
    tertaut lewat pull SSO (match NIK 20202721 ↔ sso_id 213).
- [x] **48 konflik `resolved_client` (role)**: diaudit via `audit_logs` (`user.conflict_resolved`) →
  0 perubahan role/NIK/organization_unit (role tidak ada di `SYNC_FIELDS`); tidak ada data rusak,
  dibiarkan terarsip.
- [x] **Unique `sso_id`**: 0 duplikat; unique index lokal sudah terpasang.
- [x] **Sync lokal**: `.env` lokal `APP_URL=http://127.0.0.1:8005` (sebelumnya bentrok dengan main-sso
  di port 8000), `config:clear`, `cache:clear` (cache `sso_sync_last_at` macet April 2026 dihapus).
  9 akun SSO baru dibuat (id 355–363, role SSO default `user`; total SSO 354 user), helpdesk 352/352 linked;
  run 5–6: `push=0, pull_diterapkan=0, konflik=0, gagal=0, dilewati=0, has_more=tidak`;
  `sso_sync_last_at` bergerak wajar (2026-12-22). Distribusi role lokal setelah merge duplikat:
  admin=38, ipsrs=9, user=305 (306 − 1 duplikat id 351).

## Fase 4 — SoftDeletes & Validasi User (Gotcha guide §8) — SELESAI
- [x] `Admin/StoreUserRequest`, `Api/User/StoreUserRequest`, `Auth/RegisterController`,
      `Api/Auth/RegisterRequest`: cari user terhapus by `username → email → nik` via
      `User::findTrashedByIdentity()`; `Rule::unique(...)->ignore($trashedUser?->id)` untuk username & email;
      restore + update (pola guide).
- [x] `Admin/UpdateUserRequest`, `Api/User/UpdateUserRequest`, `Api/UpdateProfileRequest`: hanya
      `ignore($userId)` baris yang diedit — identitas milik user soft-deleted tetap dianggap terpakai
      sehingga update tidak bisa membajak akun lama (cegah bentrok unique / akun terbelah).
      Debug log `\Log::info('UPDATE USER POSITION DEBUG', [... $this->all()])` di `Admin/UpdateUserRequest`
      dihapus (sebelumnya ikut mencatat password plaintext).
- [x] `UserService::resolveUsername`, `AuthService::register`, `RegisterController`: generate username
      lewat `User::generateUsernameFromEmail()` yang memakai `withTrashed()` (K12).
- [x] `UserManagementController@store` (web) dan `Api\Admin\UserManagementController@store`: bila
      ketemu user terhapus → restore + update; pesan
      "User yang sebelumnya dihapus telah dipulihkan dan diperbarui!".
- [x] `AuthService::register` & `RegisterController@register`: restore + update user terhapus
      (ID, riwayat, `sso_id`, `nik` tetap; role di-reset ke default lokal `user`, status aktif).
      `RegisterController` mempertahankan `department_id` lama saat restore (tidak dipaksa ke 1).
- [x] Test: `tests/Feature/Sso/UserSoftDeleteRecreateTest.php` — 10 test lulus (87 assertion):
      restore via API admin (match username / email / generate username vs trashed), web admin,
      API register, web register, tolak tabrakan identitas user aktif, update/profile tidak bisa
      memakai identitas user terhapus.
- [x] Test lama `MasterDataAndUserApiTest::test_admin_can_crud_users` diperbarui ke `assertSoftDeleted`.
- Catatan verifikasi: SsoLoginTest + SsoSyncCommandTest + UserSoftDeleteRecreateTest + AuthApiTest +
      LoginNavigationTest lulus. `MasterDataAndUserApiTest` tersisa 1 gagal lama
      (`test_removed_master_types_are_rejected`, 302 vs 404 — tidak terkait SSO).

## Fase 5 — Deploy & Operasional
- [ ] Deploy kode helpdesk + `php artisan migrate` (unique `sso_id`), `config:clear`, `cache:clear`.
- [ ] Pastikan `.env` server: `SSO_BASE_URL` = URL public main-sso, `SSO_CLIENT_ID/SECRET` terisi,
      `SSO_REDIRECT_URI` persis sama dengan Redirect URI di SSO, `SSO_SYNC_ENABLED=true`,
      `SSO_DEFAULT_ROLE=user`, `SESSION_COOKIE=helpdesk_session`.
      (Lokal sudah disesuaikan: `APP_URL` = `SSO_REDIRECT_URI` = `http://127.0.0.1:8005/auth/sso-callback`.)
- [ ] Cron server aktif: `* * * * * php artisan schedule:run` (`sso:sync` tiap menit `withoutOverlapping()->runInBackground()`).
- [ ] Jalankan manual `php artisan sso:sync` dan cek `storage/logs/laravel.log`.

## Fase 6 — Verifikasi (kriteria guide §6)
- [ ] `sso:sync` selesai tanpa exception; `konflik=0 gagal=0` setelah data bersih.
- [ ] Distribusi role lokal tidak berubah vs baseline (user=306, admin=38, ipsrs=9).
- [ ] `sync_conflicts` open = 0 setelah beberapa siklus berturut-turut.
- [ ] Jalankan `sso:sync` 2–3x: run terakhir `pull_diterapkan=0`, `konflik=0`;
      `sso_sync_last_at` bergerak wajar (bukan April 2026).
- [ ] Tidak ada lagi item gagal permanen (username kosong / email invalid / role).
- [ ] Uji konflik sengaja: ubah field sama di SSO & client → tepat 1 baris konflik, `base_values` terisi,
      data lokal tidak tertimpa; setelah admin resolve, siklus berikutnya menarik snapshot hasil resolusi tanpa konflik baru.
- [ ] Uji login web SSO: user lama role tetap (termasuk admin/ipsrs), user baru dapat `user`,
      user soft-deleted di-restore, user nonaktif ditolak, SSO tanpa NIK tetap bisa login (jika email/username cocok),
      bentrok username/email tidak 500.
- [ ] Uji `POST /api/sso-login` dengan access token valid/invalid dan pastikan token Sanctum lokal terbit.
- [ ] `php artisan test` hijau; tambah test `tests/Feature/Sso/*` (callback, sso-login, sync command pakai `Http::fake`).

## Catatan Keputusan
- **Role**: TIDAK disinkronkan dua arah (K1). `users.role` lokal (slug, FK `roles.slug`): `user`, `admin`, `ipsrs`.
  `SSO_DEFAULT_ROLE=user` hanya untuk user BARU; user lama tidak diubah.
- **NIK**: nullable di kontrak SSO; push `$user->nik` apa adanya. Jangan pakai username sebagai NIK.
  `nik` lokal diisi dari snapshot SSO; `nik` lokal tidak unique, `sso_id` harus unique (guide 5.3).
- **Password**: hanya SSO → client (hash bcrypt). Cast `hashed` Laravel 12.10.2 idempotent
  (`Hash::isHashed` + `verifyConfiguration`); `BCRYPT_ROUNDS=12` sama di kedua app.
- **Login API**: pertahankan key `token` (konsisten `/api/auth/login` helpdesk), walau contoh guide memakai `access_token`.
- **organization_unit**: helpdesk punya 61 departemen vs 14 unit SSO; push `organization_unit => null`
  (tidak dipaksakan); pemetaan opsional di masa depan.
- **Konflik**: keputusan admin SSO; client tidak mengubah data lokal / `sso_sync_version` user yang konflik
  dan melewati snapshot pull user tersebut di siklus yang sama (K5).

## File Terkait
- `routes/web.php` — callback SSO web.
- `app/Http/Controllers/Api/SsoController.php` — `POST /api/sso-login`.
- `app/Console/Commands/SsoSyncCommand.php` — reconcile `sso:sync`.
- `app/Models/User.php` — SoftDeletes + fillable/casts SSO.
- `database/migrations/2026_12_21_000001_add_sso_columns_to_users_table.php`.
- `config/services.php` — blok `sso`.
- `.env` / `.env.example` — kredensial & opsi SSO (client id/secret sudah terisi di `.env` lokal).
- `routes/console.php` — scheduler `sso:sync`.
- `resources/views/auth/login.blade.php` — tombol "Login via SSO".
- `pum/app/Console/Commands/SsoSyncCommand.php` — acuan pola reconcile (deferred conflict, tanpa role).
