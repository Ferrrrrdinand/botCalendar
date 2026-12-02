<?php

declare(strict_types=1);

/**
 * Extensible Indonesian Synonym Dictionary for Rule-Based NLP.
 *
 * Structure:
 * - 'phrases': multi-word phrases replaced before single-word tokenization (canonical => [synonyms])
 * - 'words': single-word synonyms mapped to canonical form (canonical => [synonyms])
 * - 'activity_nouns': common Indonesian/English activity nouns preserved/recognized as event types
 */
return [
    'phrases' => [
        'besok' => [
            'hari berikutnya',
            'esok hari',
            'keesokan harinya',
            'hari esok',
            'besok hari',
            'besok pagi',
            'besok siang',
            'besok sore',
            'besok malam',
        ],
        'hari ini' => [
            'sekarang ini',
            'malam ini',
            'siang ini',
            'pagi ini',
            'sore ini',
            'hr ini',
            'hariini',
            'hari ni',
            'malem ini',
        ],
        'lusa' => [
            'besok lusa',
            'dua hari lagi',
        ],
        'minggu depan' => [
            'pekan depan',
            'minggu berikutnya',
            'pekan berikutnya',
            'minggu dpn',
            'mgg depan',
            'mgg dpn',
        ],
        'minggu ini' => [
            'pekan ini',
            'seminggu ini',
            'mgg ini',
        ],
        'akhir pekan' => [
            'weekend',
            'ujung minggu',
            'akhir minggu',
            'sabtu minggu',
        ],
        'kemarin' => [
            'hari sebelumnya',
            'kemaren',
        ],
        'ingatkan' => [
            'kasih tahu',
            'kasih tau',
            'kasi tau',
            'tolong ingat',
            'tolong ingatkan',
            'tolong ingetin',
            'pasang pengingat',
            'buat pengingat',
            'bikin pengingat',
            'set reminder',
            'bikin alarm',
            'pasang alarm',
            'jangan lupa',
            'ingetin dong',
            'ingatkan saya',
            'ingetin aku',
            'ingetin gua',
            'ingetin gw',
        ],
        'lihat' => [
            'apa saja',
            'apa aja',
            'ada apa saja',
            'ada apa aja',
            'ada apa',
            'cek semua',
            'lihat semua',
            'tampilkan semua',
            'kasih lihat',
            'liat dong',
            'cek dong',
        ],
        'cek bentrok' => [
            'ada bentrok',
            'apakah bentrok',
            'bentrok gak',
            'bentrok ga',
            'bentrok gk',
            'bentrok tidak',
            'bentrok kah',
            'tabrakan jadwal',
            'jadwal bentrok',
            'jadwal tabrakan',
            'ada yang tabrakan',
            'ada yg tabrakan',
            'cek konflik',
            'ada konflik',
            'tumpuk jadwal',
            'jadwal bertabrakan',
        ],
        'hubungkan google' => [
            'connect google',
            'konek google',
            'sambungkan google',
            'sambung google',
            'link google',
            'login google',
            'kaitkan google',
            'google calendar',
            'akun google',
        ],
        'sinkronkan kalender' => [
            'sync calendar',
            'sinkron kalender',
            'sinkronisasi kalender',
            'sync google',
            'sinkron google',
            'tarik jadwal google',
            'update kalender',
            'perbarui kalender',
        ],
    ],

    'words' => [
        // Activity / event types
        'rapat' => [
            'meeting', 'pertemuan', 'meet', 'rapatkerja', 'rakor', 'rakernas',
            'diskusi', 'briefing', 'koordinasi', 'konsultasi', 'evaluasi',
            'syncup', 'standup', 'call', 'teleconference', 'zoom', 'gmeet',
            'webex', 'musyawarah', 'rembukan', 'ngobrol',
        ],
        'kuliah' => [
            'kelas', 'perkuliahan', 'matkul', 'praktikum', 'asistensi',
            'bimbingan', 'skripsi', 'tesis', 'disertasi', 'responsi',
            'studium', 'kampus',
        ],
        'acara' => [
            'kegiatan', 'event', 'agenda', 'aktivitas', 'program',
            'sesi', 'hajatan', 'resepsi', 'perayaan', 'seremonial',
        ],
        'jadwal' => [
            'schedule', 'skedul', 'list', 'daftar', 'rundown',
            'rencana', 'plan', 'susunan', 'itinerary',
        ],
        'ibadah' => [
            'kebaktian', 'pelayanan', 'doa', 'persekutuan', 'komsel',
            'rehearsal', 'gereja', 'misa', 'kebaktianku', 'fellowship',
            'retreat', 'kkr',
        ],
        'olahraga' => [
            'gym', 'fitness', 'lari', 'jogging', 'futsal', 'badminton',
            'bulutangkis', 'basket', 'renang', 'sepeda', 'gowes',
            'workout', 'senam', 'yoga', 'pilates', 'tenis', 'padel',
            'golf', 'cardio', 'treadmill',
        ],

        // CRUD actions (formal, casual/slang, singkatan WA, English)
        'buat' => [
            'tambah', 'tambahkan', 'tambahin', 'tmbh', 'catat', 'catatkan',
            'catatin', 'jadwalkan', 'jadwalin', 'bikin', 'bikinin', 'create',
            'add', 'simpan', 'simpen', 'atur', 'aturin', 'pasang', 'masukkan',
            'masukin', 'input', 'booking', 'book', 'reservasi', 'plotting',
            'plot', 'rencanakan', 'agendakan',
        ],
        'lihat' => [
            'tampilkan', 'tampilin', 'cek', 'cekin', 'periksa', 'tunjukkan',
            'tunjukin', 'show', 'read', 'buka', 'intip', 'pantau', 'liat',
            'liatin', 'bacakan', 'sebutkan',
        ],
        'ubah' => [
            'edit', 'ganti', 'gantiin', 'revisi', 'perbarui', 'update',
            'geser', 'pindah', 'pindahin', 'reschedule', 'mundurin',
            'majuin', 'ubahin', 'koreksi', 'sesuaikan', 'rubah', 'betulkan',
        ],
        'hapus' => [
            'hilangkan', 'hilangin', 'delete', 'del', 'batalkan', 'batalin',
            'batal', 'cancel', 'remove', 'buang', 'apus', 'apusin', 'coret',
            'kosongkan', 'bersihkan', 'drop', 'tiadakan',
        ],
        'cari' => [
            'search', 'temukan', 'carikan', 'cariin', 'find', 'lacak',
            'filter', 'telusuri', 'cekkan',
        ],

        // Reminder
        'ingatkan' => [
            'ingetin', 'reminder', 'pengingat', 'remind', 'alarm',
            'notifikasi', 'notif', 'peringatan', 'infoin', 'kabari',
            'kabarin', 'panggil', 'bangunkan', 'bangunin',
        ],

        // Time abbreviations & casual markers
        'jam' => ['pukul', 'pkl', 'pk', 'jm', 'pukl', 'jamnya'],
        'setengah' => ['stgh', 'stengah', 'stngah', 'stng', 'set'],
        'menit' => ['mnt', 'min', 'menitan', 'mntan'],
        'hari' => ['hr', 'hri'],
        'minggu' => ['pekan', 'mgg', 'mggu', 'mg'],
        'bulan' => ['bln', 'blnan'],
        'besok' => ['bsk', 'esok', 'besuk', 'bsok'],
        'lusa' => ['ls'],
        'kemarin' => ['kmrn', 'kmrin', 'kemaren'],
        'pagi' => ['pg', 'pagi2'],
        'siang' => ['sg'],
        'sore' => ['sr', 'petang'],
        'malam' => ['mlm', 'malem'],
        'bantuan' => [
            'help', 'tolong', 'panduan', 'menu', 'fitur', 'perintah',
            'command', 'commands', 'tutor', 'tutorial', 'caranya', 'bisa',
        ],
    ],

    // Canonical nouns that indicate an activity even without an explicit "buat/tambah" verb
    'activity_nouns' => [
        // Kerja, Bisnis & Freelance
        'rapat', 'proyek', 'project', 'presentasi', 'wawancara', 'interview',
        'seminar', 'webinar', 'workshop', 'training', 'pelatihan', 'deadline',
        'demo', 'launching', 'rilis', 'audit', 'survei', 'survey', 'kunjungan',
        'visit', 'kerja', 'lembur', 'shift', 'piket', 'mentoring', 'coaching',
        'pameran', 'expo', 'pitching', 'closing', 'deal', 'kontrak', 'tandatangan',
        'negosiasi', 'onboarding', 'orientasi', 'evaluasi', 'review', 'laporan',
        'klien', 'client', 'vendor', 'supplier', 'tender',

        // Pendidikan & Akademik
        'kuliah', 'sidang', 'ujian', 'uts', 'uas', 'kuis', 'quiz', 'tugas',
        'belajar', 'les', 'kursus', 'bimbel', 'tryout', 'praktik', 'magang',
        'pkl', 'kkn', 'yudisium', 'wisuda',

        // Pelayanan, Komunitas & Kreatif
        'ibadah', 'multimedia', 'latihan', 'rekaman', 'shooting', 'syuting',
        'live', 'streaming', 'upload', 'publish', 'editing', 'desain',
        'photoshoot', 'videoshoot', 'podcast', 'gladi', 'soundcheck',

        // Kesehatan & Olahraga
        'olahraga', 'dokter', 'checkup', 'kontrol', 'terapi', 'vaksin',
        'fisioterapi', 'konseling', 'periksa', 'lab', 'rontgen', 'gigi',
        'imunisasi', 'donor',

        // Personal, Sosial & Rumah Tangga
        'acara', 'janji', 'makan', 'dinner', 'lunch', 'sarapan', 'brunch',
        'ngopi', 'nongkrong', 'kumpul', 'arisan', 'kondangan', 'nikahan',
        'lamaran', 'tunangan', 'ultah', 'reuni', 'nonton', 'bioskop',
        'konser', 'festival', 'belanja', 'fitting', 'potong', 'salon',
        'barbershop', 'pindahan', 'bersih', 'masak',

        // Perjalanan, Kendaraan & Administrasi
        'penerbangan', 'flight', 'kereta', 'pesawat', 'kapal', 'bus',
        'travel', 'trip', 'perjalanan', 'liburan', 'staycation', 'camping',
        'cuti', 'izin', 'servis', 'maintenance', 'cuci', 'oli',
        'kir', 'stnk', 'sim', 'paspor', 'visa', 'jemput', 'antar', 'kirim',
        'ambil', 'bayar', 'tagihan', 'cicilan', 'pajak', 'listrik', 'air',
        'internet', 'transfer', 'setor', 'urus', 'bank', 'notaris',
    ],
];
