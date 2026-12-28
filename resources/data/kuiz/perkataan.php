<?php

/**
 * Bank perkataan untuk kuiz: bahasa => tahap => [perkataan => makna].
 * Tahap 1: hingga 9 tahun, tahap 2: 10 hingga 12 tahun, tahap 3: 13 tahun ke atas.
 * Dalam satu tahap, dua perkataan tidak boleh mempunyai makna yang sama atau hampir sama: maknanya menjadi pilihan jawapan.
 */
return [
    'arab' => [
        1 => [
            'بَيْت' => 'rumah', 'مَدْرَسَة' => 'sekolah', 'كِتَاب' => 'buku', 'قَلَم' => 'pen', 'بَاب' => 'pintu', 'مَسْجِد' => 'masjid', 'مَاء' => 'air',
            'شَمْس' => 'matahari', 'قَمَر' => 'bulan', 'قِطَّة' => 'kucing', 'سَمَك' => 'ikan', 'أَب' => 'ayah', 'أُمّ' => 'ibu', 'كُرْسِيّ' => 'kerusi',
            'شَجَرَة' => 'pokok', 'تُفَّاح' => 'epal', 'خُبْز' => 'roti', 'حَلِيب' => 'susu', 'يَد' => 'tangan', 'عَيْن' => 'mata', 'سَيَّارَة' => 'kereta',
            'وَلَد' => 'budak lelaki', 'بِنْت' => 'budak perempuan', 'كَبِير' => 'besar', 'صَغِير' => 'kecil', 'وَرْدَة' => 'bunga ros',
        ],
        2 => [
            'نَافِذَة' => 'tingkap', 'مِفْتَاح' => 'kunci', 'طَبِيب' => 'doktor', 'مُسْتَشْفَى' => 'hospital', 'سُوق' => 'pasar', 'مَطْبَخ' => 'dapur',
            'طَرِيق' => 'jalan', 'مَطَر' => 'hujan', 'سَمَاء' => 'langit', 'بَحْر' => 'laut', 'جَبَل' => 'gunung', 'حِصَان' => 'kuda', 'طَائِر' => 'burung',
            'مُعَلِّم' => 'guru', 'صَدِيق' => 'kawan', 'جَدِيد' => 'baharu', 'قَدِيم' => 'lama', 'جَمِيل' => 'cantik', 'سَرِيع' => 'laju',
            'يَكْتُبُ' => 'menulis', 'يَقْرَأُ' => 'membaca', 'يَأْكُلُ' => 'makan', 'يَشْرَبُ' => 'minum', 'يَنَامُ' => 'tidur', 'يَذْهَبُ' => 'pergi',
            'أُسْبُوع' => 'minggu', 'غَدًا' => 'esok', 'أَمْسِ' => 'semalam',
        ],
        3 => [
            'مُجْتَمَع' => 'masyarakat', 'حُرِّيَّة' => 'kebebasan', 'عَدْل' => 'keadilan', 'مَسْؤُولِيَّة' => 'tanggungjawab', 'صَبْر' => 'kesabaran',
            'نَجَاح' => 'kejayaan', 'اِقْتِصَاد' => 'ekonomi', 'بِيئَة' => 'persekitaran', 'تَارِيخ' => 'sejarah', 'لُغَة' => 'bahasa', 'مُسْتَقْبَل' => 'masa depan',
            'حُكُومَة' => 'kerajaan', 'تَعَاوُن' => 'kerjasama', 'مُشْكِلَة' => 'masalah', 'فِكْرَة' => 'idea', 'صِحَّة' => 'kesihatan', 'ثَقَافَة' => 'kebudayaan',
            'يَسْتَخْدِمُ' => 'menggunakan', 'يُسَاعِدُ' => 'membantu', 'يَبْحَثُ' => 'mencari', 'يَفْهَمُ' => 'memahami', 'يَنْتَظِرُ' => 'menunggu',
            'مُهِمّ' => 'penting', 'صَعْب' => 'sukar', 'سَهْل' => 'mudah', 'ضَعِيف' => 'lemah', 'قَوِيّ' => 'kuat', 'اِمْتِحَان' => 'peperiksaan', 'هَوَاء' => 'udara',
        ],
    ],
    'inggeris' => [
        1 => [
            'cat' => 'kucing', 'house' => 'rumah', 'book' => 'buku', 'water' => 'air', 'tree' => 'pokok', 'school' => 'sekolah', 'door' => 'pintu', 'fish' => 'ikan',
            'bird' => 'burung', 'chair' => 'kerusi', 'bread' => 'roti', 'milk' => 'susu', 'hand' => 'tangan', 'eye' => 'mata', 'sun' => 'matahari', 'moon' => 'bulan',
            'star' => 'bintang', 'rain' => 'hujan', 'big' => 'besar', 'small' => 'kecil', 'red' => 'merah', 'green' => 'hijau', 'happy' => 'gembira', 'run' => 'lari',
            'eat' => 'makan', 'sleep' => 'tidur', 'friend' => 'kawan', 'flower' => 'bunga',
        ],
        2 => [
            'kitchen' => 'dapur', 'window' => 'tingkap', 'mountain' => 'gunung', 'river' => 'sungai', 'bridge' => 'jambatan', 'market' => 'pasar',
            'weather' => 'cuaca', 'honest' => 'jujur', 'brave' => 'berani', 'lazy' => 'malas', 'heavy' => 'berat', 'empty' => 'kosong', 'borrow' => 'meminjam',
            'remember' => 'mengingati', 'forget' => 'terlupa', 'answer' => 'jawapan', 'breakfast' => 'sarapan', 'neighbour' => 'jiran', 'farmer' => 'petani',
            'butterfly' => 'rama-rama', 'island' => 'pulau', 'thirsty' => 'dahaga', 'quiet' => 'senyap', 'arrive' => 'tiba', 'choose' => 'memilih', 'dangerous' => 'berbahaya',
        ],
        3 => [
            'achievement' => 'pencapaian', 'environment' => 'persekitaran', 'responsible' => 'bertanggungjawab', 'knowledge' => 'pengetahuan', 'opportunity' => 'peluang',
            'patience' => 'kesabaran', 'generous' => 'pemurah', 'reliable' => 'boleh dipercayai', 'ancient' => 'purba', 'improve' => 'menambah baik', 'encourage' => 'menggalakkan',
            'reduce' => 'mengurangkan', 'predict' => 'meramal', 'evidence' => 'bukti', 'drought' => 'kemarau', 'harvest' => 'menuai', 'grateful' => 'bersyukur',
            'reluctant' => 'keberatan', 'abundant' => 'melimpah', 'consequence' => 'akibat', 'persuade' => 'memujuk', 'temporary' => 'sementara', 'courage' => 'keberanian',
            'ambition' => 'cita-cita', 'avoid' => 'mengelak', 'society' => 'masyarakat', 'government' => 'kerajaan', 'obstacle' => 'halangan',
        ],
    ],
];
