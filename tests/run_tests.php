<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use App\NLP\ClassScheduleImageParser;
use App\NLP\DateParser;
use App\NLP\FinanceParser;
use App\Service\IcsSyncService;
use App\Service\ResponseFormatter;
use App\NLP\IntentDetector;
use App\NLP\NlpEngine;
use App\NLP\SynonymDictionary;
use App\NLP\TextNormalizer;
use App\NLP\TimeParser;

$passed = 0;
$failed = 0;

function assertSameValue(mixed $expected, mixed $actual, string $label): void
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
    } else {
        $failed++;
        echo "[FAIL] {$label}\n  Expected: " . var_export($expected, true) . "\n  Actual:   " . var_export($actual, true) . "\n";
    }
}

// Reference time: Wednesday, 2026-12-02 07:47:00 Asia/Jakarta
$ref = new DateTimeImmutable('2026-12-02 07:47:00', new DateTimeZone('Asia/Jakarta'));

// 1. TextNormalizer & SynonymDictionary
$normalizer = new TextNormalizer(new SynonymDictionary());
$norm = $normalizer->normalize('Besok pkl. 10.30 ada Meeting Proyek!');
assertSameValue('Besok pkl. 10.30 ada Meeting Proyek!', $norm['original'], 'Preserves original text');
assertSameValue('besok jam 10:30 ada rapat proyek', $norm['normalized'], 'Normalizes pkl, 10.30, and meeting->rapat');

// 2. DateParser
$dateParser = new DateParser('Asia/Jakarta');
assertSameValue('2026-12-02', $dateParser->parse('hari ini', $ref)['date'], 'Date: hari ini');
assertSameValue('2026-12-03', $dateParser->parse('besok', $ref)['date'], 'Date: besok');
assertSameValue('2026-12-04', $dateParser->parse('lusa', $ref)['date'], 'Date: lusa');
assertSameValue('2026-12-01', $dateParser->parse('kemarin', $ref)['date'], 'Date: kemarin');
assertSameValue('2026-12-07', $dateParser->parse('minggu depan', $ref)['date'], 'Date: minggu depan (start)');
assertSameValue('2026-12-13', $dateParser->parse('minggu depan', $ref)['end_date'], 'Date: minggu depan (end)');
assertSameValue('2026-12-07', $dateParser->parse('senin depan', $ref)['date'], 'Date: senin depan');
assertSameValue('2026-12-05', $dateParser->parse('akhir pekan', $ref)['date'], 'Date: akhir pekan');
assertSameValue('2026-12-01', $dateParser->parse('awal bulan', $ref)['date'], 'Date: awal bulan');
assertSameValue('2026-12-31', $dateParser->parse('akhir bulan', $ref)['date'], 'Date: akhir bulan');
assertSameValue('2026-12-15', $dateParser->parse('tanggal 15 desember', $ref)['date'], 'Date: tanggal 15 desember');
assertSameValue('2026-12-05', $dateParser->parse('3 hari lagi', $ref)['date'], 'Date: 3 hari lagi');
assertSameValue('2026-12-16', $dateParser->parse('2 minggu lagi', $ref)['date'], 'Date: 2 minggu lagi');

// 3. TimeParser
$timeParser = new TimeParser('Asia/Jakarta');
assertSameValue('07:00:00', $timeParser->parse('jam 7 pagi', $ref)['start_time'], 'Time: jam 7 pagi');
assertSameValue('14:00:00', $timeParser->parse('jam 2 siang', $ref)['start_time'], 'Time: jam 2 siang');
assertSameValue('20:00:00', $timeParser->parse('jam 8 malam', $ref)['start_time'], 'Time: jam 8 malam');
assertSameValue('07:30:00', $timeParser->parse('setengah 8 pagi', $ref)['start_time'], 'Time: setengah 8 pagi');
assertSameValue('20:30:00', $timeParser->parse('setengah 9 malam', $ref)['start_time'], 'Time: setengah 9 malam');
assertSameValue('10:30:00', $timeParser->parse('jam 10:30', $ref)['start_time'], 'Time: jam 10:30');
assertSameValue('14:30:00', $timeParser->parse('jam 14:30', $ref)['start_time'], 'Time: jam 14:30');
assertSameValue('08:17:00', $timeParser->parse('30 menit lagi', $ref)['start_time'], 'Time: 30 menit lagi');
assertSameValue('09:47:00', $timeParser->parse('2 jam lagi', $ref)['start_time'], 'Time: 2 jam lagi');

$range = $timeParser->parse('jam 9 pagi sampai 11 siang', $ref);
assertSameValue('09:00:00', $range['start_time'], 'Time range start');
assertSameValue('11:00:00', $range['end_time'], 'Time range end');
assertSameValue(120, $range['duration_minutes'], 'Time range duration');

// 4. IntentDetector (all 13 intents)
$nlp = new NlpEngine(new SynonymDictionary(), 'Asia/Jakarta');
assertSameValue(IntentDetector::CREATE_SCHEDULE, $nlp->analyze('Besok jam 10 pagi ada rapat dengan klien', $ref)['intent'], 'Intent: CREATE_SCHEDULE');
assertSameValue(IntentDetector::READ_SCHEDULE, $nlp->analyze('Lihat jadwal tanggal 15 Desember', $ref)['intent'], 'Intent: READ_SCHEDULE');
assertSameValue(IntentDetector::UPDATE_SCHEDULE, $nlp->analyze('Ubah rapat klien jadi lusa jam 14:00', $ref)['intent'], 'Intent: UPDATE_SCHEDULE');
assertSameValue(IntentDetector::DELETE_SCHEDULE, $nlp->analyze('Hapus jadwal rapat klien', $ref)['intent'], 'Intent: DELETE_SCHEDULE');
assertSameValue(IntentDetector::SEARCH_SCHEDULE, $nlp->analyze('Cari jadwal meeting', $ref)['intent'], 'Intent: SEARCH_SCHEDULE');
assertSameValue(IntentDetector::CHECK_TODAY, $nlp->analyze('Hari ini ada jadwal apa saja?', $ref)['intent'], 'Intent: CHECK_TODAY');
assertSameValue(IntentDetector::CHECK_TOMORROW, $nlp->analyze('Cek jadwal besok', $ref)['intent'], 'Intent: CHECK_TOMORROW');
assertSameValue(IntentDetector::CHECK_WEEK, $nlp->analyze('Lihat jadwal minggu depan', $ref)['intent'], 'Intent: CHECK_WEEK');
assertSameValue(IntentDetector::SET_REMINDER, $nlp->analyze('Ingatkan saya minum vitamin jam 8 malam', $ref)['intent'], 'Intent: SET_REMINDER');
assertSameValue(IntentDetector::CHECK_CONFLICT, $nlp->analyze('Cek bentrok hari ini', $ref)['intent'], 'Intent: CHECK_CONFLICT');
assertSameValue(IntentDetector::CONNECT_GOOGLE, $nlp->analyze('Hubungkan Google Calendar', $ref)['intent'], 'Intent: CONNECT_GOOGLE');
assertSameValue(IntentDetector::SYNC_CALENDAR, $nlp->analyze('Sinkronkan kalender sekarang', $ref)['intent'], 'Intent: SYNC_CALENDAR');
assertSameValue(IntentDetector::HELP, $nlp->analyze('/help', $ref)['intent'], 'Intent: HELP');

// 5. Full Entity Extraction
$full = $nlp->analyze('Buat jadwal Meeting Evaluasi Q4 besok jam 2 siang selama 2 jam di Ruang Garuda ingatkan 30 menit sebelumnya catatan: bawa laporan', $ref);
assertSameValue(IntentDetector::CREATE_SCHEDULE, $full['intent'], 'Full intent');
assertSameValue('Meeting Evaluasi Q4', $full['entities']['title'], 'Full title preserved');
assertSameValue('2026-12-03', $full['entities']['event_date'], 'Full date');
assertSameValue('14:00:00', $full['entities']['start_time'], 'Full start_time');
assertSameValue('16:00:00', $full['entities']['end_time'], 'Full end_time');
assertSameValue(120, $full['entities']['duration_minutes'], 'Full duration');
assertSameValue('Ruang Garuda', $full['entities']['location'], 'Full location');
assertSameValue('bawa laporan', $full['entities']['description'], 'Full description');
assertSameValue(30, $full['entities']['reminder_minutes'], 'Full reminder_minutes');

// 6. Real-world edge cases
$sabtu = $nlp->analyze('saya ingin untuk di hari sabtu saya ada jadwal Multimedia GMS', $ref);
assertSameValue(IntentDetector::CREATE_SCHEDULE, $sabtu['intent'], 'Real-world: saya ada jadwal -> CREATE_SCHEDULE');
assertSameValue('2026-12-05', $sabtu['entities']['event_date'], 'Real-world: sabtu date');
assertSameValue('Multimedia GMS', $sabtu['entities']['title'], 'Real-world: Multimedia GMS title');

$fullDay = $timeParser->parse('satu hari penuh', $ref);
assertSameValue('00:00:00', $fullDay['start_time'], 'Time: satu hari penuh start');
assertSameValue('23:59:00', $fullDay['end_time'], 'Time: satu hari penuh end');

$tambah = $nlp->analyze('tambahkan jadwal itu', $ref);
assertSameValue('Itu', $tambah['entities']['title'], 'No leftover "Kan" from tambahkan');

// 7. Assistant features: Task deadlines, complete task, and recurring classes
$task = $nlp->analyze('Deadline tugas Statkom besok', $ref);
assertSameValue(IntentDetector::CREATE_SCHEDULE, $task['intent'], 'Task deadline intent');
assertSameValue('task', $task['entities']['category'], 'Task category detected');
assertSameValue('2026-12-03', $task['entities']['event_date'], 'Task date');

$checkTasks = $nlp->analyze('Cek daftar tugas', $ref);
assertSameValue(IntentDetector::CHECK_TASKS, $checkTasks['intent'], 'Intent: CHECK_TASKS');

$doneTask = $nlp->analyze('Tugas Statkom sudah selesai', $ref);
assertSameValue(IntentDetector::COMPLETE_TASK, $doneTask['intent'], 'Intent: COMPLETE_TASK');
assertSameValue('Statkom', $doneTask['entities']['title'], 'Complete task title');

$kuliah = $nlp->analyze('Setiap hari Senin jam 08:00 sampai 10:30 kuliah AI di Ruang B201', $ref);
assertSameValue(IntentDetector::CREATE_SCHEDULE, $kuliah['intent'], 'Recurring class intent');
assertSameValue('class', $kuliah['entities']['category'], 'Class category detected');
assertSameValue(true, $kuliah['entities']['is_recurring'], 'Recurring flag detected');
assertSameValue('08:00:00', $kuliah['entities']['start_time'], 'Class start_time');
assertSameValue('10:30:00', $kuliah['entities']['end_time'], 'Class end_time');
assertSameValue('Ruang B201', $kuliah['entities']['location'], 'Class location');

$checkClasses = $nlp->analyze('Jadwal kuliah apa saja?', $ref);
assertSameValue(IntentDetector::CHECK_CLASSES, $checkClasses['intent'], 'Intent: CHECK_CLASSES');

// 8. ClassScheduleImageParser (OCR text -> class entries)
$imgParser = new ClassScheduleImageParser('Asia/Jakarta');
$sampleOcr = <<<TEXT
Senin 08:00 - 10:30 Kecerdasan Buatan R. B201
Selasa, 13.00-15.30 Basis Data Lab 2
Rabu
09:30 - 11:10
Pemrograman Web
Ruang C302
TEXT;

$parsedClasses = $imgParser->parse($sampleOcr, $ref);
assertSameValue(3, count($parsedClasses), 'OCR Parser: extracts 3 classes');
assertSameValue('Kecerdasan Buatan', $parsedClasses[0]['title'], 'OCR Parser row 1 title');
assertSameValue('R. B201', $parsedClasses[0]['location'], 'OCR Parser row 1 room');
assertSameValue('Basis Data', $parsedClasses[1]['title'], 'OCR Parser row 2 title');
assertSameValue('13:00:00', $parsedClasses[1]['start_time'], 'OCR Parser row 2 start_time');
assertSameValue('Pemrograman Web', $parsedClasses[2]['title'], 'OCR Parser row 3 multi-line title');
assertSameValue('Ruang C302', $parsedClasses[2]['location'], 'OCR Parser row 3 multi-line room');

// 9. Telegram Reply Keyboard button detection
assertSameValue(IntentDetector::CHECK_TODAY, $nlp->analyze('📅 Hari Ini', $ref)['intent'], 'Button: Hari Ini');
assertSameValue(IntentDetector::CHECK_TOMORROW, $nlp->analyze('📆 Besok', $ref)['intent'], 'Button: Besok');
assertSameValue(IntentDetector::CHECK_WEEK, $nlp->analyze('🗓️ Minggu Ini', $ref)['intent'], 'Button: Minggu Ini');
assertSameValue(IntentDetector::CHECK_TASKS, $nlp->analyze('📝 Tugas', $ref)['intent'], 'Button: Tugas');
assertSameValue(IntentDetector::CHECK_CLASSES, $nlp->analyze('🎓 Kuliah', $ref)['intent'], 'Button: Kuliah');
assertSameValue(IntentDetector::CHECK_CONFLICT, $nlp->analyze('⚠️ Cek Bentrok', $ref)['intent'], 'Button: Cek Bentrok');
assertSameValue(IntentDetector::SYNC_CALENDAR, $nlp->analyze('☁️ Sync Google', $ref)['intent'], 'Button: Sync Google');
assertSameValue(IntentDetector::HELP, $nlp->analyze('❓ Bantuan', $ref)['intent'], 'Button: Bantuan');
$addBtn = $nlp->analyze('➕ Tambah Jadwal', $ref);
assertSameValue(IntentDetector::CREATE_SCHEDULE, $addBtn['intent'], 'Button: Tambah Jadwal intent');
assertSameValue(null, $addBtn['entities']['title'], 'Button: Tambah Jadwal prompts for title');

// 10. Real UPN Jatim KRS table format (8 courses)
$krsOcr = <<<TEXT
No Kode Mata Kuliah SKS Kelas Hari R.Kelas MulaiJam SampaiJam Kunci Prasyarat Setujui Hapus
1 IF261118 METODE NUMERIK 3 C081 Senin Twin Tower B, Lantai 7, RUANG KELAS 705 1300 1530 tp
2 UV21012 Kewirausahaan 3 G365 Senin Gedung Kuliah Bersama 1, Lantai 2, 2.5 0700 0930 tp
3 IF261117 BASIS DATA LANJUT 3 A081 Senin Twin Tower B, Lantai 7, RUANG KELAS 705 0935 1200 tp
4 IF261113 SISTEM OPERASI 3 F081 Selasa FIK-2, Lantai 1, 107 0935 1200 tp
5 UV21011 BELA NEGARA 3 G101 Selasa Gedung Kuliah Bersama 1, Lantai 2, 2.2 0700 0930 tp
6 IF261115 STATISTIK KOMPUTASI 3 C081 Rabu FIK-2, Lantai 1, 107 0935 1200 tp
7 IF261114 PEMROGRAMAN LANJUT 3 C081 Kamis FIK-1, Lantai 2, 203 0935 1200 tp
8 IF261116 STRUKTUR DATA 3 E081 Jumat FIK-1, Lantai 2, 201 0830 1100 tp
TEXT;

$krsParsed = $imgParser->parse($krsOcr, $ref);
assertSameValue(8, count($krsParsed), 'KRS Parser: extracts all 8 courses');
assertSameValue('METODE NUMERIK', $krsParsed[0]['title'], 'KRS row 1 title');
assertSameValue('13:00:00', $krsParsed[0]['start_time'], 'KRS row 1 start_time');
assertSameValue('15:30:00', $krsParsed[0]['end_time'], 'KRS row 1 end_time');
assertSameValue('Twin Tower B, Lantai 7, RUANG KELAS 705', $krsParsed[0]['location'], 'KRS row 1 room');
assertSameValue('STRUKTUR DATA', $krsParsed[7]['title'], 'KRS row 8 title');
assertSameValue('08:30:00', $krsParsed[7]['start_time'], 'KRS row 8 start_time');

// 11. Summary, Notes & ResponseFormatter
assertSameValue(IntentDetector::DAILY_SUMMARY, $nlp->analyze('📊 Ringkasan', $ref)['intent'], 'Button: Ringkasan');
assertSameValue(IntentDetector::MANAGE_NOTES, $nlp->analyze('📒 Catatan', $ref)['intent'], 'Button: Catatan');
assertSameValue(IntentDetector::MANAGE_NOTES, $nlp->analyze('Catatan: bawa laptop besok', $ref)['intent'], 'Note prefix');
assertSameValue('█████░░░░░ 50%', ResponseFormatter::progressBar(1, 2), 'Progress bar 50%');

// 13. FinanceParser, IcsSyncService & Daily/Monthly Recurrence
$fin = new FinanceParser();
$exp = $fin->parse('Keluar 25rb makan siang');
assertSameValue('expense', $exp['type'] ?? null, 'Finance expense type');
assertSameValue(25000, $exp['amount'] ?? null, 'Finance 25rb -> 25000');
assertSameValue('Makan siang', $exp['description'] ?? null, 'Finance description');

$inc = $fin->parse('Masuk 1.5jt proyek web');
assertSameValue('income', $inc['type'] ?? null, 'Finance income type');
assertSameValue(1500000, $inc['amount'] ?? null, 'Finance 1.5jt -> 1500000');

assertSameValue(IntentDetector::FINANCE, $nlp->analyze('Keluar 25rb makan siang', $ref)['intent'], 'Intent: FINANCE natural');
assertSameValue(IntentDetector::SYNC_ILMU, $nlp->analyze('/ilmu_sync', $ref)['intent'], 'Intent: SYNC_ILMU');

$ics = new IcsSyncService('Asia/Jakarta');
$icsSample = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:ilmu-123\r\nSUMMARY:Tugas 1 Statkom\r\nDTSTART:20261210T165900Z\r\nDTEND:20261210T165900Z\r\nEND:VEVENT\r\nEND:VCALENDAR";
$icsEvents = $ics->parseIcs($icsSample);
assertSameValue(1, count($icsEvents), 'ICS parser count');
assertSameValue('Tugas 1 Statkom', $icsEvents[0]['title'], 'ICS parser title');
assertSameValue('2026-12-10', $icsEvents[0]['event_date'], 'ICS UTC->WIB date');
assertSameValue('23:59:00', $icsEvents[0]['start_time'], 'ICS UTC->WIB time');

$daily = $nlp->analyze('Setiap hari minum vitamin jam 08:00', $ref);
assertSameValue('daily', $daily['entities']['recurrence_type'], 'Daily recurrence');
$monthly = $nlp->analyze('Setiap tanggal 1 bayar kos jam 09:00', $ref);
assertSameValue('monthly', $monthly['entities']['recurrence_type'], 'Monthly recurrence');

// 14. Group Admin commands
assertSameValue(IntentDetector::GROUP_ADMIN, $nlp->analyze('/kick', $ref)['intent'], 'Group: /kick');
assertSameValue(IntentDetector::GROUP_ADMIN, $nlp->analyze('/invite', $ref)['intent'], 'Group: /invite');
assertSameValue(IntentDetector::GROUP_ADMIN, $nlp->analyze('/admins', $ref)['intent'], 'Group: /admins');

// 15. 6-month semester class schedule cycle (Jan-Jun / Jul-Dec)
$janStart = new DateTimeImmutable('2026-01-05', new DateTimeZone('Asia/Jakarta'));
assertSameValue(26, \App\Service\SecretaryService::calculateSemesterOccurrences($janStart), 'Class semester Jan-Jun occurrences');
$julStart = new DateTimeImmutable('2026-07-06', new DateTimeZone('Asia/Jakarta'));
assertSameValue(26, \App\Service\SecretaryService::calculateSemesterOccurrences($julStart), 'Class semester Jul-Dec occurrences');

// 16. LINE Messaging API client (signature & HTML conversion)
$lineClient = new \App\Service\LineClient('dummy_token', 'my_channel_secret');
assertSameValue(true, $lineClient->isConfigured(), 'LINE client configured');
$rawLineBody = '{"events":[]}';
$validLineSig = base64_encode(hash_hmac('sha256', $rawLineBody, 'my_channel_secret', true));
assertSameValue(true, $lineClient->verifySignature($rawLineBody, $validLineSig), 'LINE valid signature');
assertSameValue(false, $lineClient->verifySignature($rawLineBody, 'bad_sig'), 'LINE invalid signature');
assertSameValue("Jadwal Besok\n• Rapat", \App\Service\LineClient::htmlToPlainText("<b>Jadwal Besok</b><br>• Rapat"), 'LINE HTML to plain text');

echo "\nTests completed: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
