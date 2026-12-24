<?php

namespace Tests\Feature\Api;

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
 * Lampiran Excel (.xls/.xlsx) lewat API — upload DAN data yang dikembalikan
 * GET (list & detail).
 *
 * Mobile merender semua lampiran dengan `Image.network`, jadi dokumen
 * (PDF/Excel) dikirim sebagai URL PNG placeholder (`url`/`path`), sedangkan
 * file aslinya tetap tersedia lewat `download_url`. Tes ini menjaga kontrak
 * tersebut agar tidak berubah tanpa sengaja.
 */
class PengajuanExcelApiTest extends TestCase
{
    use RefreshDatabase, SeedsAccessControl;

    private const MIME_XLS = 'application/vnd.ms-excel';

    private const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    protected Department $department;

    protected KategoriPengajuan $kategori;

    protected User $user;

    protected User $admin;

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

        $this->kategori = KategoriPengajuan::create(['name' => 'Hardware', 'code' => 'HW', 'status' => 1]);
        $this->kategori->syncJenis([$jenisIt->id]);

        // Admin harus ter-mapping ke kategori agar lolos PengajuanScopeService.
        Role::where('slug', 'admin')->firstOrFail()->kategoris()->sync([$this->kategori->id]);

        $this->user = User::create([
            'name' => 'Excel User', 'email' => 'excel-api@example.com', 'password' => Hash::make('123'),
            'phone' => '0811', 'position' => 'user', 'role' => 'user', 'department' => 'IT',
            'department_id' => $this->department->id, 'status' => 1,
        ]);

        $this->admin = User::create([
            'name' => 'Admin IT', 'email' => 'admin-excel@example.com', 'password' => Hash::make('123'),
            'phone' => '0812', 'position' => 'IT', 'role' => 'admin', 'department' => 'IT',
            'department_id' => $this->department->id, 'status' => 1,
        ]);
    }

    protected function authHeader(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    private function xlsx(string $name = 'rekap-aset.xlsx', int $kb = 300): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, self::MIME_XLSX);
    }

    private function xls(string $name = 'data-lama.xls', int $kb = 200): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, self::MIME_XLS);
    }

    /** Baris lampiran harus menunjuk ke PNG placeholder, file asli di download_url. */
    private function assertPlaceholderRow(array $row, string $expectedName, string $expectedKind = 'initial'): void
    {
        $this->assertSame($expectedName, $row['original_name']);
        $this->assertSame($expectedKind, $row['kind']);
        $this->assertSame('Excel', $row['type_label']);
        $this->assertTrue($row['is_document']);

        // `path`/`url` = placeholder yang dirender mobile.
        $this->assertStringStartsWith('pengajuan/placeholder/', $row['path']);
        $this->assertStringEndsWith('.png', $row['path']);
        $this->assertStringEndsWith($row['path'], $row['url']);
        Storage::disk('public')->assertExists($row['path']);
        $this->assertStringStartsWith("\x89PNG", Storage::disk('public')->get($row['path']), 'Placeholder harus PNG valid.');

        // File asli tetap ada dan dilayani lewat download_url/file_path.
        $this->assertStringStartsWith('pengajuan/IT/', $row['file_path']);
        $this->assertStringEndsWith('.xlsx', $row['file_path']);
        Storage::disk('public')->assertExists($row['file_path']);
        $this->assertStringEndsWith($row['file_path'], $row['download_url']);
        $this->assertNotSame($row['url'], $row['download_url']);
    }

    public function test_store_excel_lalu_get_show_dan_list_mengembalikan_placeholder(): void
    {
        $store = $this->withHeaders($this->authHeader($this->user))
            ->post('/api/pengajuan', [
                'kategori_id' => $this->kategori->id,
                'keluhan' => 'Rekap aset rusak',
                'prioritas' => 'medium',
                'photo' => $this->xlsx('rekap-aset.xlsx'),
            ], ['Accept' => 'application/json']);

        $store->assertStatus(201);
        $id = $store->json('data.id');
        $this->assertNotNull($id);

        $this->assertSame(1, PengajuanLampiran::where('pengajuan_id', $id)->count());
        $lampiran = PengajuanLampiran::where('pengajuan_id', $id)->firstOrFail();
        $this->assertTrue($lampiran->isSpreadsheet());
        Storage::disk('public')->assertExists($lampiran->path);

        // GET detail — inilah yang dipakai mobile.
        $show = $this->withHeaders($this->authHeader($this->user))
            ->getJson("/api/pengajuan/{$id}")
            ->assertStatus(200);

        $lampirans = $show->json('data.lampirans');
        $this->assertCount(1, $lampirans);
        $this->assertPlaceholderRow($lampirans[0], 'rekap-aset.xlsx');

        // `photos` adalah alias dari `lampirans`.
        $this->assertSame($lampirans, $show->json('data.photos'));

        // GET list juga harus membawa lampiran.
        $list = $this->withHeaders($this->authHeader($this->user))
            ->getJson('/api/pengajuan')
            ->assertStatus(200);

        $row = collect($list->json('data'))->firstWhere('id', $id);
        $this->assertNotNull($row, 'Pengajuan harus muncul di list.');
        $this->assertCount(1, $row['lampirans']);
        $this->assertPlaceholderRow($row['lampirans'][0], 'rekap-aset.xlsx');
    }

    public function test_reply_excel_mengembalikan_photo_urls_placeholder(): void
    {
        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($this->user, [
            'kategori_id' => $this->kategori->id,
            'deskripsi' => 'Butuh rekap',
            'prioritas' => 'medium',
        ]);

        $reply = $this->withHeaders($this->authHeader($this->user))
            ->post("/api/pengajuan/{$pengajuan->id}/reply", [
                'message' => 'Ini rekapnya',
                'photo' => $this->xlsx('rekap.xlsx'),
            ], ['Accept' => 'application/json']);

        $reply->assertStatus(200);

        $data = $reply->json('data');
        $this->assertNotEmpty($data['photo_urls'], 'photo_urls harus terisi agar mobile bisa render.');
        $this->assertStringEndsWith('.png', $data['photo_urls'][0]);
        $this->assertSame($data['photo_urls'][0], $data['photo_url']);
        $this->assertSame('Excel', $data['lampirans'][0]['type_label']);
        $this->assertStringEndsWith('.xlsx', $data['lampirans'][0]['file_path']);

        $pesan = PengajuanPesan::where('pengajuan_id', $pengajuan->id)->latest('id')->firstOrFail();
        $lampiran = PengajuanLampiran::where('pesan_id', $pesan->id)->firstOrFail();
        $this->assertTrue($lampiran->isSpreadsheet());
        $this->assertSame('user_response', $lampiran->kind);

        // Data yang sama harus muncul saat detail di-GET ulang.
        $show = $this->withHeaders($this->authHeader($this->user))
            ->getJson("/api/pengajuan/{$pengajuan->id}")
            ->assertStatus(200);

        $last = collect($show->json('data.pesans'))->last();
        $this->assertNotEmpty($last['photo_urls']);
        $this->assertStringEndsWith('.png', $last['photo_urls'][0]);
        $this->assertSame('Excel', $last['lampirans'][0]['type_label']);
    }

    public function test_update_excel_mengganti_lampiran_initial(): void
    {
        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($this->user, [
            'kategori_id' => $this->kategori->id,
            'deskripsi' => 'Awal',
            'prioritas' => 'low',
        ], [UploadedFile::fake()->image('awal.jpg')]);

        $update = $this->withHeaders($this->authHeader($this->user))
            ->post("/api/pengajuan/{$pengajuan->id}", [
                '_method' => 'PUT',
                'keluhan' => 'Diperbarui',
                'prioritas' => 'high',
                'photo' => $this->xlsx('pengganti.xlsx'),
            ], ['Accept' => 'application/json']);

        $update->assertStatus(200);

        $lampirans = $pengajuan->fresh('lampirans')->lampirans;
        $this->assertCount(1, $lampirans);
        $this->assertSame('pengganti.xlsx', $lampirans->first()->original_name);
        $this->assertTrue($lampirans->first()->isSpreadsheet());
        $this->assertSame('initial', $lampirans->first()->kind);

        $show = $this->withHeaders($this->authHeader($this->user))
            ->getJson("/api/pengajuan/{$pengajuan->id}")
            ->assertStatus(200);

        $this->assertPlaceholderRow($show->json('data.lampirans')[0], 'pengganti.xlsx');
    }

    public function test_lampiran_gambar_tetap_memakai_url_asli(): void
    {
        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($this->user, [
            'kategori_id' => $this->kategori->id,
            'deskripsi' => 'Dengan foto',
            'prioritas' => 'low',
        ], [UploadedFile::fake()->image('foto.jpg')]);

        $show = $this->withHeaders($this->authHeader($this->user))
            ->getJson("/api/pengajuan/{$pengajuan->id}")
            ->assertStatus(200);

        $row = $show->json('data.lampirans')[0];
        $this->assertSame('Gambar', $row['type_label']);
        $this->assertFalse($row['is_document']);
        $this->assertSame($row['file_path'], $row['path'], 'Gambar tidak boleh diubah jadi placeholder.');
        $this->assertSame($row['url'], $row['download_url']);
        $this->assertStringEndsWith('.jpg', $row['path']);
    }

    public function test_ekstensi_terlarang_ditolak_422(): void
    {
        $this->withHeaders($this->authHeader($this->user))
            ->post('/api/pengajuan', [
                'kategori_id' => $this->kategori->id,
                'keluhan' => 'Berbahaya',
                'prioritas' => 'low',
                'photo' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame(0, Pengajuan::count());
    }

    public function test_admin_respond_dengan_excel_tersimpan_dan_tampil_di_get(): void
    {
        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($this->user, [
            'kategori_id' => $this->kategori->id,
            'deskripsi' => 'Printer rusak',
            'prioritas' => 'high',
        ]);

        $this->withHeaders($this->authHeader($this->admin))
            ->post("/api/admin/tickets/{$pengajuan->id}/respond", [
                'notes' => 'Sudah dicek, ini rekapnya.',
                'status' => 'in_progress',
                'photos' => [$this->xlsx('bukti-admin.xlsx')],
            ], ['Accept' => 'application/json'])
            ->assertStatus(200);

        $lampiran = PengajuanLampiran::where('pengajuan_id', $pengajuan->id)->firstOrFail();
        $this->assertSame('admin_response', $lampiran->kind);
        $this->assertTrue($lampiran->isSpreadsheet());
        Storage::disk('public')->assertExists($lampiran->path);

        $show = $this->withHeaders($this->authHeader($this->admin))
            ->getJson("/api/admin/tickets/{$pengajuan->id}")
            ->assertStatus(200);

        $last = collect($show->json('data.pesans'))->last();
        $this->assertNotEmpty($last['photo_urls']);
        $this->assertStringEndsWith('.png', $last['photo_urls'][0]);
        $this->assertPlaceholderRow($last['lampirans'][0], 'bukti-admin.xlsx', 'admin_response');
    }

    public function test_admin_update_status_dengan_excel_tersimpan(): void
    {
        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($this->user, [
            'kategori_id' => $this->kategori->id,
            'deskripsi' => 'AC mati',
            'prioritas' => 'medium',
        ]);

        $this->withHeaders($this->authHeader($this->admin))
            ->putJson("/api/admin/pengajuan/{$pengajuan->id}/status", [
                'status' => 'in_progress',
                'notes' => 'Lampiran pengecekan',
                'lampiran' => $this->xls('pengecekan.xls'),
            ])
            ->assertStatus(200);

        $lampiran = PengajuanLampiran::where('pengajuan_id', $pengajuan->id)->firstOrFail();
        $this->assertTrue($lampiran->isSpreadsheet());
        $this->assertSame('pengecekan.xls', $lampiran->original_name);
        Storage::disk('public')->assertExists($lampiran->path);
    }

    public function test_admin_update_submission_dengan_excel_mengganti_lampiran_initial(): void
    {
        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($this->user, [
            'kategori_id' => $this->kategori->id,
            'deskripsi' => 'Data awal',
            'prioritas' => 'low',
        ], [UploadedFile::fake()->image('lama.jpg')]);

        $this->withHeaders($this->authHeader($this->admin))
            ->post("/api/admin/pengajuan/{$pengajuan->id}/submission", [
                '_method' => 'PUT',
                'keluhan' => 'Data dikoreksi admin',
                'photo' => $this->xlsx('koreksi.xlsx'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(200);

        $lampirans = $pengajuan->fresh('lampirans')->lampirans;
        $this->assertCount(1, $lampirans);
        $this->assertSame('koreksi.xlsx', $lampirans->first()->original_name);
        $this->assertSame('initial', $lampirans->first()->kind);
        $this->assertTrue($lampirans->first()->isSpreadsheet());

        $show = $this->withHeaders($this->authHeader($this->admin))
            ->getJson("/api/admin/pengajuan/{$pengajuan->id}")
            ->assertStatus(200);

        $this->assertPlaceholderRow($show->json('data.lampirans')[0], 'koreksi.xlsx');
    }
}
