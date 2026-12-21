<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LevelSeeder extends Seeder
{
    /** Ambang XP: ~120–150 XP sehari → Berbuah dalam ~6 bulan istiqamah (tadarruj). */
    public const LEVELS = [
        [1, 'Benih', '🌰', 0],
        [2, 'Percambahan', '🌱', 500],
        [3, 'Tunas', '🌿', 1500],
        [4, 'Anak Pokok', '🪴', 3500],
        [5, 'Pokok Rendang', '🌳', 7000],
        [6, 'Berbunga', '🌸', 12000],
        [7, 'Berbuah', '🍎', 20000],
        [8, 'Kebun Kebaikan', '🌳🍎🌳', 30000],
    ];

    public function run(): void
    {
        foreach (self::LEVELS as [$level, $name, $icon, $min]) {
            DB::table('levels')->updateOrInsert(['level' => $level], ['name' => $name, 'icon' => $icon, 'min_xp' => $min]);
        }
    }
}
