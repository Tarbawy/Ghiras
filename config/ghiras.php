<?php

return [
    'version' => '0.1.0',
    'slogan' => 'Menanam Kebaikan, Menuai Kesolehan',

    // Pendaftaran keluarga awam. Lalai: ditutup dalam production (cth. apabila dibuka kepada internet melalui Funnel).
    // Jika true, pentadbir masih boleh menutupnya dari halaman Pentadbir.
    'allow_registration' => (bool) env('GHIRAS_ALLOW_REGISTRATION', env('APP_ENV', 'production') !== 'production'),
];
