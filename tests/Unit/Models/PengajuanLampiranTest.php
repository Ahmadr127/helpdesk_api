<?php

namespace Tests\Unit\Models;

use App\Models\PengajuanLampiran;
use Tests\TestCase;

/**
 * Kontrak helper tipe lampiran: Excel (xls/xlsx) harus dikenali sebagai
 * dokumen (kartu tautan, bukan <img>), dan tidak boleh tertukar dengan
 * gambar maupun PDF.
 *
 * Test ini murni (tanpa database) karena helper hanya membaca atribut
 * `path` dan `mime` dari model.
 */
class PengajuanLampiranTest extends TestCase
{
    private function make(array $attributes): PengajuanLampiran
    {
        return new PengajuanLampiran($attributes);
    }

    public function test_allowed_extensions_memuat_gambar_pdf_dan_excel(): void
    {
        foreach (['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'xls', 'xlsx'] as $ext) {
            $this->assertContains($ext, PengajuanLampiran::ALLOWED_EXTENSIONS);
        }

        $this->assertSame(['pdf', 'xls', 'xlsx'], PengajuanLampiran::DOCUMENT_EXTENSIONS);
    }

    public function test_file_rule_memuat_semua_ekstensi_yang_diizinkan(): void
    {
        $rule = PengajuanLampiran::fileRule();

        $this->assertContains('file', $rule);
        $this->assertContains('max:'.PengajuanLampiran::MAX_SIZE_KB, $rule);

        $mimes = collect($rule)->first(fn ($r) => is_string($r) && str_starts_with($r, 'mimes:'));
        $this->assertNotNull($mimes, 'fileRule() harus memuat aturan mimes.');

        foreach (PengajuanLampiran::ALLOWED_EXTENSIONS as $ext) {
            $this->assertStringContainsString($ext, $mimes);
        }
    }

    public function test_photos_rules_membatasi_jumlah_dan_memakai_file_rule(): void
    {
        $rules = PengajuanLampiran::photosRules();

        $this->assertArrayHasKey('photos', $rules);
        $this->assertArrayHasKey('photos.*', $rules);
        $this->assertContains('max:'.PengajuanLampiran::MAX_FILES, $rules['photos']);
        $this->assertSame(PengajuanLampiran::fileRule(), $rules['photos.*']);
    }

    public function test_photo_rules_memakai_file_rule(): void
    {
        $rules = PengajuanLampiran::photoRules();

        $this->assertArrayHasKey('photo', $rules);
        $this->assertContains('nullable', $rules['photo']);
        $this->assertContains('mimes:'.implode(',', PengajuanLampiran::ALLOWED_EXTENSIONS), $rules['photo']);
    }

    public function test_extension_mengembalikan_ekstensi_huruf_kecil(): void
    {
        $this->assertSame('xlsx', $this->make(['path' => 'pengajuan/IT/2026/01/FILE.XLSX'])->extension());
        $this->assertSame('pdf', $this->make(['path' => 'pengajuan/IT/2026/01/berita.PDF'])->extension());
        $this->assertSame('', $this->make(['path' => 'pengajuan/IT/2026/01/tanpa-ekstensi'])->extension());
    }

    public function test_is_spreadsheet_dari_ekstensi_xls_dan_xlsx(): void
    {
        $xlsx = $this->make(['path' => 'pengajuan/IT/2026/01/rekap.xlsx']);
        $xls = $this->make(['path' => 'pengajuan/IT/2026/01/data-lama.xls']);

        $this->assertTrue($xlsx->isSpreadsheet());
        $this->assertTrue($xls->isSpreadsheet());
        $this->assertTrue($xlsx->isDocument(), 'Excel harus dianggap dokumen (kartu tautan).');
        $this->assertTrue($xls->isDocument());
        $this->assertFalse($xlsx->isPdf());
        $this->assertFalse($xlsx->isImage());
        $this->assertSame('Excel', $xlsx->typeLabel());
        $this->assertSame('Excel', $xls->typeLabel());
    }

    public function test_is_spreadsheet_dari_mime_saja_tanpa_ekstensi(): void
    {
        // Nama file tanpa ekstensi (mis. hasil rename) tetap dikenali dari MIME.
        $xlsx = $this->make([
            'path' => 'pengajuan/IT/2026/01/laporan',
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
        $xls = $this->make([
            'path' => 'pengajuan/IT/2026/01/laporan-lama',
            'mime' => 'application/vnd.ms-excel',
        ]);

        $this->assertTrue($xlsx->isSpreadsheet());
        $this->assertTrue($xls->isSpreadsheet());
        $this->assertTrue($xlsx->isDocument());
        $this->assertSame('Excel', $xlsx->typeLabel());
        $this->assertSame('Excel', $xls->typeLabel());
    }

    public function test_gambar_dan_pdf_bukan_spreadsheet(): void
    {
        $image = $this->make(['path' => 'pengajuan/IT/2026/01/foto.jpg', 'mime' => 'image/jpeg']);
        $pdf = $this->make(['path' => 'pengajuan/IT/2026/01/berita-acara.pdf', 'mime' => 'application/pdf']);

        $this->assertFalse($image->isSpreadsheet());
        $this->assertFalse($image->isDocument());
        $this->assertTrue($image->isImage());
        $this->assertSame('Gambar', $image->typeLabel());

        $this->assertFalse($pdf->isSpreadsheet());
        $this->assertTrue($pdf->isDocument());
        $this->assertTrue($pdf->isPdf());
        $this->assertFalse($pdf->isImage());
        $this->assertSame('PDF', $pdf->typeLabel());
    }

    public function test_mime_excel_tidak_menjadikan_gambar_sebagai_dokumen(): void
    {
        // MIME gambar + path .xlsx: path tetap menang untuk deteksi spreadsheet,
        // tapi MIME image/ tetap membuat isImage() true — yang penting
        // isSpreadsheet()/typeLabel() konsisten dengan ekstensi.
        $lampiran = $this->make(['path' => 'pengajuan/IT/2026/01/aneh.xlsx', 'mime' => 'image/png']);

        $this->assertTrue($lampiran->isSpreadsheet());
        $this->assertSame('Excel', $lampiran->typeLabel());
    }

    public function test_display_name_memakai_original_name_lalu_basename(): void
    {
        $withName = $this->make(['path' => 'pengajuan/IT/2026/01/abc.xlsx', 'original_name' => 'rekap-aset.xlsx']);
        $withoutName = $this->make(['path' => 'pengajuan/IT/2026/01/abc.xlsx']);

        $this->assertSame('rekap-aset.xlsx', $withName->display_name);
        $this->assertSame('abc.xlsx', $withoutName->display_name);
    }
}
