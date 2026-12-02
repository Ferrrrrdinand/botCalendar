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
        ],
        'hari ini' => [
            'sekarang ini',
            'malam ini',
            'siang ini',
            'pagi ini',
            'sore ini',
            'hr ini',
            'hariini',
        ],
        'minggu depan' => [
            'pekan depan',
            'minggu berikutnya',
            'pekan berikutnya',
            'minggu dpn',
        ],
        'minggu ini' => [
            'pekan ini',
            'seminggu ini',
        ],
        'akhir pekan' => [
            'weekend',
            'ujung minggu',
            'akhir minggu',
        ],
        'kemarin' => [
            'hari sebelumnya',
        ],
        'ingatkan' => [
            'kasih tahu',
            'kasih tau',
            'tolong ingat',
            'tolong ingatkan',
            'pasang pengingat',
            'buat pengingat',
            'set reminder',
            'bikin alarm',
            'pasang alarm',
            'jangan lupa',
        ],
        'lihat' => [
            'apa saja',
            'apa aja',
            'ada apa saja',
            'ada apa aja',
            'ada apa',
            'cek semua',
        ],
        'cek bentrok' => [
            'ada bentrok',
            'apakah bentrok',
            'bentrok gak',
            'bentrok ga',
            'bentrok tidak',
            'tabrakan jadwal',
            'jadwal bentrok',
            'jadwal tabrakan',
            'ada yang tabrakan',
            'cek konflik',
        ],
        'hubungkan google' => [
            'connect google',
            'konek google',
            'sambungkan google',
            'link google',
            'login google',
            'kaitkan google',
            'google calendar',
        ],
        'sinkronkan kalender' => [
            'sync calendar',
            'sinkron kalender',
            'sinkronisasi kalender',
            'sync google',
            'sinkron google',
            'tarik jadwal google',
            'update kalender',
        ],
    ],

    'words' => [
        // Activity / event types
        'rapat' => [
            'meeting', 'pertemuan', 'meet', 'rapatkerja', 'diskusi',
            'briefing', 'koordinasi', 'konsultasi', 'evaluasi', 'syncup',
            'standup', 'call', 'teleconference',
        ],
        'kuliah' => [
            'kelas', 'perkuliahan', 'matkul', 'praktikum', 'asistensi',
            'bimbingan', 'skripsi', 'tesis', 'responsi',
        ],
        'acara' => [
            'kegiatan', 'event', 'agenda', 'aktivitas', 'program',
            'sesi',
        ],
        'jadwal' => [
            'schedule', 'skedul', 'list', 'daftar', 'rundown',
            'rencana', 'plan',
        ],
        'ibadah' => [
            'kebaktian', 'pelayanan', 'doa', 'persekutuan', 'komsel',
            'rehearsal', 'gereja',
        ],
        'olahraga' => [
            'gym', 'fitness', 'lari', 'jogging', 'futsal', 'badminton',
            'bulutangkis', 'basket', 'renang', 'sepeda', 'gowes',
            'workout', 'senam', 'yoga',
        ],

        // CRUD actions (formal, casual/slang, English)
        'buat' => [
            'tambah', 'tambahkan', 'tambahin', 'catat', 'catatkan', 'catatin',
            'jadwalkan', 'jadwalin', 'bikin', 'bikinin', 'create', 'add',
            'simpan', 'simpen', 'atur', 'pasang', 'masukkan', 'masukin',
            'input', 'booking',
        ],
        'lihat' => [
            'tampilkan', 'tampilin', 'cek', 'cekin', 'periksa', 'tunjukkan',
            'tunjukin', 'show', 'read', 'buka', 'intip', 'pantau',
        ],
        'ubah' => [
            'edit', 'ganti', 'gantiin', 'revisi', 'perbarui', 'update',
            'geser', 'pindah', 'pindahin', 'reschedule', 'mundurin',
            'majuin', 'ubahin', 'koreksi',
        ],
        'hapus' => [
            'hilangkan', 'hilangin', 'delete', 'del', 'batalkan', 'batalin',
            'batal', 'cancel', 'remove', 'buang', 'apus', 'coret', 'kosongkan',
        ],
        'cari' => [
            'search', 'temukan', 'carikan', 'cariin', 'find', 'lacak', 'filter',
        ],

        // Reminder
        'ingatkan' => [
            'ingetin', 'reminder', 'pengingat', 'remind', 'alarm',
            'notifikasi', 'notif', 'peringatan', 'infoin', 'kabari', 'kabarin',
        ],

        // Time abbreviations & casual markers
        'jam' => ['pukul', 'pkl', 'pk', 'jm', 'pukl'],
        'setengah' => ['stgh', 'stengah', 'stngah', 'stng'],
        'menit' => ['mnt', 'min', 'menitan'],
        'hari' => ['hr', 'hri'],
        'minggu' => ['pekan', 'mgg', 'mggu'],
        'besok' => ['bsk', 'esok', 'besuk'],
        'lusa' => ['ls'],
        'kemarin' => ['kmrn', 'kmrin'],
        'bantuan' => [
            'help', 'tolong', 'panduan', 'menu', 'fitur', 'perintah',
            'command', 'commands', 'tutor', 'tutorial', 'caranya',
        ],
    ],

    // Canonical nouns that indicate an activity even without an explicit "buat/tambah" verb
    'activity_nouns' => [
        // Kerja & Bisnis
        'rapat', 'proyek', 'project', 'presentasi', 'wawancara', 'interview', 'seminar', 'webinar',
        'workshop', 'training', 'pelatihan', 'deadline', 'demo', 'launching',
        'rilis', 'audit', 'survei', 'survey', 'kunjungan', 'visit', 'kerja',
        'lembur', 'shift', 'piket', 'mentoring', 'coaching', 'pameran', 'expo',

        // Pendidikan
        'kuliah', 'sidang', 'ujian', 'tugas', 'belajar', 'les', 'kursus',

        // Pelayanan, Komunitas & Kreatif
        'ibadah', 'multimedia', 'latihan', 'rekaman', 'shooting', 'live',
        'streaming', 'upload', 'publish',

        // Kesehatan & Olahraga
        'olahraga', 'dokter', 'checkup', 'kontrol', 'terapi', 'vaksin',

        // Personal, Sosial & Rumah Tangga
        'acara', 'janji', 'makan', 'dinner', 'lunch', 'sarapan', 'nongkrong',
        'kumpul', 'arisan', 'kondangan', 'nikahan', 'ultah', 'wisuda', 'reuni',
        'nonton', 'bioskop', 'konser', 'belanja',

        // Perjalanan & Administrasi
        'penerbangan', 'flight', 'kereta', 'pesawat', 'perjalanan', 'trip',
        'travel', 'liburan', 'cuti', 'servis', 'maintenance', 'cuci',
        'jemput', 'antar', 'kirim', 'ambil', 'bayar', 'tagihan', 'cicilan',
        'pajak',
    ],
];
