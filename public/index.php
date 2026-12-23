<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;

session_start();

$container = new Container();
$config = $container->config();
$expectedKey = (string) ($config['app']['setup_secret_key'] ?? '');
$isAuthed = !empty($_SESSION['fernova_web_authed']) && $_SESSION['fernova_web_authed'] === true;

if (!$isAuthed && $expectedKey === '') {
    $_SESSION['fernova_web_authed'] = true;
    $isAuthed = true;
}
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Fernova Calendar — Pengatur Tugas &amp; Jadwal</title>
<style>
  :root {
    --bg: #0f172a;
    --surface: #1e293b;
    --surface-2: #273449;
    --border: #334155;
    --text: #f1f5f9;
    --muted: #94a3b8;
    --primary: #3b82f6;
    --primary-hover: #2563eb;
    --task: #f59e0b;
    --class: #818cf8;
    --schedule: #10b981;
    --reminder: #ec4899;
    --danger: #ef4444;
    --radius: 14px;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    background: var(--bg);
    color: var(--text);
    min-height: 100vh;
    line-height: 1.5;
  }
  .hidden { display: none !important; }

  /* Login View */
  .login-wrap {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: radial-gradient(circle at top right, #1e3a8a33, transparent 55%), var(--bg);
  }
  .login-card {
    width: 100%;
    max-width: 400px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 20px;
    padding: 32px;
    box-shadow: 0 24px 60px rgba(0, 0, 0, .45);
  }
  .login-card h1 { font-size: 1.4rem; margin-bottom: 6px; }
  .login-card p { color: var(--muted); font-size: .9rem; margin-bottom: 20px; }

  /* App Layout */
  .app { max-width: 1440px; margin: 0 auto; padding: 20px; }
  .topbar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 14px 20px;
    margin-bottom: 18px;
  }
  .brand { display: flex; align-items: center; gap: 12px; }
  .brand-badge {
    width: 40px; height: 40px; border-radius: 12px;
    background: linear-gradient(135deg, #3b82f6, #6366f1);
    display: grid; place-items: center; font-size: 1.25rem;
  }
  .brand h1 { font-size: 1.15rem; font-weight: 700; }
  .brand small { color: var(--muted); font-size: .8rem; display: block; }
  .toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }

  .btn {
    border: 1px solid var(--border);
    background: var(--surface-2);
    color: var(--text);
    padding: 8px 14px;
    border-radius: 10px;
    cursor: pointer;
    font-size: .875rem;
    font-weight: 500;
    transition: .15s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }
  .btn:hover { background: #334155; }
  .btn-primary { background: var(--primary); border-color: var(--primary); color: #fff; }
  .btn-primary:hover { background: var(--primary-hover); }
  .btn-danger { background: rgba(239, 68, 68, .15); border-color: rgba(239, 68, 68, .4); color: #fca5a5; }
  .btn-danger:hover { background: rgba(239, 68, 68, .28); }
  .btn-success { background: rgba(16, 185, 129, .15); border-color: rgba(16, 185, 129, .4); color: #6ee7b7; }

  /* Stats & Filters */
  .stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 18px;
  }
  .stat-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 14px 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }
  .stat-card span { color: var(--muted); font-size: .82rem; }
  .stat-card strong { font-size: 1.5rem; display: block; margin-top: 2px; }
  .stat-icon { font-size: 1.6rem; opacity: .85; }

  .main-grid {
    display: grid;
    grid-template-columns: 1fr 330px;
    gap: 18px;
    align-items: start;
  }

  /* Calendar Card */
  .cal-card, .side-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    overflow: hidden;
  }
  .cal-header {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    justify-content: space-between;
    padding: 16px 20px;
    border-bottom: 1px solid var(--border);
  }
  .cal-nav { display: flex; align-items: center; gap: 8px; }
  .cal-title { font-size: 1.15rem; font-weight: 700; min-width: 175px; text-align: center; }

  .filter-pills { display: flex; flex-wrap: wrap; gap: 6px; }
  .pill {
    padding: 5px 11px; border-radius: 999px; font-size: .78rem; font-weight: 600;
    border: 1px solid var(--border); background: var(--surface-2); color: var(--muted); cursor: pointer;
  }
  .pill.active { background: var(--primary); border-color: var(--primary); color: #fff; }

  .weekdays {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    background: var(--surface-2);
    border-bottom: 1px solid var(--border);
  }
  .weekdays div {
    text-align: center; padding: 10px 4px; font-size: .78rem; font-weight: 600;
    color: var(--muted); text-transform: uppercase; letter-spacing: .04em;
  }
  .cal-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
  }
  .day-cell {
    min-height: 118px;
    border-right: 1px solid var(--border);
    border-bottom: 1px solid var(--border);
    padding: 8px;
    display: flex;
    flex-direction: column;
    gap: 4px;
    cursor: pointer;
    transition: background .12s ease;
  }
  .day-cell:nth-child(7n) { border-right: none; }
  .day-cell:hover { background: rgba(59, 130, 246, .06); }
  .day-cell.other-month { opacity: .38; }
  .day-cell.is-today { background: rgba(59, 130, 246, .12); }
  .day-num {
    font-size: .82rem; font-weight: 600; color: var(--muted);
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 2px;
  }
  .day-cell.is-today .day-num span {
    background: var(--primary); color: #fff; width: 24px; height: 24px;
    border-radius: 999px; display: inline-grid; place-items: center;
  }

  .chip {
    font-size: .74rem;
    padding: 4px 7px;
    border-radius: 6px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    font-weight: 500;
    border-left: 3px solid transparent;
    cursor: pointer;
  }
  .chip-task { background: rgba(245, 158, 11, .16); border-left-color: var(--task); color: #fde68a; }
  .chip-class { background: rgba(129, 140, 248, .18); border-left-color: var(--class); color: #c7d2fe; }
  .chip-schedule { background: rgba(16, 185, 129, .16); border-left-color: var(--schedule); color: #a7f3d0; }
  .chip-reminder { background: rgba(236, 72, 153, .16); border-left-color: var(--reminder); color: #fbcfe8; }
  .chip.is-done { opacity: .52; text-decoration: line-through; }

  /* Sidebar Upcoming Tasks */
  .side-header {
    padding: 16px 18px;
    border-bottom: 1px solid var(--border);
    display: flex; justify-content: space-between; align-items: center;
  }
  .side-header h2 { font-size: 1rem; font-weight: 700; }
  .task-list { padding: 12px; display: flex; flex-direction: column; gap: 8px; max-height: 680px; overflow-y: auto; }
  .task-item {
    background: var(--surface-2);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 10px 12px;
    display: flex;
    gap: 10px;
    align-items: flex-start;
  }
  .task-check {
    width: 18px; height: 18px; margin-top: 3px; accent-color: var(--schedule); cursor: pointer;
  }
  .task-meta { flex: 1; min-width: 0; cursor: pointer; }
  .task-meta strong { font-size: .87rem; display: block; word-break: break-word; }
  .task-meta small { color: var(--muted); font-size: .77rem; display: block; margin-top: 2px; }

  /* Modal */
  .modal-backdrop {
    position: fixed; inset: 0; background: rgba(0, 0, 0, .65);
    display: grid; place-items: center; padding: 16px; z-index: 50;
  }
  .modal {
    width: 100%; max-width: 480px; background: var(--surface);
    border: 1px solid var(--border); border-radius: 18px; padding: 24px;
    box-shadow: 0 24px 60px rgba(0, 0, 0, .6);
  }
  .modal h3 { font-size: 1.15rem; margin-bottom: 16px; }
  .form-group { margin-bottom: 12px; }
  .form-group label { display: block; font-size: .82rem; color: var(--muted); margin-bottom: 5px; }
  .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
  input, select, textarea {
    width: 100%; background: var(--bg); color: var(--text);
    border: 1px solid var(--border); border-radius: 10px; padding: 9px 12px;
    font-size: .9rem; font-family: inherit;
  }
  input:focus, select:focus, textarea:focus { outline: none; border-color: var(--primary); }
  .modal-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; flex-wrap: wrap; }
  .error-msg { color: #fca5a5; font-size: .85rem; margin-top: 8px; }

  @media (max-width: 1024px) {
    .main-grid { grid-template-columns: 1fr; }
    .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @media (max-width: 640px) {
    .day-cell { min-height: 84px; padding: 4px; }
    .chip { font-size: .68rem; padding: 2px 4px; }
  }
</style>
</head>
<body>

<div id="loginView" class="login-wrap <?= $isAuthed ? 'hidden' : '' ?>">
  <form id="loginForm" class="login-card">
    <h1>📅 Fernova Calendar</h1>
    <p>Masukkan kunci akses (`APP_SETUP_KEY`) untuk membuka daftar tugas &amp; kalender Anda.</p>
    <div class="form-group">
      <label for="accessKey">Kunci Akses</label>
      <input type="password" id="accessKey" required placeholder="Masukkan kunci akses...">
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%; justify-content:center;">Masuk ke Kalender</button>
    <div id="loginError" class="error-msg hidden"></div>
  </form>
</div>

<div id="appView" class="app <?= $isAuthed ? '' : 'hidden' ?>">
  <header class="topbar">
    <div class="brand">
      <div class="brand-badge">📅</div>
      <div>
        <h1>Fernova Task &amp; Calendar</h1>
        <small id="syncBadges">Memuat status sinkronisasi...</small>
      </div>
    </div>
    <div class="toolbar">
      <button class="btn btn-primary" id="btnAdd">+ Tambah Tugas / Jadwal</button>
      <button class="btn" id="btnRefresh">🔄 Refresh</button>
      <?php if ($expectedKey !== ''): ?>
      <button class="btn" id="btnLogout">Keluar</button>
      <?php endif; ?>
    </div>
  </header>

  <section class="stats-grid">
    <div class="stat-card"><div><span>Tugas Aktif</span><strong id="statActive">0</strong></div><div class="stat-icon">📝</div></div>
    <div class="stat-card"><div><span>Tugas Selesai</span><strong id="statDone">0</strong></div><div class="stat-icon">✅</div></div>
    <div class="stat-card"><div><span>Agenda Hari Ini</span><strong id="statToday">0</strong></div><div class="stat-icon">📌</div></div>
    <div class="stat-card"><div><span>Kuliah Minggu Ini</span><strong id="statClasses">0</strong></div><div class="stat-icon">🎓</div></div>
  </section>

  <div class="main-grid">
    <div class="cal-card">
      <div class="cal-header">
        <div class="cal-nav">
          <button class="btn" id="prevMonth">◀</button>
          <button class="btn" id="todayBtn">Hari Ini</button>
          <button class="btn" id="nextMonth">▶</button>
          <div class="cal-title" id="monthLabel">Desember 2026</div>
        </div>
        <div class="filter-pills" id="filterPills">
          <button class="pill active" data-cat="all">Semua</button>
          <button class="pill" data-cat="task">📝 Tugas</button>
          <button class="pill" data-cat="class">🎓 Kuliah</button>
          <button class="pill" data-cat="schedule">📅 Jadwal</button>
          <button class="pill" data-cat="reminder">⏰ Pengingat</button>
        </div>
      </div>
      <div class="weekdays">
        <div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div><div>Min</div>
      </div>
      <div class="cal-grid" id="calGrid"></div>
    </div>

    <aside class="side-card">
      <div class="side-header">
        <h2>📝 Deadline Tugas Aktif</h2>
        <span id="upcomingCount" class="pill">0</span>
      </div>
      <div class="task-list" id="upcomingList"></div>
    </aside>
  </div>
</div>

<!-- Add / Edit Modal -->
<div id="eventModal" class="modal-backdrop hidden">
  <div class="modal">
    <h3 id="modalTitle">Tambah Tugas / Jadwal</h3>
    <form id="eventForm">
      <input type="hidden" id="evId">
      <div class="form-group">
        <label for="evTitle">Judul</label>
        <input type="text" id="evTitle" required placeholder="Contoh: Tugas Basis Data Lanjut">
      </div>
      <div class="form-row">
        <div class="form-group">
          <label for="evCategory">Kategori</label>
          <select id="evCategory">
            <option value="task">📝 Tugas</option>
            <option value="schedule">📅 Jadwal</option>
            <option value="class">🎓 Kuliah</option>
            <option value="reminder">⏰ Pengingat</option>
          </select>
        </div>
        <div class="form-group">
          <label for="evDate">Tanggal</label>
          <input type="date" id="evDate" required>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label for="evStart">Jam Mulai / Deadline</label>
          <input type="time" id="evStart" value="23:59">
        </div>
        <div class="form-group">
          <label for="evEnd">Jam Selesai</label>
          <input type="time" id="evEnd" value="23:59">
        </div>
      </div>
      <div class="form-group">
        <label for="evLocation">Lokasi / Sumber</label>
        <input type="text" id="evLocation" placeholder="Contoh: ILMU2 UPN Jatim / Ruang 201">
      </div>
      <div class="form-group">
        <label for="evDesc">Catatan / Link</label>
        <textarea id="evDesc" rows="3" placeholder="Keterangan tambahan..."></textarea>
      </div>
      <div id="modalError" class="error-msg hidden"></div>
      <div class="modal-actions">
        <button type="button" class="btn btn-success hidden" id="btnToggleDone">✅ Tandai Selesai</button>
        <button type="button" class="btn btn-danger hidden" id="btnDelete">🗑️ Hapus</button>
        <button type="button" class="btn" id="btnCancel">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<script>
const MONTHS = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
let current = new Date();
let activeCat = 'all';
let cachedEvents = [];
let todayStr = '';

const $ = (id) => document.getElementById(id);

async function api(action, method = 'GET', body = null, query = '') {
  const url = `api-tasks.php?action=${encodeURIComponent(action)}${query ? '&' + query : ''}`;
  const opts = { method, headers: { 'Content-Type': 'application/json' } };
  if (body) opts.body = JSON.stringify(body);
  const res = await fetch(url, opts);
  const data = await res.json();
  if (res.status === 401) {
    $('appView').classList.add('hidden');
    $('loginView').classList.remove('hidden');
    throw new Error(data.error || 'Unauthorized');
  }
  if (!res.ok || !data.ok) throw new Error(data.error || 'Gagal memproses permintaan');
  return data;
}

$('loginForm')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  $('loginError').classList.add('hidden');
  try {
    await api('login', 'POST', { key: $('accessKey').value });
    $('loginView').classList.add('hidden');
    $('appView').classList.remove('hidden');
    loadCalendar();
  } catch (err) {
    $('loginError').textContent = err.message;
    $('loginError').classList.remove('hidden');
  }
});

$('btnLogout')?.addEventListener('click', async () => {
  await api('logout', 'POST');
  location.reload();
});

function pad(n) { return String(n).padStart(2, '0'); }
function fmtDate(d) { return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; }

async function loadCalendar() {
  const y = current.getFullYear();
  const m = current.getMonth();
  $('monthLabel').textContent = `${MONTHS[m]} ${y}`;

  const first = new Date(y, m, 1);
  const startOffset = (first.getDay() + 6) % 7; // Monday = 0
  const gridStart = new Date(y, m, 1 - startOffset);
  const gridEnd = new Date(gridStart);
  gridEnd.setDate(gridStart.getDate() + 41);

  const data = await api('list', 'GET', null, `start=${fmtDate(gridStart)}&end=${fmtDate(gridEnd)}`);
  todayStr = data.today;
  cachedEvents = data.events || [];

  $('statActive').textContent = data.stats.active_tasks;
  $('statDone').textContent = data.stats.completed_tasks;
  $('statToday').textContent = data.stats.today_count;
  $('statClasses').textContent = data.stats.week_classes;
  $('syncBadges').textContent = `${data.user.name} • Google Calendar: ${data.user.google_connected ? 'Terhubung ✅' : 'Belum'} • ILMU2: ${data.user.ilmu_connected ? 'Live (1 mnt) ✅' : 'Belum'}`;

  renderGrid(gridStart, m);
  renderUpcoming(data.upcoming_tasks || []);
}

function renderGrid(gridStart, activeMonth) {
  const grid = $('calGrid');
  grid.innerHTML = '';

  const byDate = {};
  for (const ev of cachedEvents) {
    if (activeCat !== 'all' && ev.category !== activeCat) continue;
    (byDate[ev.event_date] ||= []).push(ev);
  }

  for (let i = 0; i < 42; i++) {
    const d = new Date(gridStart);
    d.setDate(gridStart.getDate() + i);
    const ds = fmtDate(d);

    const cell = document.createElement('div');
    cell.className = 'day-cell' + (d.getMonth() !== activeMonth ? ' other-month' : '') + (ds === todayStr ? ' is-today' : '');
    cell.onclick = (e) => {
      if (e.target === cell || e.target.closest('.day-num')) openModal(null, ds);
    };

    const num = document.createElement('div');
    num.className = 'day-num';
    num.innerHTML = `<span>${d.getDate()}</span>`;
    cell.appendChild(num);

    for (const ev of (byDate[ds] || [])) {
      const chip = document.createElement('div');
      chip.className = `chip chip-${ev.category}` + (ev.status === 'completed' ? ' is-done' : '');
      const time = (ev.start_time || '').slice(0, 5);
      chip.textContent = `${time ? time + ' ' : ''}${ev.title}`;
      chip.title = `${ev.title} (${time})`;
      chip.onclick = (e) => { e.stopPropagation(); openModal(ev); };
      cell.appendChild(chip);
    }
    grid.appendChild(cell);
  }
}

function renderUpcoming(tasks) {
  $('upcomingCount').textContent = tasks.length;
  const list = $('upcomingList');
  list.innerHTML = '';
  if (!tasks.length) {
    list.innerHTML = '<p style="color:var(--muted);font-size:.86rem;padding:8px;">Tidak ada tugas aktif mendatang 🎉</p>';
    return;
  }
  for (const t of tasks) {
    const row = document.createElement('div');
    row.className = 'task-item';

    const cb = document.createElement('input');
    cb.type = 'checkbox';
    cb.className = 'task-check';
    cb.checked = t.status === 'completed';
    cb.onchange = async () => {
      await api('toggle_complete', 'POST', { id: t.id });
      loadCalendar();
    };

    const meta = document.createElement('div');
    meta.className = 'task-meta';
    meta.innerHTML = `<strong>${escapeHtml(t.title)}</strong><small>📅 ${t.event_date} • ⏰ ${(t.start_time || '').slice(0, 5)} WIB</small>`;
    meta.onclick = () => openModal(t);

    row.append(cb, meta);
    list.appendChild(row);
  }
}

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function openModal(ev = null, dateStr = null) {
  $('modalError').classList.add('hidden');
  if (ev) {
    $('modalTitle').textContent = 'Detail / Edit Tugas & Jadwal';
    $('evId').value = ev.id;
    $('evTitle').value = ev.title || '';
    $('evCategory').value = ev.category || 'task';
    $('evDate').value = ev.event_date || todayStr;
    $('evStart').value = (ev.start_time || '23:59').slice(0, 5);
    $('evEnd').value = (ev.end_time || '23:59').slice(0, 5);
    $('evLocation').value = ev.location || '';
    $('evDesc').value = ev.description || '';
    $('btnDelete').classList.remove('hidden');
    $('btnToggleDone').classList.remove('hidden');
    $('btnToggleDone').textContent = ev.status === 'completed' ? '↩️ Aktifkan Lagi' : '✅ Tandai Selesai';
  } else {
    $('modalTitle').textContent = 'Tambah Tugas / Jadwal Baru';
    $('evId').value = '';
    $('evTitle').value = '';
    $('evCategory').value = 'task';
    $('evDate').value = dateStr || todayStr || fmtDate(new Date());
    $('evStart').value = '23:59';
    $('evEnd').value = '23:59';
    $('evLocation').value = '';
    $('evDesc').value = '';
    $('btnDelete').classList.add('hidden');
    $('btnToggleDone').classList.add('hidden');
  }
  $('eventModal').classList.remove('hidden');
}

$('btnCancel').onclick = () => $('eventModal').classList.add('hidden');
$('btnAdd').onclick = () => openModal(null, todayStr || fmtDate(new Date()));
$('btnRefresh').onclick = () => loadCalendar();
$('prevMonth').onclick = () => { current.setMonth(current.getMonth() - 1); loadCalendar(); };
$('nextMonth').onclick = () => { current.setMonth(current.getMonth() + 1); loadCalendar(); };
$('todayBtn').onclick = () => { current = new Date(); loadCalendar(); };

$('filterPills').querySelectorAll('.pill').forEach((p) => {
  p.onclick = () => {
    $('filterPills').querySelectorAll('.pill').forEach((x) => x.classList.remove('active'));
    p.classList.add('active');
    activeCat = p.dataset.cat;
    renderGrid(new Date(current.getFullYear(), current.getMonth(), 1 - ((new Date(current.getFullYear(), current.getMonth(), 1).getDay() + 6) % 7)), current.getMonth());
  };
});

$('eventForm').onsubmit = async (e) => {
  e.preventDefault();
  $('modalError').classList.add('hidden');
  const id = $('evId').value;
  const payload = {
    id: id ? Number(id) : undefined,
    title: $('evTitle').value,
    category: $('evCategory').value,
    event_date: $('evDate').value,
    start_time: $('evStart').value,
    end_time: $('evEnd').value,
    location: $('evLocation').value,
    description: $('evDesc').value,
  };
  try {
    await api(id ? 'update' : 'create', 'POST', payload);
    $('eventModal').classList.add('hidden');
    loadCalendar();
  } catch (err) {
    $('modalError').textContent = err.message;
    $('modalError').classList.remove('hidden');
  }
};

$('btnToggleDone').onclick = async () => {
  const id = Number($('evId').value);
  if (!id) return;
  await api('toggle_complete', 'POST', { id });
  $('eventModal').classList.add('hidden');
  loadCalendar();
};

$('btnDelete').onclick = async () => {
  const id = Number($('evId').value);
  if (!id || !confirm('Hapus tugas/jadwal ini?')) return;
  await api('delete', 'POST', { id });
  $('eventModal').classList.add('hidden');
  loadCalendar();
};

if (!$('appView').classList.contains('hidden')) {
  loadCalendar();
}
</script>
</body>
</html>
