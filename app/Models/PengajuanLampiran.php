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
    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];

    public const MAX_FILES = 3;

    public const MAX_SIZE_KB = 5120;

    /** Aturan validasi satu file lampiran pengajuan (foto atau PDF). */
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

    /** Lampiran gambar (bisa ditampilkan sebagai <img>). */
    public function isImage(): bool
    {
        if (in_array($this->extension(), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return true;
        }

        return str_starts_with(strtolower((string) $this->mime), 'image/');
    }

    /** Lampiran PDF (ditampilkan sebagai tautan, bukan <img>). */
    public function isPdf(): bool
    {
        return $this->extension() === 'pdf'
            || strtolower((string) $this->mime) === 'application/pdf';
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
