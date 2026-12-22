<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BuildingController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\FcmMonitoringController;
use App\Http\Controllers\Admin\FeedbackController;
use App\Http\Controllers\Admin\KategoriPengajuanController;
use App\Http\Controllers\Admin\JenisPengajuanController;
use App\Http\Controllers\Admin\PengajuanController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\MasterDataController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\PositionController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\TicketAdminController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\AdministrasiUmum\DashboardController as AdministrasiUmumDashboardController;
use App\Http\Controllers\AdministrasiUmum\OrderPerbaikanController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\User\FAQController;
use App\Http\Controllers\User\FeedbackController as UserFeedbackController;
use App\Http\Controllers\User\InformationController;
use App\Http\Controllers\User\KnowledgeBaseController;
use App\Http\Controllers\User\NotificationController as UserNotificationController;
use App\Http\Controllers\User\TicketController;
use App\Http\Controllers\User\UserController;
use App\Http\Controllers\User\UserSettingsController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/', function () {
    return redirect()->route('login');
});

// Auth routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
    Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register']);
});

Route::post('/logout', [LogoutController::class, 'logout'])
    ->name('logout')
    ->middleware('auth');

// SSO Routes (Browser SSO - Authorization Code Grant, lihat integration guide)
Route::get('/auth/sso/redirect', function (Request $request) {
    $state = Str::random(40);
    $request->session()->put('sso_state', $state);
    $query = http_build_query([
        'client_id' => config('services.sso.client_id'),
        'redirect_uri' => config('services.sso.redirect_uri'),
        'response_type' => 'code',
        'scope' => '',
        'state' => $state,
    ]);
    return redirect(rtrim((string) config('services.sso.base_url'), '/') . '/oauth/authorize?' . $query);
})->middleware('web')->name('auth.sso.redirect');

$ssoCallback = function (Request $request) {
    $expected = $request->session()->pull('sso_state');
    if ($request->filled('state') && $expected) {
        abort_unless(hash_equals($expected, (string) $request->state), 419, 'Invalid SSO state.');
    }
    $base = rtrim((string) config('services.sso.base_url'), '/');

    // 1) Tukar code -> access_token (form-encoded)
    $tokenResponse = Http::asForm()->acceptJson()->post($base . '/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => config('services.sso.client_id'),
        'client_secret' => config('services.sso.client_secret'),
        'redirect_uri' => config('services.sso.redirect_uri'),
        'code' => (string) $request->query('code'),
    ]);
    if (! $tokenResponse->successful()) {
        return redirect()->route('login')->withErrors(['email' => 'SSO token exchange gagal.']);
    }
    $accessToken = $tokenResponse->json('access_token');

    // 2) Ambil profil user dari SSO
    $userResponse = Http::withToken($accessToken)->acceptJson()->get($base . '/api/user');
    if (! $userResponse->successful()) {
        return redirect()->route('login')->withErrors(['email' => 'Gagal mengambil data user SSO.']);
    }
    $ssoUser = $userResponse->json('data', $userResponse->json());

    $ssoId = ! empty($ssoUser['id']) ? (int) $ssoUser['id'] : null;
    $nik = ! empty($ssoUser['nik']) ? trim((string) $ssoUser['nik']) : null;
    $username = ! empty($ssoUser['username']) ? trim((string) $ssoUser['username']) : null;
    $email = ! empty($ssoUser['email']) ? trim((string) $ssoUser['email']) : null;

    if (! $ssoId && ! $nik && ! $email && ! $username) {
        return redirect()->route('login')->withErrors(['email' => 'Data SSO tidak lengkap (identitas kosong).']);
    }

    // 3) Cocokkan user lokal: sso_id -> nik -> email -> username (termasuk soft-deleted).
    //    Fallback identitas hanya untuk baris belum tertaut / sso_id sama agar
    //    tidak membajak akun lokal milik user SSO lain.
    $localUser = $ssoId ? User::withTrashed()->where('sso_id', $ssoId)->first() : null;
    if (! $localUser) {
        $matchUnlinked = fn (string $column, ?string $value) => ($value !== null && $value !== '')
            ? User::withTrashed()
                ->where($column, $value)
                ->where(fn ($q) => $q->whereNull('sso_id')->when($ssoId, fn ($q2) => $q2->orWhere('sso_id', $ssoId)))
                ->first()
            : null;
        $localUser = $matchUnlinked('nik', $nik) ?? $matchUnlinked('email', $email) ?? $matchUnlinked('username', $username);
    }

    // Akun nonaktif tidak boleh login lewat SSO (konsisten dengan login lokal).
    if ($localUser && (int) $localUser->status === 0) {
        return redirect()->route('login')->withErrors(['email' => 'Akun anda telah dinonaktifkan. Silahkan hubungi administrator.']);
    }

    // 4) Upsert + simpan password hash SSO (source of truth). Role TIDAK diambil
    //    dari SSO: user lama mempertahankan role lokal, user baru dapat default lokal.
    $attributes = [
        'sso_id' => $ssoId ?: $localUser?->sso_id,
        'sso_sync_version' => $ssoUser['sync_version'] ?? $localUser?->sso_sync_version,
        'sso_synced_at' => now(),
        'nik' => $nik ?? $localUser?->nik,
        'name' => ! empty($ssoUser['name']) ? trim((string) $ssoUser['name']) : ($localUser?->name ?? $nik ?? $username ?? ('sso_' . ($ssoId ?: 'user'))),
        'username' => $username ?: ($localUser?->username ?? $nik ?? ('sso_' . $ssoId)),
        'email' => $email ?: ($localUser?->email ?? (Str::slug($nik ?? $username ?? ('sso-' . $ssoId)) . '@sso.local')),
    ];

    if (is_string($ssoUser['password'] ?? null) && $ssoUser['password'] !== '') {
        $attributes['password'] = $ssoUser['password']; // hash dari SSO
    }

    $valueOwner = function (string $column, ?string $value, ?int $ignoreId = null) {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return User::withTrashed()
            ->where($column, $value)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->first();
    };
    $uniqueValue = function (string $column, string $desired, ?int $ignoreId = null) use ($valueOwner, $attributes): string {
        $ssoKey = (int) ($attributes['sso_id'] ?? 0);

        if ($column === 'email') {
            $localPart = Str::before($desired, '@') ?: 'user';
            $domain = Str::contains($desired, '@') ? (Str::after($desired, '@') ?: 'sso.local') : 'sso.local';
            $candidate = $localPart . '_sso_' . $ssoKey . '@' . $domain;
            $i = 1;
            while ($valueOwner('email', $candidate, $ignoreId)) {
                $candidate = $localPart . '_sso_' . $ssoKey . '_' . $i++ . '@' . $domain;
            }

            return $candidate;
        }

        $base = $desired !== '' ? $desired : 'sso';
        $candidate = $base . '_sso_' . $ssoKey;
        $i = 1;
        while ($valueOwner('username', $candidate, $ignoreId)) {
            $candidate = $base . '_sso_' . $ssoKey . '_' . $i++;
        }

        return $candidate;
    };

    if ($localUser) {
        // Guard unique: jangan menimpa username/email milik user lokal lain.
        if ($valueOwner('username', $attributes['username'], $localUser->id)) {
            $fallback = (string) $localUser->username;
            if ($fallback === '' || $valueOwner('username', $fallback, $localUser->id)) {
                $fallback = $uniqueValue('username', (string) $attributes['username'], $localUser->id);
            }
            Log::warning('SSO login: username bentrok dengan user lokal lain, memakai fallback', [
                'local_id' => $localUser->id,
                'username' => $attributes['username'],
            ]);
            $attributes['username'] = $fallback;
        }

        if ($valueOwner('email', $attributes['email'], $localUser->id)) {
            $fallback = (string) $localUser->email;
            if ($fallback === '' || filter_var($fallback, FILTER_VALIDATE_EMAIL) === false || $valueOwner('email', $fallback, $localUser->id)) {
                $fallback = $uniqueValue('email', (string) $attributes['email'], $localUser->id);
            }
            Log::warning('SSO login: email bentrok dengan user lokal lain, memakai fallback', [
                'local_id' => $localUser->id,
                'email' => $attributes['email'],
            ]);
            $attributes['email'] = $fallback;
        }

        if (empty($localUser->email_verified_at)) {
            $attributes['email_verified_at'] = now();
        }

        if ($localUser->trashed()) {
            $localUser->restore();
        }
        $localUser->fill($attributes)->save();
    } else {
        if (! $ssoId) {
            return redirect()->route('login')->withErrors(['email' => 'Data SSO tidak lengkap (ID kosong).']);
        }

        if ($valueOwner('username', $attributes['username'])) {
            $attributes['username'] = $uniqueValue('username', (string) $attributes['username']);
        }
        if ($valueOwner('email', $attributes['email'])) {
            $attributes['email'] = $uniqueValue('email', (string) $attributes['email']);
        }

        $configuredRole = strtolower(trim((string) config('services.sso.default_role', 'user')));
        $attributes['email_verified_at'] = now();
        $attributes['password'] = $attributes['password'] ?? bcrypt(Str::random(32));
        $attributes['role'] = ($configuredRole !== '' && DB::table('roles')->where('slug', $configuredRole)->exists()) ? $configuredRole : 'user';
        $attributes['status'] = 1;
        $localUser = User::create($attributes);
    }

    Auth::login($localUser, true);
    $request->session()->regenerate();

    return redirect()->intended('/dashboard');
};

Route::get('/auth/sso/callback', $ssoCallback)->middleware('web')->name('auth.sso.callback');
Route::get('/auth/sso-callback', $ssoCallback)->middleware('web');

// Middleware auth group untuk semua user yang sudah login
Route::middleware(['auth'])->group(function () {
    Route::resource('pengajuan', \App\Http\Controllers\User\PengajuanController::class)->names('user.pengajuan');
    // Route::resource skip method `show` di projek ini â†’ daftarkan eksplisit.
    Route::get('pengajuan/{pengajuan}', [\App\Http\Controllers\User\PengajuanController::class, 'show'])->name('user.pengajuan.show');
    Route::post('pengajuan/{pengajuan}/start', [\App\Http\Controllers\User\PengajuanController::class, 'start'])->name('user.pengajuan.start');
    Route::post('pengajuan/{pengajuan}/close', [\App\Http\Controllers\User\PengajuanController::class, 'close'])->name('user.pengajuan.close');
    Route::post('pengajuan/{pengajuan}/message', [\App\Http\Controllers\User\PengajuanController::class, 'message'])->name('user.pengajuan.message');
    Route::post('pengajuan/{pengajuan}/confirm', [\App\Http\Controllers\User\PengajuanController::class, 'confirm'])->name('user.pengajuan.confirm');
    Route::post('pengajuan/{pengajuan}/assign', [\App\Http\Controllers\User\PengajuanController::class, 'assign'])->name('user.pengajuan.assign');
    Route::get('/dashboard', function () {
        $user = auth()->user();

        // Dinamis: pilih dashboard sesuai permission di DB
        if ($user->hasPermission('dashboard.it')) {
            return redirect()->route('admin.dashboard');
        }
        if ($user->hasPermission('dashboard.ipsrs')) {
            return redirect()->route('admin.ipsrs.dashboard');
        }

        return redirect()->route('user.dashboard');
    })->name('dashboard');

    // User routes
    Route::get('/user/dashboard', [UserController::class, 'dashboard'])->name('user.dashboard');
    Route::get('/information', [InformationController::class, 'index'])->name('user.information');

    // User Administrasi Umum routes - GREEN theme (Maintenance) permission protected
    Route::prefix('user/administrasi-umum')->name('user.administrasi-umum.')->middleware('permission:order|myorder')->group(function () {
        Route::get('/', [App\Http\Controllers\User\AdministrasiUmumController::class, 'index'])->name('index');
        Route::get('/order-barang', [App\Http\Controllers\User\AdministrasiUmumController::class, 'orderBarang'])->name('order-barang');
        Route::get('/order-barang/konfirmasi', [App\Http\Controllers\User\AdministrasiUmumController::class, 'orderBarangKonfirmasi'])->name('order-barang.konfirmasi');
        Route::get('/order-barang/tutup', [App\Http\Controllers\User\AdministrasiUmumController::class, 'orderBarangTutup'])->name('order-barang.tutup');
        Route::get('/order-barang/reject', [App\Http\Controllers\User\AdministrasiUmumController::class, 'orderBarangReject'])->name('order-barang.reject');
        Route::get('/dokumen', [App\Http\Controllers\User\AdministrasiUmumController::class, 'dokumen'])->name('dokumen');
        Route::get('/formulir', [App\Http\Controllers\User\AdministrasiUmumController::class, 'formulir'])->name('formulir');
        Route::get('/prosedur', [App\Http\Controllers\User\AdministrasiUmumController::class, 'prosedur'])->name('prosedur');

        // Order Perbaikan Routes - page terpisah for create (GREEN)
        Route::prefix('order-perbaikan')->name('order-perbaikan.')->group(function () {
            Route::get('/', [App\Http\Controllers\User\AdministrasiUmumController::class, 'indexOrderPerbaikan'])->name('index');
            Route::get('/create', [App\Http\Controllers\User\AdministrasiUmumController::class, 'createOrderPerbaikan'])->name('create')->middleware('permission:order|myorder');
            Route::post('/', [App\Http\Controllers\User\PengajuanController::class, 'store'])->name('store')->middleware('permission:order|myorder');
            Route::get('/{orderPerbaikan}', [App\Http\Controllers\User\AdministrasiUmumController::class, 'showOrderPerbaikan'])->name('show');
            Route::post('/{orderPerbaikan}/konfirmasi-selesai', [App\Http\Controllers\User\AdministrasiUmumController::class, 'confirmOrderPerbaikan'])->name('konfirmasi-selesai');
            Route::get('/{orderPerbaikan}/edit', [App\Http\Controllers\User\AdministrasiUmumController::class, 'editOrderPerbaikan'])->name('edit')->middleware('permission:order|myorder');
            Route::put('/{orderPerbaikan}', [App\Http\Controllers\User\AdministrasiUmumController::class, 'updateOrderPerbaikan'])->name('update')->middleware('permission:order|myorder');
            Route::delete('/{orderPerbaikan}', [App\Http\Controllers\User\AdministrasiUmumController::class, 'deleteOrderPerbaikan'])->name('delete')->middleware('permission:order|myorder');
        });
    });

    Route::prefix('ticket')->name('user.ticket.')->middleware('permission:ticket|myticket')->group(function () {
        Route::get('/', [TicketController::class, 'index'])->name('index');
        Route::get('/create', [TicketController::class, 'create'])->name('create')->middleware('permission:ticket|myticket');
        Route::post('/store', [\App\Http\Controllers\User\PengajuanController::class, 'store'])->name('store')->middleware('permission:ticket|myticket');
        Route::get('/{ticket}', [TicketController::class, 'show'])->name('show');
        Route::get('/{ticket}/edit', [TicketController::class, 'edit'])->name('edit')->middleware('permission:ticket|myticket');
        Route::put('/{ticket}', [TicketController::class, 'update'])->name('update')->middleware('permission:ticket|myticket');
        // Daftar ini harus memuat SEMUA status kanonik (open, in_progress,
        // ditutup, confirmed, rejected) plus alias lama (closed, tutup,
        // pending, pending_confirmation) supaya URL/bookmark lama tetap jalan.
        // Sebelumnya `ditutup` dan `rejected` tidak ada di sini sehingga
        // /ticket/status/ditutup ditolak route (302) meski controller siap.
        Route::get('/status/{status}', [TicketController::class, 'filterByStatus'])
            ->name('filter.status')
            ->where('status', 'all|open|pending|pending_confirmation|in_progress|closed|tutup|ditutup|confirmed|rejected');
        Route::post('/{ticket}/confirm', [TicketController::class, 'confirm'])->name('confirm');
        Route::post('/{ticket}/reply', [TicketController::class, 'reply'])->name('reply');
    });
    // FIX duplicate name user.ticket.reply (sebelumnya bentrok dengan ticket/{ticket}/reply di atas) â€” ganti jadi user.ticket.reply.legacy agar artisan optimize bisa cache
    Route::post('/tickets/{ticket}/reply', [TicketController::class, 'reply'])->name('user.ticket.reply.legacy')->middleware('permission:ticket|myticket');
    Route::delete('/tickets/{ticket}', [TicketController::class, 'destroy'])->name('user.ticket.destroy')->middleware('permission:ticket|myticket');

    Route::get('/faq', [FAQController::class, 'index'])->name('user.faq')->middleware('permission:knowledge');
    Route::get('/knowledge-base', [KnowledgeBaseController::class, 'index'])->name('user.knowledge-base')->middleware('permission:knowledge');
    Route::get('/profile', [UserController::class, 'profile'])->name('user.profile');
    Route::put('/profile', [UserController::class, 'updateProfile'])->name('user.profile.update');
    Route::put('/change-password', [UserController::class, 'changePassword'])->name('user.password.update');
    Route::get('/settings', [UserSettingsController::class, 'index'])->name('user.settings');
    Route::post('/settings', [UserSettingsController::class, 'update'])->name('user.settings.update');
    Route::post('/feedback', [UserFeedbackController::class, 'store'])
        ->name('user.feedback.store');

    // Fitur admin â€” URL datar tanpa prefix (nama route tetap berawalan admin.).
    // Fitur user terpisah (user/ticket/*, user/administrasi-umum/*) karena beda layout.
    Route::name('admin.')->middleware('permission:layout.admin')->group(function () {
        // Dashboard IT - BLUE theme, requires permission
        Route::get('/it-dashboard', [AdminController::class, 'dashboard'])->name('dashboard')->middleware('permission:dashboard.it');

        // Permission Management
        Route::prefix('permissions')->name('permissions.')->middleware('permission:permission')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\PermissionController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Admin\PermissionController::class, 'store'])->name('store');
            Route::put('/{permission}', [\App\Http\Controllers\Admin\PermissionController::class, 'update'])->name('update');
            Route::delete('/{permission}', [\App\Http\Controllers\Admin\PermissionController::class, 'destroy'])->name('destroy');
            Route::post('/role', [\App\Http\Controllers\Admin\PermissionController::class, 'updateRole'])->name('role.update');
            Route::put('/user/{user}', [\App\Http\Controllers\Admin\PermissionController::class, 'updateUser'])->name('user.update');
    });

    Route::resource('roles', RoleController::class)->middleware('permission:role');

        // Master Data Routes - GREEN not for admin IT? Keep BLUE for IT but permission protected
        // only() : controller hanya punya index/store/update/destroy (+toggle-status positions).
        // Tanpa only(), route show/create/edit (GET) 500 karena method tidak ada,
        // dan show {x} men-shadow GET /master/{type}/data di bawah.
        Route::prefix('master')->name('master.')->middleware('permission:master')->group(function () {
            Route::get('/', [MasterDataController::class, 'index'])->name('index');
            Route::resource('departments', DepartmentController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('permission:master');
            Route::resource('buildings', BuildingController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('permission:master');
            Route::resource('locations', LocationController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('permission:master');
            Route::resource('kategori-pengajuan', KategoriPengajuanController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('permission:master');
            Route::resource('jenis-pengajuan', JenisPengajuanController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('permission:master');
            Route::resource('positions', PositionController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('permission:master');
            Route::patch('positions/{position}/toggle-status', [PositionController::class, 'toggleStatus'])->name('positions.toggle-status')->middleware('permission:master');

            // Bulk action dan update limit routes
            Route::post('/{type}/bulk-action', [MasterDataController::class, 'bulkAction'])->name('bulk-action')->middleware('permission:master');
            Route::post('/{type}/update-limit', [MasterDataController::class, 'updateLimit'])->name('update-limit')->middleware('permission:master');
            Route::post('/save-settings', [MasterDataController::class, 'saveSettings'])->name('saveSettings')->middleware('permission:master');
            Route::get('/{type}/data', [MasterDataController::class, 'getData'])->name('getData');
        });

        // User Management routes - permission protected
        Route::middleware('permission:user')->group(function () {
            Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
            Route::get('/users/create', [UserManagementController::class, 'create'])->name('users.create')->middleware('permission:user');
            Route::post('/users', [UserManagementController::class, 'store'])->name('users.store')->middleware('permission:user');
            Route::get('/users/{user}/edit', [UserManagementController::class, 'edit'])->name('users.edit')->middleware('permission:user');
            Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('users.update')->middleware('permission:user');
            Route::delete('/users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy')->middleware('permission:user');
        });

        // Admin ticket routes - BLUE theme (ticket IT) permission protected
        // Tiket milik sendiri di shell admin (wajib sebelum wildcard {ticket}).
        Route::get('/tickets/myticket', [TicketAdminController::class, 'myticket'])
            ->name('tickets.myticket')->middleware('permission:myticket');
        Route::get('/tickets/myticket/create', [TicketAdminController::class, 'createMyticket'])
            ->name('tickets.myticket.create')->middleware('permission:myticket');
        Route::post('/tickets/myticket', [TicketAdminController::class, 'storeMyticket'])
            ->name('tickets.myticket.store')->middleware('permission:myticket');
        Route::get('/tickets/myticket/{ticket}/edit', [TicketAdminController::class, 'editMyticket'])
            ->name('tickets.myticket.edit')->middleware('permission:myticket');
        Route::put('/tickets/myticket/{ticket}', [TicketAdminController::class, 'updateMyticket'])
            ->name('tickets.myticket.update')->middleware('permission:myticket');
        Route::delete('/tickets/myticket/{ticket}', [TicketAdminController::class, 'destroyMyticket'])
            ->name('tickets.myticket.destroy')->middleware('permission:myticket');
        Route::get('/tickets/myticket/{ticket}', [TicketAdminController::class, 'showMyticket'])
            ->name('tickets.myticket.show')->middleware('permission:myticket');
        Route::prefix('tickets')->name('tickets.')->middleware('permission:ticket')->group(function () {
            Route::get('/all', [TicketAdminController::class, 'all'])->name('all');
            Route::get('/open', [TicketAdminController::class, 'open'])->name('open');
            Route::get('/in-progress', [TicketAdminController::class, 'inProgress'])->name('in-progress');
            Route::get('/closed', [TicketAdminController::class, 'closed'])->name('closed');
            Route::prefix('history')->name('history.')->group(function () {
                Route::get('/', [TicketAdminController::class, 'history'])->name('index');
                Route::get('/{ticket}', [TicketAdminController::class, 'historyShow'])->name('show');
            });

            Route::get('/', [TicketAdminController::class, 'index'])->name('index');
            Route::get('/{ticket}', [TicketAdminController::class, 'show'])->name('show');
            Route::put('/{ticket}', [TicketAdminController::class, 'update'])->name('update');
            Route::put('/{ticket}/priority', [TicketAdminController::class, 'updatePriority'])->name('priority');
            Route::post('/{ticket}/respond', [TicketAdminController::class, 'respond'])->name('respond');
        });

        // (grup legacy admin/ticket/* dihapus â€” admin memakai tickets.* di atas)

        // Report (berbasis model baru) - permission protected
        Route::prefix('reports')->name('reports.')->middleware('permission:report')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('index');
            Route::post('/export', [ReportController::class, 'export'])->name('export');
        });

        // Report SIRS (Tiket IT / SIRS) - berbasis model Pengajuan
        Route::prefix('report-sirs')->name('report-sirs.')->middleware('permission:report.sirs')->group(function () {
            Route::get('/', [ReportController::class, 'sirs'])->name('index');
            Route::post('/export', [ReportController::class, 'exportSirs'])->name('export');
        });

        // Detail pengajuan (unified: Tiket IT & Order IPSRS) - dipakai report & halaman admin lain
        // URI admin/* supaya tidak bentrok dengan route `pengajuan/{pengajuan}` milik user.
        Route::prefix('admin/pengajuan')->name('pengajuan.')->middleware('permission:report|report.sirs')->group(function () {
            Route::get('/{pengajuan}', [PengajuanController::class, 'show'])->name('show');
        });

        // Feedback routes - permission protected
        Route::get('/feedback', [FeedbackController::class, 'index'])->name('feedback.index')->middleware('permission:feedback');
        Route::post('/feedback/{feedback}/reply', [FeedbackController::class, 'reply'])->name('feedback.reply')->middleware('permission:dashboard.it');
        Route::delete('/feedback/{feedback}', [FeedbackController::class, 'destroy'])->name('feedback.destroy')->middleware('permission:dashboard.it');

        // Admin Notifications routes - permission
        Route::prefix('notifications')->name('notifications.')->middleware('permission:notification')->group(function () {
            Route::get('/', [AdminNotificationController::class, 'index'])->name('index');
            Route::post('/{id}/mark-as-read', [AdminNotificationController::class, 'markAsRead'])->name('mark-as-read');
            Route::post('/mark-all-as-read', [AdminNotificationController::class, 'markAllAsRead'])->name('mark-all-as-read');
            Route::post('/delete-old', [AdminNotificationController::class, 'deleteOld'])->name('delete-old');
            Route::post('/settings', [AdminNotificationController::class, 'updateSettings'])->name('settings.update');
            Route::delete('/{id}', [AdminNotificationController::class, 'delete'])->name('delete');
            Route::delete('/', [AdminNotificationController::class, 'deleteAll'])->name('delete-all');
        });

        // Audit Logs - permission protected (fitur auto-capture created/updated/deleted)
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index')->middleware('permission:audit.logs');
        Route::get('/audit-logs/{id}', [AuditLogController::class, 'show'])->name('audit-logs.show')->middleware('permission:audit.logs');
        Route::get('/it-dashboard/stats', [AdminController::class, 'getStats'])->name('dashboard.stats')->middleware('permission:dashboard.it');

        // Tickets History (index/show ikut grup tickets.* di atas; di sini tinggal export)
        Route::post('tickets/history/export', [TicketAdminController::class, 'exportHistory'])->name('tickets.history.export')->middleware('permission:ticket');

        // (FCM Monitoring cukup lewat grup /fcm di bawah â€” nama route fcm.*)

      
        Route::get('/ipsrs-dashboard', [AdministrasiUmumDashboardController::class, 'index'])
            ->name('ipsrs.dashboard')->middleware('permission:dashboard.ipsrs');
        Route::get('/ipsrs-dashboard/stats', [AdministrasiUmumDashboardController::class, 'stats'])
            ->name('ipsrs.stats')->middleware('permission:dashboard.ipsrs');

        // Order milik sendiri â€” di luar grup order.* agar satu menu cukup satu
        // permission (myorder), tanpa batasan lain. Wajib sebelum wildcard.
        Route::get('/order-perbaikan/myorder', [OrderPerbaikanController::class, 'myorder'])
            ->name('order-perbaikan.myorder')->middleware('permission:myorder');
        Route::get('/order-perbaikan/myorder/create', [OrderPerbaikanController::class, 'createMyorder'])
            ->name('order-perbaikan.myorder.create')->middleware('permission:myorder');
        Route::post('/order-perbaikan/myorder', [OrderPerbaikanController::class, 'storeMyorder'])
            ->name('order-perbaikan.myorder.store')->middleware('permission:myorder');
        Route::get('/order-perbaikan/myorder/{orderPerbaikan}/edit', [OrderPerbaikanController::class, 'editMyorder'])
            ->name('order-perbaikan.myorder.edit')->middleware('permission:myorder');
        Route::put('/order-perbaikan/myorder/{orderPerbaikan}', [OrderPerbaikanController::class, 'updateMyorder'])
            ->name('order-perbaikan.myorder.update')->middleware('permission:myorder');
        Route::delete('/order-perbaikan/myorder/{orderPerbaikan}', [OrderPerbaikanController::class, 'destroyMyorder'])
            ->name('order-perbaikan.myorder.destroy')->middleware('permission:myorder');
        Route::get('/order-perbaikan/myorder/{orderPerbaikan}', [OrderPerbaikanController::class, 'showMyorder'])
            ->name('order-perbaikan.myorder.show')->middleware('permission:myorder');

        Route::prefix('order-perbaikan')->name('order-perbaikan.')->middleware('permission:order')->group(function () {
            Route::get('/', [OrderPerbaikanController::class, 'index'])->name('index');
            Route::get('/filter/{type}/{value}', [OrderPerbaikanController::class, 'filterOrders'])->name('filter');
            Route::get('/in-progress', [OrderPerbaikanController::class, 'inProgress'])->name('in-progress');
            Route::get('/confirmed', [OrderPerbaikanController::class, 'confirmed'])->name('confirmed');
            Route::get('/rejected', [OrderPerbaikanController::class, 'rejected'])->name('rejected');
            Route::get('/rendah', [OrderPerbaikanController::class, 'rendah'])->name('rendah');
            Route::get('/sedang', [OrderPerbaikanController::class, 'sedang'])->name('sedang');
            Route::get('/tinggi', [OrderPerbaikanController::class, 'tinggi'])->name('tinggi');
            Route::get('/total', [OrderPerbaikanController::class, 'total'])->name('total');

            Route::post('/export', [OrderPerbaikanController::class, 'export'])->name('export-data');

            Route::get('/{orderPerbaikan}', [OrderPerbaikanController::class, 'show'])->name('show');
            Route::put('/{orderPerbaikan}/priority', [OrderPerbaikanController::class, 'updatePriority'])->name('priority');
            Route::put('/{orderPerbaikan}/update-status', [OrderPerbaikanController::class, 'updateStatus'])->name('update-status');
            Route::post('/{orderPerbaikan}/confirm', [OrderPerbaikanController::class, 'confirm'])->name('confirm');
            Route::post('/{orderPerbaikan}/reject', [OrderPerbaikanController::class, 'reject'])->name('reject');
            Route::post('/{orderPerbaikan}/complete', [OrderPerbaikanController::class, 'complete'])->name('complete');
            Route::post('/{orderPerbaikan}/start', [OrderPerbaikanController::class, 'start'])->name('start');
        });
    });

    // User Notification Routes
    Route::prefix('user/notifications')->name('user.notifications.')->group(function () {
        Route::get('/', [UserNotificationController::class, 'index'])->name('index');
        Route::post('/{id}/mark-as-read', [UserNotificationController::class, 'markAsRead'])->name('mark-as-read');
        Route::post('/mark-all-as-read', [UserNotificationController::class, 'markAllAsRead'])->name('mark-all-as-read');
        Route::post('/delete-old', [UserNotificationController::class, 'deleteOld'])->name('delete-old');
        Route::post('/settings', [UserNotificationController::class, 'updateSettings'])->name('settings.update');
    });

    // FCM Manual Monitoring at /fcm (alias for admin, murni permission)
    Route::get('/fcm', [FcmMonitoringController::class, 'index'])->name('fcm.index')->middleware('permission:fcm');
    Route::get('/fcm/logs', [FcmMonitoringController::class, 'logs'])->name('fcm.logs')->middleware('permission:fcm');
    Route::post('/fcm/logs/clear', [FcmMonitoringController::class, 'clearLog'])->name('fcm.logs.clear')->middleware('permission:fcm');
    Route::post('/fcm/test', [FcmMonitoringController::class, 'sendTest'])->name('fcm.test')->middleware('permission:fcm');
    Route::post('/fcm/jobs/retry/{id}', [FcmMonitoringController::class, 'retryFailed'])->name('fcm.jobs.retryFailed')->middleware('permission:fcm');
    Route::post('/fcm/jobs/forget/{id}', [FcmMonitoringController::class, 'forgetFailed'])->name('fcm.jobs.forgetFailed')->middleware('permission:fcm');
    Route::post('/fcm/jobs/flush', [FcmMonitoringController::class, 'flushFailed'])->name('fcm.jobs.flushFailed')->middleware('permission:fcm');
});

// (Grup legacy administrasi-umum/* dihapus â€” tanpa prefix, URL lama kini
// jatuh ke fallback login di bawah.)

Route::fallback(function () {
    return redirect()->route('login');
});
