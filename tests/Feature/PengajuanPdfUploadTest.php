<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\JenisPengajuan;
use App\Models\KategoriPengajuan;
use App\Models\Pengajuan;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

/**
 * Upload lampiran pengajuan di web: foto DAN PDF boleh, selain itu ditolak.
 */
class PengajuanPdfUploadTest extends TestCase
{
    use RefreshDatabase, SeedsAccessControl;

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

    private function makeUser(string $email = 'pdf@example.com'): User
    {
        return User::create([
            'name' => 'PDF User',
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

    public function test_user_can_create_pengajuan_with_pdf_attachment(): void
    {
        Storage::fake('public');
        $user = $this->makeUser();

        $this->actingAs($user)->post(route('user.pengajuan.store'), [
            'kategori_id' => $this->kategoriSirs->id,
            'deskripsi' => 'Printer mati, ada berita acara',
            'prioritas' => 'high',
            'photos' => [
                UploadedFile::fake()->create('berita-acara.pdf', 500, 'application/pdf'),
                UploadedFile::fake()->image('foto.jpg'),
            ],
        ])->assertRedirect();

        $pengajuan = Pengajuan::where('deskripsi', 'Printer mati, ada berita acara')->firstOrFail();

        $this->assertCount(2, $pengajuan->lampirans);
        $pdf = $pengajuan->lampirans->firstWhere('original_name', 'berita-acara.pdf');
        $this->assertNotNull($pdf);
        $this->assertSame('initial', $pdf->kind);
        $this->assertTrue($pdf->isPdf());
        Storage::disk('public')->assertExists($pdf->path);
    }

    public function test_non_pdf_non_image_attachment_is_rejected(): void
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

    public function test_user_can_reply_with_pdf_attachment(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('reply@example.com');

        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($user, [
            'kategori_id' => $this->kategoriSirs->id,
            'deskripsi' => 'Butuh lampiran PDF',
            'prioritas' => 'medium',
        ]);

        $this->actingAs($user)->post(route('user.pengajuan.message', $pengajuan), [
            'message' => 'Ini dokumen pendukungnya',
            'photo' => UploadedFile::fake()->create('pendukung.pdf', 300, 'application/pdf'),
        ])->assertRedirect();

        $lampiran = $pengajuan->fresh('lampirans')->lampirans->firstWhere('kind', 'user_response');

        $this->assertNotNull($lampiran);
        $this->assertTrue($lampiran->isPdf());
        $this->assertNotNull($lampiran->pesan_id);
    }

    public function test_detail_page_renders_pdf_as_link(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('detail@example.com');

        $pengajuan = app(\App\Services\Pengajuan\PengajuanService::class)->create($user, [
            'kategori_id' => $this->kategoriSirs->id,
            'deskripsi' => 'Lihat lampiran PDF',
            'prioritas' => 'low',
        ], [
            UploadedFile::fake()->create('laporan.pdf', 200, 'application/pdf'),
        ]);

        $this->actingAs($user)->get(route('user.pengajuan.show', $pengajuan))
            ->assertStatus(200)
            ->assertSee('Lampiran')
            ->assertSee('PDF');
    }
}
