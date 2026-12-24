<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PengajuanLampiran extends Model
{
    /**
     * Tipe file yang boleh diunggah pada form pengajuan (web).
     * Dipakai bersama oleh validasi controller dan teks di form.
     */
    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'xls', 'xlsx'];

    /** Ekstensi lampiran dokumen (bukan gambar): ditampilkan sebagai kartu tautan. */
    public const DOCUMENT_EXTENSIONS = ['pdf', 'xls', 'xlsx', 'csv'];

    /** Ekstensi gambar yang dikenali untuk tampilan (kategori Image). */
    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /** Ekstensi Excel untuk tampilan (kategori Excel — termasuk CSV). */
    public const SPREADSHEET_EXTENSIONS = ['xls', 'xlsx', 'csv'];

    /** Kategori tampilan lampiran — satu-satunya sumber tampilan (lihat components/lampiran-item). */
    public const CATEGORY_PDF = 'pdf';

    public const CATEGORY_IMAGE = 'image';

    public const CATEGORY_EXCEL = 'excel';

    public const CATEGORY_OTHER = 'other';

    /** MIME yang tidak menentukan jenis file → deteksi memakai ekstensi. */
    private const GENERIC_MIMES = [
        '',
        'application/octet-stream',
        'binary/octet-stream',
        'application/unknown',
        'application/x-download',
    ];

    private const PDF_MIMES = [
        'application/pdf',
        'application/x-pdf',
        'application/acrobat',
        'applications/vnd.pdf',
        'text/pdf',
    ];

    private const EXCEL_MIMES = [
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel.sheet.macroenabled.12',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.template',
        'application/msexcel',
        'application/x-msexcel',
        'application/x-ms-excel',
        'text/csv',
        'application/csv',
        'text/x-csv',
        'text/comma-separated-values',
    ];

    public const MAX_FILES = 3;

    public const MAX_SIZE_KB = 5120;

    /** Aturan validasi satu file lampiran pengajuan (foto atau dokumen PDF/Excel). */
    public static function fileRule(): array
    {
        return ['file', 'mimes:'.implode(',', self::ALLOWED_EXTENSIONS), 'max:'.self::MAX_SIZE_KB];
    }

    /** Aturan validasi array lampiran pada form (`photos[]`). */
    public static function photosRules(): array
    {
        return [
            'photos' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'photos.*' => self::fileRule(),
        ];
    }

    /** Aturan validasi lampiran tunggal pada balasan chat (`photo`). */
    public static function photoRules(): array
    {
        return [
            'photo' => array_merge(['nullable'], self::fileRule()),
        ];
    }

    protected $table = 'pengajuan_lampiran';

    protected $fillable = [
        'pengajuan_id',
        'histori_id',
        'pesan_id',
        'kind',
        'path',
        'original_name',
        'mime',
        'size',
        'uploaded_by',
    ];

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(Pengajuan::class, 'pengajuan_id');
    }

    public function histori(): BelongsTo
    {
        return $this->belongsTo(PengajuanHistori::class, 'histori_id');
    }

    public function pesan(): BelongsTo
    {
        return $this->belongsTo(PengajuanPesan::class, 'pesan_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Ekstensi file (huruf kecil), mis. 'jpg' / 'pdf'. */
    public function extension(): string
    {
        return strtolower(pathinfo((string) $this->path, PATHINFO_EXTENSION));
    }

    /** MIME yang tersimpan, sudah dinormalisasi (tanpa parameter charset). */
    private function normalizedMime(): string
    {
        $mime = strtolower(trim((string) $this->mime));

        // Buang parameter, mis. "text/csv; charset=utf-8" -> "text/csv".
        if (($pos = strpos($mime, ';')) !== false) {
            $mime = trim(substr($mime, 0, $pos));
        }

        return $mime;
    }

    /**
     * Kategori tampilan lampiran — SATU-SATUNYA sumber tampilan.
     *
     * Urutan deteksi: MIME lebih dulu (paling akurat karena berasal dari
     * isi file saat upload), lalu fallback ke ekstensi path. MIME yang
     * netral (kosong / octet-stream) atau tidak dikenali tidak dianggap
     * putusan, sehingga file dengan MIME aneh tetap tampil benar
     * berdasarkan ekstensinya.
     *
     * @return string self::CATEGORY_PDF | CATEGORY_IMAGE | CATEGORY_EXCEL | CATEGORY_OTHER
     */
    public function category(): string
    {
        $mime = $this->normalizedMime();

        if ($mime !== '' && ! in_array($mime, self::GENERIC_MIMES, true)) {
            if (str_starts_with($mime, 'image/')) {
                return self::CATEGORY_IMAGE;
            }

            if (in_array($mime, self::PDF_MIMES, true)) {
                return self::CATEGORY_PDF;
            }

            if (in_array($mime, self::EXCEL_MIMES, true)) {
                return self::CATEGORY_EXCEL;
            }
        }

        $extension = $this->extension();

        if (in_array($extension, self::IMAGE_EXTENSIONS, true)) {
            return self::CATEGORY_IMAGE;
        }

        if ($extension === 'pdf') {
            return self::CATEGORY_PDF;
        }

        if (in_array($extension, self::SPREADSHEET_EXTENSIONS, true)) {
            return self::CATEGORY_EXCEL;
        }

        return self::CATEGORY_OTHER;
    }

    /** Lampiran gambar (bisa ditampilkan sebagai <img>). */
    public function isImage(): bool
    {
        return $this->category() === self::CATEGORY_IMAGE;
    }

    /** Lampiran PDF (ditampilkan sebagai tautan, bukan <img>). */
    public function isPdf(): bool
    {
        return $this->category() === self::CATEGORY_PDF;
    }

    /** Lampiran spreadsheet Excel (.xls/.xlsx/.csv) — ditampilkan sebagai kartu tautan. */
    public function isSpreadsheet(): bool
    {
        return $this->category() === self::CATEGORY_EXCEL;
    }

    /**
     * Lampiran dokumen non-gambar (PDF/Excel) — ditampilkan sebagai kartu
     * tautan berikon dokumen, bukan thumbnail <img>.
     */
    public function isDocument(): bool
    {
        return $this->isPdf() || $this->isSpreadsheet();
    }

    /** Label jenis lampiran untuk teks UI: 'PDF' | 'Excel' | 'Gambar' | 'Dokumen'. */
    public function typeLabel(): string
    {
        return match ($this->category()) {
            self::CATEGORY_EXCEL => 'Excel',
            self::CATEGORY_PDF => 'PDF',
            self::CATEGORY_IMAGE => 'Gambar',
            default => 'Dokumen',
        };
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path ? Storage::disk('public')->url($this->path) : null;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->original_name ?: basename((string) $this->path);
    }
}
