<?php

/*
| Fungsi bantuan Ghiras (dimuatkan melalui composer.json "autoload.files").
*/

if (!function_exists('today_str')) {
    function today_str(): string
    {
        return date('Y-m-d');
    }
}

function valid_date(?string $d): bool
{
    if (!$d || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    [$y, $m, $day] = array_map('intval', explode('-', $d));
    return checkdate($m, $day, $y);
}

function num(int|float|string|null $n): string
{
    return number_format((float) $n, 0, '.', ',');
}

/** Tarikh dalam Bahasa Melayu, cth. "Isnin, 21 Disember 2026". */
function tarikh(string $date, bool $withDay = true, bool $short = false): string
{
    static $hari = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];
    static $bulan = [1 => 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $t = strtotime($date);
    $b = $bulan[(int) date('n', $t)];
    if ($short) {
        $b = mb_substr($b, 0, 3);
    }
    $s = (int) date('j', $t) . ' ' . $b . ($short ? '' : ' ' . date('Y', $t));
    return $withDay ? $hari[(int) date('w', $t)] . ', ' . $s : $s;
}

function age(?string $birth): ?int
{
    return $birth ? (new DateTime($birth))->diff(new DateTime('today'))->y : null;
}

/** [tahun, bulan] kepada "9 tahun 4 bulan". */
function umur(array $ym): string
{
    return $ym[0] . ' tahun' . ($ym[1] ? ' ' . $ym[1] . ' bulan' : '');
}

/** "21:30" kepada "9:30 malam". */
function jam(string $time): string
{
    [$h, $m] = array_map('intval', explode(':', $time));
    $part = match (true) {
        $h < 12 => 'pagi',
        $h < 14 => 'tengah hari',
        $h < 19 => 'petang',
        default => 'malam',
    };
    return ($h % 12 ?: 12) . ($m ? sprintf(':%02d', $m) : '') . ' ' . $part;
}

function greeting_time(): string
{
    $h = (int) date('G');
    return match (true) {
        $h < 12 => 'Selamat pagi',
        $h < 15 => 'Selamat tengah hari',
        $h < 19 => 'Selamat petang',
        default => 'Selamat malam',
    };
}

/** Status amalan → [label, ikon, warna Bootstrap]. */
function status_meta(?string $status): array
{
    return match ($status) {
        'done' => ['Selesai', '✅', 'success'],
        'pending' => ['Menunggu pengesahan', '⏳', 'warning'],
        'not_done' => ['Tidak dilaksanakan', '❌', 'danger'],
        'partial' => ['Sebahagian', '🟡', 'warning'],
        'excused' => ['Dikecualikan (uzur)', '⚪', 'secondary'],
        'na' => ['Tidak berkenaan', '➖', 'secondary'],
        'rejected' => ['Belum diterima', '↩️', 'danger'],
        default => ['Belum direkod', '⬜', 'light'],
    };
}

function verification_label(string $v): string
{
    return match ($v) {
        'self' => 'Laporan kendiri (amanah)',
        'approval' => 'Perlu pengesahan ibu bapa',
        'parent' => 'Dimasukkan oleh ibu bapa',
        default => $v,
    };
}

const DAY_NAMES = ['Isn', 'Sel', 'Rab', 'Kha', 'Jum', 'Sab', 'Ahd'];

/** Bit hari bagi tarikh: bit0 = Isnin ... bit6 = Ahad. */
function day_bit(string $date): int
{
    return 1 << ((int) date('N', strtotime($date)) - 1);
}

function days_mask_label(int $mask): string
{
    if ($mask === 127) {
        return 'Setiap hari';
    }
    if ($mask === 31) {
        return 'Isnin–Jumaat';
    }
    $out = [];
    foreach (DAY_NAMES as $i => $n) {
        if ($mask & (1 << $i)) {
            $out[] = $n;
        }
    }
    return implode(', ', $out);
}

function avatar_options(): array
{
    return ['👦', '👧', '🧒', '👶', '🧑', '👨', '👩', '🧔', '🧕', '👳', '🦁', '🐯', '🐼', '🐨', '🦊', '🐰', '🐱', '🐻', '🦉', '🐢', '🌟', '🌙', '🚀', '⚽'];
}

/** Benar jika rentetan ialah tepat satu emoji (bukan huruf, nombor atau tanda baca). */
function is_emoji(string $s): bool
{
    $s = trim($s);
    if ($s === '' || mb_strlen($s) > 16) {
        return false;
    }
    $re = '/^(?:\p{Extended_Pictographic}|\p{Emoji_Modifier}|\p{Regional_Indicator}|\x{200D}|\x{FE0F}|\x{20E3}|[#*0-9]|[\x{E0020}-\x{E007F}])+$/u';
    if (!preg_match($re, $s) || !preg_match('/\p{Extended_Pictographic}|\p{Regional_Indicator}/u', $s)) {
        return false;
    }
    return function_exists('grapheme_strlen') ? grapheme_strlen($s) === 1 : mb_strlen($s) <= 8;
}

/** Nilai emoji daripada borang: kotak "Emoji lain" ({name}_lain) mengatasi pilihan grid. */
function picked_emoji(\Illuminate\Http\Request $request, string $name = 'avatar'): ?string
{
    $custom = trim((string) $request->input($name . '_lain'));
    $v = $custom !== '' ? $custom : trim((string) $request->input($name));
    return $v === '' ? null : $v;
}

/** Ikon amalan mengikut kategori, untuk dipilih dengan sekali tekan. */
function icon_categories(): array
{
    return [
        'Solat & ibadah' => ['🕌', '🤲', '🧎', '🕋', '📿', '🌙', '🌅', '🌄', '🌃', '💧', '🧴', '🕰️'],
        'Al-Quran & ilmu' => ['📖', '📗', '📚', '🧠', '✍️', '📝', '🎧', '🔁', '🎓', '🔤', '🧮', '🔬'],
        'Puasa & sedekah' => ['🍽️', '🌙', '🥛', '🍞', '💝', '🪙', '🎁', '🤝', '📦'],
        'Akhlak & adab' => ['😊', '🙏', '💬', '🤫', '❤️', '🫶', '👂', '🙇', '🕊️', '⭐', '🌟', '🏅'],
        'Keluarga & kerja rumah' => ['🏠', '🧹', '🧺', '🛏️', '🍳', '🍽️', '🧽', '🗑️', '🪴', '👕', '🧸', '👨‍👩‍👧'],
        'Kesihatan & diri' => ['🪥', '🚿', '🛌', '🥗', '🍎', '💪', '🏃', '🚴', '⚽', '🏊', '⏰', '📵'],
        'Kemahiran & kreativiti' => ['🎨', '🧩', '🔧', '💻', '🎤', '📷', '🌱', '🐾', '🗣️', '🧪'],
    ];
}

/**
 * URL aset relatif kepada akar laman (tanpa skema/hos), supaya CSS/JS/ikon sentiasa dimuatkan
 * daripada hos:port yang sama dengan halaman, walaupun di belakang proksi atau port bukan lalai.
 */
function rel_asset(string $path): string
{
    $base = app()->runningInConsole() ? '' : rtrim(request()->getBaseUrl(), '/');
    $base = preg_replace('#/index\.php$#', '', $base);
    return $base . '/' . ltrim($path, '/');
}

function asset_v(string $path): string
{
    $file = public_path($path);
    return rel_asset($path) . (is_file($file) ? '?v=' . substr((string) filemtime($file), -6) : '');
}

/**
 * Pautan laluan relatif kepada akar laman. Guna ini, bukan route(..., false): Laravel membuang awalan
 * seperti /ghiras daripada pautan relatif, lalu permintaan pergi ke aplikasi lain pada hos yang sama.
 */
function rel_route(string $name, mixed $params = []): string
{
    return preg_replace('#/index\.php$#', '', rtrim(request()->getBaseUrl(), '/')) . route($name, $params, false);
}
