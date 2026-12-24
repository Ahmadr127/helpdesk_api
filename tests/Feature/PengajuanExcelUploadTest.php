<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\JenisPengajuan;
use App\Models\KategoriPengajuan;
use App\Models\Pengajuan;
use App\Models\PengajuanLampiran;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

/**
 * Upload lampiran pengajuan di web: foto, PDF, DAN Excel (xls/xlsx) boleh,
 * selain itu ditolak.
 */
class PengajuanExcelUploadTest extends TestCase
{
    use RefreshDatabase, SeedsAccessControl;

    private const MIME_XLS = 'application/vnd.ms-excel';

    private const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private Department $departemenIt;

    private KategoriPengajuan $kategoriSirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolePermissions();

        Position::firstOrCreate(['name' => 'User', 'code' => 'user'], ['name' => 'User', 'code' => 'user', 'status' => true]);
        $this->departemenIt = Department::firstOrCreate(
            ['name' => 'IT', 'code' => 'IT'],
            ['name' => 'IT', 'code' => 'IT', 'status' => 1]
        );

        $jenisIt = JenisPengajuan::where('code', 'IT')->firstOrFail();

        $this->kategoriSirs = KategoriPengajuan::create(['name' => 'Hardware', 'code' => 'HW', 'status' => 1]);
        $this->kategoriSirs->syncJenis([$jenisIt->id]);
    }

    private function makeUser(string $email = 'excel@example.com'): User
    {
        return User::create([
            'name' => 'Excel User',
            'email' => $email,
            'password' => Hash::make('secret'),
            'phone' => '0811',
            'position' => 'user',
            'role' => 'user',
            'department' => 'IT',
            'department_id' => $this->departemenIt->id,
            'status' => 1,
        ]);
    }

    public function test_allowed_extensions_include_excel(): void
    {
        $this->assertContains('xls', PengajuanLampiran::ALLOWED_EXTENSIONS);
        $this->assertContains('xlsx', PengajuanLampiran::ALLOWED_EXTENSIONS);
        $this->assertContains('pdf', PengajuanLampiran::ALLOWED_EXTENSIONS);
    }

    public function test_user_can_create_pengajuan_with_excel_attachment(): void
    {
        Storage::fake('public');
        $user = $this->makeUser();

        $this->actingAs($user)->post(route('user.pengajuan.store'), [
            'kategori_id' => $this->kategoriSirs->id,
            'deskripsi' => 'Rekap aset rusak',
            'prioritas' => 'medium',
            'photos' => [
                UploadedFile::fake()->create('rekap-aset.xlsx', 500, self::MIME_XLSX),
                UploadedFile::fake()->create('data-lama.xls', 400, self::MIME_XLS),
                UploadedFile::fake()->image('foto.jpg'),
            ],
        ])->assertRedirect();

        $pengajuan = Pengajuan::where('deskripsi', 'Rekap aset rusak')->firstOrFail();

        $this->assertCount(3, $pengajuan->lampirans);

        $xlsx = $pengajuan->lampirans->firstWhere('original_name', 'rekap-aset.xlsx');
        $this->assertNotNull($xlsx);
        $this->assertSame('initial', $xlsx->kind);
        $this->assertTrue($xlsx->isSpreadsheet());
        $this->assertTrue($xlsx->isDocument());
        $this->assertFalse($xlsx->isImage());
        $this->assertFalse($xlsx->isPdf());
        $this->assertSame('Excel', $xlsx->typeLabel());
        Storage::disk('public')->assertExists($xlsx->path);

        $xls = $pengajuan->lampirans->firstWhere('original_name', 'data-lama.xls');
        $this->assertNotNull($xls);
        $this->assertTrue($xls->isSpreadsheet());

        $image = $pengajuan->lampirans->firstWhere('original_name', 'foto.jpg');
        $this->assertNotNull($image);
        $this->assertTrue($image->isImage());
        $this->assertFalse($image->isDocument());
        $this->assertSame('Gambar', $image->typeLabel());
    }

    public function test_non_allowed_attachment_is_still_rejected(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('exe@example.com');

        $this->actingAs($user)->post(route('user.pengajuan.store'), [
            'kategori_id' => $this->kategoriSirs->id,
            'deskripsi' => 'Lampiran berbahaya',
            'prioritas' => 'low',
            'photos' => [
                UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
            ],
        ])->assertSessionHasErrors('photos.0');

        $this->assertDatabaseCount('pengajuan', 0);
    }

    public function test_user_can_reply_with_excel_attachment(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('reply@example.com');

        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($user, [
            'kategori_id' => $this->kategoriSirs->id,
            'deskripsi' => 'Butuh lampiran Excel',
            'prioritas' => 'medium',
        ]);

        $this->actingAs($user)->post(route('user.pengajuan.message', $pengajuan), [
            'message' => 'Ini rekapnya',
            'photo' => UploadedFile::fake()->create('rekap.xlsx', 300, self::MIME_XLSX),
        ])->assertRedirect();

        $lampiran = $pengajuan->fresh('lampirans')->lampirans->firstWhere('kind', 'user_response');

        $this->assertNotNull($lampiran);
        $this->assertTrue($lampiran->isSpreadsheet());
        $this->assertNotNull($lampiran->pesan_id);
    }

    public function test_detail_page_renders_excel_as_document_card(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('detail@example.com');

        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($user, [
            'kategori_id' => $this->kategoriSirs->id,
            'deskripsi' => 'Lihat lampiran Excel',
            'prioritas' => 'low',
        ], [
            UploadedFile::fake()->create('laporan.xlsx', 200, self::MIME_XLSX),
        ]);

        $this->actingAs($user)->get(route('user.pengajuan.show', $pengajuan))
            ->assertStatus(200)
            ->assertSee('Lampiran')
            ->assertSee('Excel');
    }
}
