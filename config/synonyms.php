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
        ],
        'hari ini' => [
            'sekarang ini',
            'malam ini',
            'siang ini',
            'pagi ini',
            'sore ini',
        ],
        'minggu depan' => [
            'pekan depan',
            'minggu berikutnya',
            'pekan berikutnya',
        ],
        'akhir pekan' => [
            'weekend',
            'ujung minggu',
        ],
        'ingatkan' => [
            'kasih tahu',
            'kasih tau',
            'tolong ingat',
            'pasang pengingat',
            'buat pengingat',
            'set reminder',
        ],
        'cek bentrok' => [
            'ada bentrok',
            'apakah bentrok',
            'bentrok gak',
            'bentrok tidak',
            'tabrakan jadwal',
            'jadwal bentrok',
            'cek konflik',
        ],
        'hubungkan google' => [
            'connect google',
            'konek google',
            'sambungkan google',
            'link google',
            'login google',
            'google calendar',
        ],
        'sinkronkan kalender' => [
            'sync calendar',
            'sinkron kalender',
            'sinkronisasi kalender',
            'sync google',
            'sinkron google',
        ],
    ],

    'words' => [
        // Activity / event types
        'rapat' => ['meeting', 'pertemuan', 'meet', 'rapatkerja', 'diskusi', 'briefing'],
        'kuliah' => ['kelas', 'perkuliahan', 'matkul', 'praktikum'],
        'acara' => ['kegiatan', 'event', 'agenda', 'aktivitas'],
        'jadwal' => ['schedule', 'skedul', 'list', 'daftar'],

        // CRUD actions
        'buat' => ['tambah', 'tambahkan', 'catat', 'jadwalkan', 'bikin', 'create', 'add', 'simpan', 'atur'],
        'lihat' => ['tampilkan', 'cek', 'periksa', 'tunjukkan', 'show', 'read', 'apa saja', 'ada apa'],
        'ubah' => ['edit', 'ganti', 'revisi', 'perbarui', 'update', 'geser', 'pindah', 'reschedule'],
        'hapus' => ['hilangkan', 'delete', 'batalkan', 'batal', 'cancel', 'remove', 'buang'],
        'cari' => ['search', 'temukan', 'carikan', 'find'],

        // Reminder
        'ingatkan' => ['reminder', 'pengingat', 'remind', 'alarm', 'notifikasi', 'notif'],

        // Time abbreviations & markers
        'jam' => ['pukul', 'pkl', 'pk'],
        'setengah' => ['stgh', 'stengah'],
        'menit' => ['mnt', 'min'],
        'hari' => ['hr'],
        'minggu' => ['pekan', 'mgg'],
        'besok' => ['bsk', 'esok'],
        'kemarin' => ['kmrn'],
        'bantuan' => ['help', 'tolong', 'panduan', 'menu', 'fitur', 'perintah'],
    ],

    // Canonical nouns that indicate an activity even without an explicit "buat/tambah" verb
    'activity_nouns' => [
        'rapat',
        'kuliah',
        'acara',
        'janji',
        'presentasi',
        'wawancara',
        'interview',
        'seminar',
        'webinar',
        'workshop',
        'training',
        'pelatihan',
        'olahraga',
        'gym',
        'dokter',
        'checkup',
        'sidang',
        'ujian',
        'tugas',
        'deadline',
        'makan',
        'dinner',
        'lunch',
        'nongkrong',
        'kumpul',
        'penerbangan',
        'flight',
        'servis',
        'liburan',
        'cuti',
    ],
];
