<?php

namespace App\Services\Pengajuan;

use App\Models\PengajuanLampiran;
use Illuminate\Support\Facades\Storage;

/**
 * Pembuat gambar placeholder untuk lampiran dokumen (PDF / Excel).
 *
 * Kenapa ada: aplikasi mobile (Flutter) merender SEMUA lampiran lewat
 * `Image.network` (`PrecisionImageCover`), tanpa membedakan gambar dan
 * dokumen. Kalau API mengirim URL file .xlsx/.pdf apa adanya, mobile
 * menampilkan ikon "gambar rusak" tanpa nama file. Karena mobile tidak
 * diubah, server yang menyesuaikan: untuk dokumen, API mengirim URL PNG
 * placeholder berisi nama file + keterangan "buka helpdesk di browser".
 *
 * File asli TIDAK diubah/dihapus — tetap di storage dan tetap dilayani
 * lewat `download_url` (dipakai web & API lain). Placeholder di-cache di
 * `storage/app/public/pengajuan/placeholder` dengan nama content-addressed
 * (hash tipe + nama file), jadi satu file hanya dibuat sekali.
 */
class LampiranPlaceholderService
{
    public const DIRECTORY = 'pengajuan/placeholder';

    /**
     * Versi renderer — ikut dihitung dalam cache key agar perubahan desain
     * placeholder otomatis membuat file baru (cache lama tidak dipakai lagi).
     */
    private const RENDER_VERSION = 'v1';

    private const WIDTH = 640;

    private const HEIGHT = 640;

    /** Path relatif (disk `public`) gambar placeholder; null bila gagal. */
    public function pathFor(PengajuanLampiran $lampiran): ?string
    {
        if (! $lampiran->isDocument()) {
            return $lampiran->path;
        }

        if (! function_exists('imagecreatetruecolor')) {
            return $lampiran->path;
        }

        $path = self::DIRECTORY.'/'.$this->cacheKey($lampiran);
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            $png = $this->render($lampiran);

            if ($png === null) {
                return $lampiran->path;
            }

            $disk->put($path, $png);
        }

        return $path;
    }

    /** URL publik gambar placeholder (absolut). */
    public function urlFor(PengajuanLampiran $lampiran): ?string
    {
        $path = $this->pathFor($lampiran);

        return $path ? Storage::disk('public')->url($path) : null;
    }

    /** Nama cache stabil: tipe + nama file asli (bukan path acak). */
    private function cacheKey(PengajuanLampiran $lampiran): string
    {
        $name = $lampiran->original_name ?: basename((string) $lampiran->path);

        return sha1(self::RENDER_VERSION.'|'.$lampiran->typeLabel().'|'.$name).'.png';
    }

    /** Render PNG placeholder; null bila GD menolak (mis. memori habis). */
    private function render(PengajuanLampiran $lampiran): ?string
    {
        $img = @imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if ($img === false) {
            return null;
        }

        imagesavealpha($img, true);
        imagealphablending($img, true);

        $isSheet = $lampiran->isSpreadsheet();
        $label = $lampiran->typeLabel();
        $name = $lampiran->display_name;

        // Palet sama dengan kartu dokumen di web: Excel hijau, PDF merah.
        $bg = $isSheet
            ? imagecolorallocate($img, 220, 252, 231)   // green-100
            : imagecolorallocate($img, 254, 226, 226);  // red-100
        $border = $isSheet
            ? imagecolorallocate($img, 134, 239, 172)   // green-300
            : imagecolorallocate($img, 252, 165, 165);  // red-300
        $fg = $isSheet
            ? imagecolorallocate($img, 22, 101, 52)     // green-800
            : imagecolorallocate($img, 153, 27, 27);    // red-800
        $muted = $isSheet
            ? imagecolorallocate($img, 21, 128, 61)     // green-700
            : imagecolorallocate($img, 185, 28, 28);    // red-700

        imagefilledrectangle($img, 0, 0, self::WIDTH, self::HEIGHT, $bg);
        imagesetthickness($img, 6);
        imagerectangle($img, 8, 8, self::WIDTH - 9, self::HEIGHT - 9, $border);
        imagesetthickness($img, 1);

        // Label tipe file (paling besar -> tetap terbaca di thumbnail 72px).
        $this->drawCentered($img, $label, 64, 210, $fg, true);

        // Nama file (maks 2 baris, dipotong dengan elipsis bila kepanjangan).
        $lines = $this->wrap($name, 26, 2);
        $y = 300;
        foreach ($lines as $line) {
            $this->drawCentered($img, $line, 26, $y, $fg, false);
            $y += 40;
        }

        // Keterangan: file tidak bisa dibuka di aplikasi.
        $this->drawCentered($img, 'Tidak bisa dibuka di aplikasi.', 19, 470, $muted, false);
        $this->drawCentered($img, 'Silakan buka helpdesk di browser.', 19, 512, $muted, false);

        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);

        return is_string($png) && $png !== '' ? $png : null;
    }

    /** Pecah teks jadi maksimal $maxLines baris agar muat di kanvas. */
    private function wrap(string $text, int $size, int $maxLines): array
    {
        $maxWidth = self::WIDTH - 96;
        $words = preg_split('/\s+/', trim($text)) ?: [];

        // Nama file biasanya tanpa spasi (mis. `rekap-aset-2026.xlsx`). Bila
        // satu kata lebih lebar dari kanvas, potong per karakter supaya bisa
        // memakai 2 baris sebelum dipangkas dengan elipsis.
        $atoms = [];
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }

            if ($this->textWidth($word, $size) <= $maxWidth) {
                $atoms[] = $word;
                continue;
            }

            $chunk = '';
            foreach (preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
                if ($chunk !== '' && $this->textWidth($chunk.$char, $size) > $maxWidth) {
                    $atoms[] = $chunk;
                    $chunk = '';
                }
                $chunk .= $char;
            }
            if ($chunk !== '') {
                $atoms[] = $chunk;
            }
        }

        $lines = [];
        $current = '';

        foreach ($atoms as $atom) {
            $candidate = $current === '' ? $atom : $current.' '.$atom;

            if ($this->textWidth($candidate, $size) <= $maxWidth || $current === '') {
                $current = $candidate;
                continue;
            }

            $lines[] = $current;
            $current = $atom;
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = $this->ellipsize($lines[$maxLines - 1], $size, $maxWidth);
        }

        return $lines;
    }

    private function ellipsize(string $text, int $size, int $maxWidth): string
    {
        if ($this->textWidth($text, $size) <= $maxWidth) {
            return $text;
        }

        while ($text !== '' && $this->textWidth($text.'…', $size) > $maxWidth) {
            $text = mb_substr($text, 0, -1);
        }

        return $text.'…';
    }

    private function textWidth(string $text, int $size, bool $bold = false): int
    {
        $font = $this->fontPath($bold);

        if ($font !== null) {
            $box = @imagettfbbox($size, 0, $font, $text);
            if (is_array($box)) {
                return abs($box[2] - $box[0]);
            }
        }

        // Fallback font bitmap bawaan GD: 8px per karakter (font 5).
        return strlen($text) * imagefontwidth(5);
    }

    private function drawCentered($img, string $text, int $size, int $y, int $color, bool $bold): void
    {
        $font = $this->fontPath($bold);
        $width = $this->textWidth($text, $size, $bold);
        $x = (int) max(12, (self::WIDTH - $width) / 2);

        if ($font !== null) {
            @imagettftext($img, $size, 0, $x, $y, $color, $font, $text);

            return;
        }

        imagestring($img, 5, $x, $y - imagefontheight(5), $text, $color);
    }

    /**
     * Cari font TrueType yang tersedia. Bila tidak ada, gambar tetap dibuat
     * memakai font bitmap bawaan GD (keterangan tetap terbaca, hanya kecil).
     */
    private function fontPath(bool $bold = false): ?string
    {
        $candidates = $bold
            ? [
                resource_path('fonts/DejaVuSans-Bold.ttf'),
                resource_path('fonts/Inter-Bold.ttf'),
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
                '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
                'C:\\Windows\\Fonts\\arialbd.ttf',
                'C:\\Windows\\Fonts\\segoeuib.ttf',
            ]
            : [
                resource_path('fonts/DejaVuSans.ttf'),
                resource_path('fonts/Inter-Regular.ttf'),
                '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
                '/usr/share/fonts/dejavu/DejaVuSans.ttf',
                'C:\\Windows\\Fonts\\arial.ttf',
                'C:\\Windows\\Fonts\\segoeui.ttf',
            ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
