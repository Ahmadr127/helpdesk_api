<?php

namespace Tests\Unit\Services;

use App\Models\PengajuanLampiran;
use App\Services\Pengajuan\LampiranPlaceholderService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Placeholder PNG untuk lampiran dokumen (dipakai mobile lewat `Image.network`).
 */
class LampiranPlaceholderServiceTest extends TestCase
{
    private LampiranPlaceholderService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->service = new LampiranPlaceholderService;
    }

    private function lampiran(string $path, ?string $name, ?string $mime = null): PengajuanLampiran
    {
        return new PengajuanLampiran([
            'path' => $path,
            'original_name' => $name,
            'mime' => $mime,
        ]);
    }

    public function test_excel_menghasilkan_png_placeholder_di_direktori_cache(): void
    {
        $lampiran = $this->lampiran('pengajuan/IT/2026/01/acak.xlsx', 'rekap-aset.xlsx');

        $path = $this->service->pathFor($lampiran);

        $this->assertNotNull($path);
        $this->assertStringStartsWith(LampiranPlaceholderService::DIRECTORY.'/', $path);
        $this->assertStringEndsWith('.png', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertStringStartsWith("\x89PNG", Storage::disk('public')->get($path));

        // File asli tidak disentuh.
        $this->assertSame('pengajuan/IT/2026/01/acak.xlsx', $lampiran->path);
    }

    public function test_pdf_juga_menghasilkan_placeholder(): void
    {
        $lampiran = $this->lampiran('pengajuan/IT/2026/01/berita.pdf', 'berita-acara.pdf');

        $path = $this->service->pathFor($lampiran);

        $this->assertStringStartsWith(LampiranPlaceholderService::DIRECTORY.'/', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_gambar_tidak_diganti_placeholder(): void
    {
        $lampiran = $this->lampiran('pengajuan/IT/2026/01/foto.jpg', 'foto.jpg', 'image/jpeg');

        $this->assertSame('pengajuan/IT/2026/01/foto.jpg', $this->service->pathFor($lampiran));
    }

    public function test_cache_key_stabil_untuk_nama_file_sama(): void
    {
        $a = $this->lampiran('pengajuan/IT/2026/01/satu.xlsx', 'rekap.xlsx');
        $b = $this->lampiran('pengajuan/IT/2026/02/dua.xlsx', 'rekap.xlsx');

        $this->assertSame($this->service->pathFor($a), $this->service->pathFor($b));
    }

    public function test_nama_file_berbeda_menghasilkan_placeholder_berbeda(): void
    {
        $a = $this->lampiran('pengajuan/IT/2026/01/satu.xlsx', 'rekap-januari.xlsx');
        $b = $this->lampiran('pengajuan/IT/2026/01/dua.xlsx', 'rekap-februari.xlsx');

        $this->assertNotSame($this->service->pathFor($a), $this->service->pathFor($b));
    }

    public function test_excel_dan_pdf_dengan_nama_sama_punya_placeholder_berbeda(): void
    {
        $xlsx = $this->lampiran('pengajuan/IT/2026/01/a.xlsx', 'laporan.xlsx');
        $pdf = $this->lampiran('pengajuan/IT/2026/01/a.pdf', 'laporan.pdf');

        $this->assertNotSame($this->service->pathFor($xlsx), $this->service->pathFor($pdf));
    }

    public function test_url_for_mengembalikan_url_publik_placeholder(): void
    {
        $lampiran = $this->lampiran('pengajuan/IT/2026/01/acak.xlsx', 'rekap.xlsx');

        $url = $this->service->urlFor($lampiran);

        $this->assertNotNull($url);
        $this->assertStringContainsString(LampiranPlaceholderService::DIRECTORY, $url);
        $this->assertStringEndsWith('.png', $url);
    }
}
