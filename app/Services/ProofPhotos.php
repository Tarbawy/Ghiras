<?php
declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Gambar bukti amalan. Disimpan di storage/app/private (di luar public/) dan hanya dihantar melalui
 * laluan yang menyemak keluarga. Setiap gambar dikod semula supaya lokasi GPS dan metadata lain dibuang.
 */
final class ProofPhotos
{
    private const MAX_SIDE = 1280;
    private const MAX_PIXELS = 20_000_000; // had ingatan PHP pada Raspberry Pi (192M)

    public static function store(UploadedFile $file, int $familyId): string
    {
        if (!function_exists('imagecreatefromstring')) {
            throw new RuntimeException('Pelayan belum menyokong gambar (sambungan PHP gd tiada).');
        }
        $info = @getimagesize($file->getRealPath());
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Gambar tidak dapat dibaca. Guna gambar JPG, PNG atau WebP.');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RuntimeException('Gambar terlalu besar. Cuba ambil gambar dengan saiz lebih kecil.');
        }
        $img = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (!$img) {
            throw new RuntimeException('Gambar tidak dapat dibaca. Cuba ambil gambar sekali lagi.');
        }
        $scale = min(1, self::MAX_SIDE / max($info[0], $info[1]));
        $w = max(1, (int) round($info[0] * $scale));
        $h = max(1, (int) round($info[1] * $scale));
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        unset($img);

        $exif = $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? @exif_read_data($file->getRealPath()) : [];
        $deg = [3 => 180, 6 => 270, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
        if ($deg) {
            $out = imagerotate($out, $deg, 0);
        }
        ob_start();
        imagejpeg($out, null, 80);
        $path = "bukti/$familyId/" . Str::random(40) . '.jpg';
        if (!Storage::disk('local')->put($path, (string) ob_get_clean())) {
            throw new RuntimeException('Gambar gagal disimpan. Cuba lagi.');
        }
        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    public static function response(string $path)
    {
        abort_unless(Storage::disk('local')->exists($path), 404);
        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
