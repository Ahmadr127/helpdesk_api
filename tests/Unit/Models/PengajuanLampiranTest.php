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

        // Kategori tampilan mengenali CSV sebagai Excel (tanpa mengubah
        // daftar ekstensi yang boleh diunggah).
        $this->assertSame(['pdf', 'xls', 'xlsx', 'csv'], PengajuanLampiran::DOCUMENT_EXTENSIONS);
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

    public function test_mime_saja_untuk_pdf_dan_gambar(): void
    {
        $pdf = $this->make(['path' => 'pengajuan/IT/2026/01/dokumen', 'mime' => 'application/pdf']);
        $this->assertSame(PengajuanLampiran::CATEGORY_PDF, $pdf->category());
        $this->assertSame('PDF', $pdf->typeLabel());

        $image = $this->make(['path' => 'pengajuan/IT/2026/01/gambar', 'mime' => 'image/webp']);
        $this->assertSame(PengajuanLampiran::CATEGORY_IMAGE, $image->category());
        $this->assertSame('Gambar', $image->typeLabel());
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

    public function test_mime_lebih_diutamakan_daripada_ekstensi(): void
    {
        // MIME adalah sumber utama (berasal dari isi file saat upload).
        // Path .xlsx tapi MIME image/png → kategori Image, bukan Excel.
        $lampiran = $this->make(['path' => 'pengajuan/IT/2026/01/aneh.xlsx', 'mime' => 'image/png']);

        $this->assertSame(PengajuanLampiran::CATEGORY_IMAGE, $lampiran->category());
        $this->assertTrue($lampiran->isImage());
        $this->assertFalse($lampiran->isSpreadsheet());
        $this->assertSame('Gambar', $lampiran->typeLabel());
    }

    public function test_mime_netral_jatuh_ke_ekstensi(): void
    {
        // MIME kosong / octet-stream bukan putusan → deteksi dari ekstensi.
        foreach (['', 'application/octet-stream', 'binary/octet-stream'] as $mime) {
            $pdf = $this->make(['path' => 'pengajuan/IT/2026/01/berita.pdf', 'mime' => $mime]);
            $this->assertSame(PengajuanLampiran::CATEGORY_PDF, $pdf->category(), "MIME '$mime' harus fallback ke ekstensi .pdf");

            $xlsx = $this->make(['path' => 'pengajuan/IT/2026/01/rekap.xlsx', 'mime' => $mime]);
            $this->assertSame(PengajuanLampiran::CATEGORY_EXCEL, $xlsx->category(), "MIME '$mime' harus fallback ke ekstensi .xlsx");

            $jpg = $this->make(['path' => 'pengajuan/IT/2026/01/foto.jpg', 'mime' => $mime]);
            $this->assertSame(PengajuanLampiran::CATEGORY_IMAGE, $jpg->category(), "MIME '$mime' harus fallback ke ekstensi .jpg");
        }
    }

    public function test_csv_dikenali_sebagai_excel(): void
    {
        $byExtension = $this->make(['path' => 'pengajuan/IT/2026/01/rekap.csv']);
        $this->assertSame(PengajuanLampiran::CATEGORY_EXCEL, $byExtension->category());
        $this->assertTrue($byExtension->isSpreadsheet());
        $this->assertTrue($byExtension->isDocument());
        $this->assertSame('Excel', $byExtension->typeLabel());

        // MIME CSV (termasuk dengan parameter charset) → Excel.
        foreach (['text/csv', 'text/csv; charset=utf-8', 'application/csv'] as $mime) {
            $byMime = $this->make(['path' => 'pengajuan/IT/2026/01/ekspor', 'mime' => $mime]);
            $this->assertSame(PengajuanLampiran::CATEGORY_EXCEL, $byMime->category(), "MIME '$mime' harus dikenali sebagai Excel");
            $this->assertSame('Excel', $byMime->typeLabel());
        }
    }

    public function test_format_lain_memakai_kategori_netral(): void
    {
        $zip = $this->make(['path' => 'pengajuan/IT/2026/01/arsip.zip', 'mime' => 'application/zip']);
        $this->assertSame(PengajuanLampiran::CATEGORY_OTHER, $zip->category());
        $this->assertFalse($zip->isImage());
        $this->assertFalse($zip->isPdf());
        $this->assertFalse($zip->isSpreadsheet());
        $this->assertFalse($zip->isDocument());
        $this->assertSame('Dokumen', $zip->typeLabel());
    }

    public function test_display_name_memakai_original_name_lalu_basename(): void
    {
        $withName = $this->make(['path' => 'pengajuan/IT/2026/01/abc.xlsx', 'original_name' => 'rekap-aset.xlsx']);
        $withoutName = $this->make(['path' => 'pengajuan/IT/2026/01/abc.xlsx']);

        $this->assertSame('rekap-aset.xlsx', $withName->display_name);
        $this->assertSame('abc.xlsx', $withoutName->display_name);
    }
}
