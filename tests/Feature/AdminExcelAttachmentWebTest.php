<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\JenisPengajuan;
use App\Models\KategoriPengajuan;
use App\Models\Pengajuan;
use App\Models\PengajuanLampiran;
use App\Models\PengajuanPesan;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

/**
 * Lampiran Excel lewat halaman web admin: tiket IT (respond/update) dan
 * order perbaikan (update-status, order saya), plus render kartu dokumen
 * pada halaman detail & modal.
 */
class AdminExcelAttachmentWebTest extends TestCase
{
    use RefreshDatabase, SeedsAccessControl;

    private const MIME_XLS = 'application/vnd.ms-excel';

    private const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    protected Department $department;

    protected KategoriPengajuan $kategoriIt;

    protected KategoriPengajuan $kategoriUmum;

    protected User $admin;

    protected User $ipsrs;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedRolePermissions();

        Position::firstOrCreate(['name' => 'User', 'code' => 'user'], ['name' => 'User', 'code' => 'user', 'status' => true]);
        $this->department = Department::firstOrCreate(
            ['name' => 'IT', 'code' => 'IT'],
            ['name' => 'IT', 'code' => 'IT', 'status' => 1]
        );

        $jenisIt = JenisPengajuan::where('code', 'IT')->firstOrFail();
        $jenisUmum = JenisPengajuan::where('code', 'IPSRS')->firstOrFail();

        $this->kategoriIt = KategoriPengajuan::create(['name' => 'Hardware', 'code' => 'HW', 'status' => 1]);
        $this->kategoriIt->syncJenis([$jenisIt->id]);

        $this->kategoriUmum = KategoriPengajuan::create(['name' => 'Perbaikan', 'code' => 'PRB', 'status' => 1]);
        $this->kategoriUmum->syncJenis([$jenisUmum->id]);

        // Scope role_kategori: admin → kategori IT, ipsrs → kategori umum.
        Role::where('slug', 'admin')->firstOrFail()->kategoris()->sync([$this->kategoriIt->id]);
        Role::where('slug', 'ipsrs')->firstOrFail()->kategoris()->sync([$this->kategoriUmum->id]);

        $this->admin = User::create([
            'name' => 'Admin IT', 'email' => 'admin-web@example.com', 'password' => Hash::make('123'),
            'phone' => '0812', 'position' => 'IT', 'role' => 'admin', 'department' => 'IT',
            'department_id' => $this->department->id, 'status' => 1,
        ]);

        $this->ipsrs = User::create([
            'name' => 'Admin IPSRS', 'email' => 'ipsrs-web@example.com', 'password' => Hash::make('123'),
            'phone' => '0813', 'position' => 'IT', 'role' => 'ipsrs', 'department' => 'IT',
            'department_id' => $this->department->id, 'status' => 1,
        ]);
    }

    private function xlsx(string $name = 'rekap.xlsx', int $kb = 300): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, self::MIME_XLSX);
    }

    private function makePengajuan(KategoriPengajuan $kategori, ?User $pemohon = null, array $files = []): Pengajuan
    {
        $pemohon ??= $this->admin;

        return app(\App\Services\Pengajuan\PengajuanService::class)->create($pemohon, [
            'kategori_id' => $kategori->id,
            'deskripsi' => 'Butuh lampiran Excel',
            'prioritas' => 'medium',
        ], $files);
    }

    public function test_admin_respond_tiket_dengan_excel_tersimpan(): void
    {
        $ticket = $this->makePengajuan($this->kategoriIt);

        $this->actingAs($this->admin)
            ->post(route('admin.tickets.respond', $ticket), [
                'notes' => 'Ini rekap pengecekan.',
                'status' => 'in_progress',
                'photo' => $this->xlsx('rekap-pengecekan.xlsx'),
            ])
            ->assertRedirect();

        $lampiran = PengajuanLampiran::where('pengajuan_id', $ticket->id)->firstOrFail();
        $this->assertSame('admin_response', $lampiran->kind);
        $this->assertTrue($lampiran->isSpreadsheet());
        $this->assertSame('rekap-pengecekan.xlsx', $lampiran->original_name);
        Storage::disk('public')->assertExists($lampiran->path);
    }

    public function test_admin_update_tiket_dengan_excel_tersimpan(): void
    {
        $ticket = $this->makePengajuan($this->kategoriIt);

        $this->actingAs($this->admin)
            ->put(route('admin.tickets.update', $ticket), [
                'notes' => 'Balasan dengan lampiran',
                'action' => 'reply',
                'photo' => $this->xlsx('balasan.xlsx'),
            ])
            ->assertRedirect();

        $pesan = PengajuanPesan::where('pengajuan_id', $ticket->id)->latest('id')->firstOrFail();
        $lampiran = PengajuanLampiran::where('pesan_id', $pesan->id)->firstOrFail();
        $this->assertTrue($lampiran->isSpreadsheet());
    }

    public function test_admin_respond_tiket_menolak_ekstensi_berbahaya(): void
    {
        $ticket = $this->makePengajuan($this->kategoriIt);

        $this->actingAs($this->admin)
            ->post(route('admin.tickets.respond', $ticket), [
                'notes' => 'Coba file berbahaya',
                'status' => 'in_progress',
                'photo' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
            ])
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, PengajuanLampiran::count());
    }

    public function test_admin_order_perbaikan_update_status_dengan_excel(): void
    {
        $order = $this->makePengajuan($this->kategoriUmum, $this->ipsrs);

        $this->actingAs($this->ipsrs)
            ->put(route('admin.order-perbaikan.update-status', $order), [
                'status' => 'in_progress',
                'follow_up' => 'Lampiran hasil pengecekan',
                'lampiran' => $this->xlsx('pengecekan.xlsx'),
            ])
            ->assertRedirect();

        $lampiran = PengajuanLampiran::where('pengajuan_id', $order->id)->firstOrFail();
        $this->assertTrue($lampiran->isSpreadsheet());
        $this->assertSame('admin_response', $lampiran->kind);
        $this->assertNotNull($lampiran->pesan_id);
    }

    public function test_admin_order_perbaikan_update_status_menolak_ekstensi_berbahaya(): void
    {
        $order = $this->makePengajuan($this->kategoriUmum, $this->ipsrs);

        $this->actingAs($this->ipsrs)
            ->put(route('admin.order-perbaikan.update-status', $order), [
                'status' => 'in_progress',
                'lampiran' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
            ])
            ->assertSessionHasErrors('lampiran');

        $this->assertSame(0, PengajuanLampiran::count());
    }

    public function test_myorder_store_dan_update_dengan_excel(): void
    {
        $this->actingAs($this->ipsrs)
            ->post(route('admin.order-perbaikan.myorder.store'), [
                'kategori_id' => $this->kategoriUmum->id,
                'keluhan' => 'Order dengan Excel',
                'prioritas' => 'medium',
                'tanggal' => now()->toDateString(),
                'foto' => $this->xlsx('order-awal.xlsx'),
            ])
            ->assertRedirect();

        $order = Pengajuan::where('deskripsi', 'Order dengan Excel')->firstOrFail();
        $awal = $order->lampirans()->firstOrFail();
        $this->assertTrue($awal->isSpreadsheet());
        $this->assertSame('initial', $awal->kind);

        $this->actingAs($this->ipsrs)
            ->put(route('admin.order-perbaikan.myorder.update', $order), [
                'kategori_id' => $this->kategoriUmum->id,
                'keluhan' => 'Order diperbarui',
                'prioritas' => 'high',
                'foto' => $this->xlsx('order-baru.xlsx'),
            ])
            ->assertRedirect();

        $lampirans = $order->fresh('lampirans')->lampirans;
        $this->assertCount(1, $lampirans);
        $this->assertSame('order-baru.xlsx', $lampirans->first()->original_name);
        $this->assertTrue($lampirans->first()->isSpreadsheet());
    }

    public function test_user_administrasi_umum_store_order_dengan_excel(): void
    {
        $this->actingAs($this->ipsrs)
            ->post(route('user.administrasi-umum.order-perbaikan.store'), [
                'kategori_id' => $this->kategoriUmum->id,
                'deskripsi' => 'Order user dengan Excel',
                'prioritas' => 'low',
                'photos' => [$this->xlsx('user-order.xlsx')],
            ])
            ->assertRedirect();

        $order = Pengajuan::where('deskripsi', 'Order user dengan Excel')->firstOrFail();
        $lampiran = $order->lampirans()->firstOrFail();
        $this->assertTrue($lampiran->isSpreadsheet());
    }

    public function test_halaman_detail_admin_merender_kartu_excel(): void
    {
        $ticket = $this->makePengajuan($this->kategoriIt, $this->admin, [$this->xlsx('laporan-tiket.xlsx')]);

        $this->actingAs($this->admin)
            ->get(route('admin.tickets.show', $ticket))
            ->assertStatus(200)
            ->assertSee('Excel')
            ->assertSee('laporan-tiket.xlsx')
            ->assertSee('bg-green-50', false);
    }

    public function test_halaman_detail_order_perbaikan_merender_kartu_excel(): void
    {
        $order = $this->makePengajuan($this->kategoriUmum, $this->ipsrs, [$this->xlsx('laporan-order.xlsx')]);

        $this->actingAs($this->ipsrs)
            ->get(route('admin.order-perbaikan.show', $order))
            ->assertStatus(200)
            ->assertSee('Excel')
            ->assertSee('laporan-order.xlsx')
            ->assertSee('bg-green-50', false);
    }

    public function test_modal_myticket_dan_myorder_merender_kartu_excel(): void
    {
        $ticket = $this->makePengajuan($this->kategoriIt, $this->admin, [$this->xlsx('modal-tiket.xlsx')]);

        $this->actingAs($this->admin)
            ->get(route('admin.tickets.myticket.show', $ticket).'?modal=1')
            ->assertStatus(200)
            ->assertSee('Excel')
            ->assertSee('modal-tiket.xlsx')
            ->assertSee('bg-green-50', false);

        $order = $this->makePengajuan($this->kategoriUmum, $this->ipsrs, [$this->xlsx('modal-order.xlsx')]);

        $this->actingAs($this->ipsrs)
            ->get(route('admin.order-perbaikan.myorder.show', $order).'?modal=1')
            ->assertStatus(200)
            ->assertSee('Excel')
            ->assertSee('modal-order.xlsx')
            ->assertSee('bg-green-50', false);
    }
}
