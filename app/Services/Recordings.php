<?php
declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Rakaman suara anak. Seperti gambar bukti: disimpan di storage/app/private (di luar public/)
 * dan hanya dihantar melalui laluan yang menyemak keluarga dan anak.
 */
final class Recordings
{
    public const MAX_KB = 7168;      // bawah had 8 MB nginx dan PHP
    public const MAX_SECONDS = 600;

    /** Jenis sebenar fail (daripada kandungan) => [sambungan, jenis untuk pemain]. Rakaman pelayar sering dikesan sebagai video/*. */
    private const TYPES = [
        'audio/webm' => ['webm', 'audio/webm'], 'video/webm' => ['webm', 'audio/webm'], 'video/x-matroska' => ['webm', 'audio/webm'],
        'audio/mp4' => ['m4a', 'audio/mp4'], 'video/mp4' => ['m4a', 'audio/mp4'], 'audio/x-m4a' => ['m4a', 'audio/mp4'],
        'audio/ogg' => ['ogg', 'audio/ogg'], 'application/ogg' => ['ogg', 'audio/ogg'], 'video/ogg' => ['ogg', 'audio/ogg'],
        'audio/mpeg' => ['mp3', 'audio/mpeg'], 'audio/aac' => ['aac', 'audio/aac'], 'audio/x-hx-aac-adts' => ['aac', 'audio/aac'],
    ];

    /** @return array{path:string,mime:string} */
    public static function store(UploadedFile $file, int $familyId): array
    {
        [$ext, $mime] = self::TYPES[(string) $file->getMimeType()] ?? throw new RuntimeException('Rakaman ini tidak dapat dibaca. Cuba rakam sekali lagi.');
        $path = $file->storeAs("rakaman/$familyId", Str::random(40) . ".$ext", 'local');
        if (!$path) {
            throw new RuntimeException('Rakaman gagal disimpan. Cuba lagi.');
        }
        return ['path' => $path, 'mime' => $mime];
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    /** BinaryFileResponse menyokong permintaan Range, yang diperlukan oleh pemain audio iPhone. */
    public static function response(?string $path, ?string $mime)
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime ?: 'audio/mp4', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function duration(?int $secs): string
    {
        return $secs === null ? '' : sprintf('%d:%02d', intdiv($secs, 60), $secs % 60);
    }
}
