<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Data asas sistem: tahap pokok, templat domain & amalan, tetapan sistem. Selamat dijalankan berulang kali. */
    public function run(): void
    {
        $this->call([
            LevelSeeder::class,
            TemplateSeeder::class,
        ]);
    }
}
