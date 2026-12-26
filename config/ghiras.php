<?php

return [
    'version' => '0.4.0',
    'slogan' => 'Menanam Kebaikan, Menuai Kesolehan',

    // Pendaftaran keluarga awam. Lalai: ditutup dalam production (cth. apabila dibuka kepada internet melalui Funnel).
    // Jika true, pentadbir masih boleh menutupnya dari halaman Pentadbir.
    'allow_registration' => (bool) env('GHIRAS_ALLOW_REGISTRATION', env('APP_ENV', 'production') !== 'production'),

    // Alamat hubungan yang diwajibkan oleh perkhidmatan notifikasi pelayar (Google, Apple, Mozilla). Mesti https:// atau mailto:
    'push_subject' => env('GHIRAS_PUSH_SUBJECT', 'https://github.com/Tarbawy/Ghiras'),
];
