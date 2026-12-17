import './app.css';
import * as Turbo from '@hotwired/turbo';
import { createToast } from './toast.js';
import { startRefresh } from './refresh.js';
import { prepare, validate } from './validate.js';
import { initChat } from './chat.js';
import { startNotifier } from './notify.js';

// Bilah progres bawaan Turbo menyuntik <style>, yang ditolak CSP. Dipakai milik sendiri.
Turbo.config.drive.progressBarDelay = 1e9;
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const number = new Intl.NumberFormat('id-ID');
const toast = createToast({ duration: 4000 });
const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

const bar = document.createElement('div');
bar.className = 'bar-load';
const loading = (on) => { document.documentElement.append(bar); bar.classList.toggle('run', on); };
document.addEventListener('turbo:visit', () => loading(true));
document.addEventListener('turbo:submit-start', () => loading(true));
document.addEventListener('turbo:submit-end', () => loading(false));
document.addEventListener('turbo:load', () => loading(false));
// Login Google ikut centang "Tetap masuk" di form yang sama.
document.addEventListener('change', (e) => {
  if (!e.target.matches?.('input[name="remember"]')) return;
  document.querySelectorAll('a.google[href^="/masuk/google"]').forEach((a) => { a.href = `/masuk/google?ingat=${e.target.checked ? 1 : 0}`; });
});

// Contoh kerja campaign: ketuk gambar untuk memperbesar, geser dengan tombol atau panah keyboard.
let exItems = [];
let exAt = 0;
const exShow = (i) => {
  const view = document.getElementById('ex-view');
  if (!view || !exItems.length) return;
  exAt = (i + exItems.length) % exItems.length;
  const item = exItems[exAt];
  const img = view.querySelector('img');
  img.src = item.dataset.ex;
  view.querySelector('figcaption').textContent = item.dataset.exCaption || '';
  const many = exItems.length > 1;
  view.querySelectorAll('.ex-nav, .ex-count').forEach((el) => { el.hidden = !many; });
  const count = view.querySelector('.ex-count');
  if (count) count.textContent = `${exAt + 1} / ${exItems.length}`;
  if (!view.open) view.showModal();
};
document.addEventListener('click', (e) => {
  const step = e.target.closest('[data-ex-step]');
  if (step) { exShow(exAt + Number(step.dataset.exStep)); return; }
  const item = e.target.closest('[data-ex]');
  if (!item) return;
  exItems = [...(item.closest('[data-ex-group]')?.querySelectorAll('[data-ex]') || [item])];
  exShow(exItems.indexOf(item));
});
document.addEventListener('keydown', (e) => {
  if (!document.getElementById('ex-view')?.open) return;
  if (e.key === 'ArrowRight') exShow(exAt + 1);
  if (e.key === 'ArrowLeft') exShow(exAt - 1);
});

// Halaman Utas: perbarui views satu utas langsung dari Threads, lalu muat ulang daftarnya.
document.addEventListener('click', async (e) => {
  const btn = e.target.closest('[data-post-refresh]');
  if (!btn || btn.disabled) return;
  const list = btn.closest('[data-post-list]');
  btn.disabled = true;
  btn.querySelector('.icon')?.classList.add('animate-spin');
  const label = btn.querySelector('span');
  if (label) label.textContent = 'Membaca...';
  const say = { ok: 'Views diperbarui.', wait: 'Baru saja diperbarui. Coba lagi sebentar lagi.', closed: 'Utas ini sudah tidak bisa diperbarui.', missing: 'Utas tidak ditemukan di Threads.', failed: 'Gagal membaca Threads. Coba lagi nanti.' };
  try {
    const res = await fetch(`/utas/${btn.dataset.postRefresh}/segarkan`, { method: 'POST', headers: { 'X-CSRF-Token': list?.dataset.csrf || '', Accept: 'application/json' }, credentials: 'same-origin' });
    const data = await res.json().catch(() => ({}));
    const result = data.result || 'failed';
    (result === 'ok' ? toast.success : toast.error)(say[result] || say.failed);
    if (window.Turbo) window.Turbo.visit(location.href, { action: 'replace' }); else location.reload();
  } catch {
    toast.error('Koneksi terputus. Coba lagi.');
    btn.disabled = false;
    btn.querySelector('.icon')?.classList.remove('animate-spin');
    if (label) label.textContent = 'Perbarui';
  }
});

// Halaman depan: elemen muncul saat digulir, angka menghitung naik.
const countUp = (el) => {
  const target = Number(el.dataset.count) || 0;
  const pre = el.dataset.prefix || '';
  const post = el.dataset.suffix || '';
  if (calm || !target) { el.textContent = pre + number.format(target) + post; return; }
  const start = performance.now();
  const step = (t) => {
    const k = Math.min(1, (t - start) / 1200);
    el.textContent = pre + number.format(Math.round(target * (1 - (1 - k) ** 3))) + post;
    if (k < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
};
// Ditampilkan berdasarkan posisi gulir, bukan IntersectionObserver: gulir cepat atau lompatan tautan
// bisa melewati elemen tanpa pernah terlihat, dan elemen itu akan tersembunyi selamanya.
let landingItems = [];
let landingTick = 0;
const landingReveal = () => {
  landingTick = 0;
  const limit = innerHeight - 40;
  landingItems = landingItems.filter((el) => {
    if (el.getBoundingClientRect().top > limit) return true;
    el.classList.add('in');
    el.querySelectorAll('[data-count]').forEach(countUp);
    return false;
  });
};
const landingQueue = () => { if (!landingTick) landingTick = requestAnimationFrame(landingReveal); };
addEventListener('scroll', landingQueue, { passive: true });
addEventListener('resize', landingQueue, { passive: true });
document.addEventListener('turbo:load', () => {
  landingItems = $$('.landing [data-anim]');
  if (!landingItems.length) return;
  document.body.classList.add('lp-js');
  if (calm) { landingItems.forEach((el) => el.classList.add('in')); $$('.landing [data-count]').forEach(countUp); landingItems = []; return; }
  landingItems.forEach((el, i) => el.style.setProperty('--d', String((i % 6) * 70) + 'ms'));
  landingQueue();
});

// Data manager: tombol hapus baru aktif setelah kata konfirmasi diketik persis.
const dmSync = (input) => {
  const go = input.form?.querySelector('[data-dm-go]');
  if (go) go.disabled = input.value.trim() !== input.dataset.dmWord;
};
document.addEventListener('input', (e) => { if (e.target.matches?.('[data-dm-word]')) dmSync(e.target); });
document.addEventListener('turbo:load', () => document.querySelectorAll('[data-dm-word]').forEach(dmSync));

// Halaman sebelumnya di situs ini, untuk tombol Kembali di live chat (Turbo tidak memperbarui document.referrer).
// Dicatat sesaat sebelum pindah, jadi sudah benar saat halaman baru dirender.
const rememberPage = () => {
  const now = location.pathname + location.search;
  if (/^\/(chat|masuk|daftar|keluar|lupa-password|reset)/.test(location.pathname)) return;
  try { sessionStorage.setItem('nav-prev', now); } catch { /* diblokir */ }
};
document.addEventListener('turbo:before-visit', rememberPage);
document.addEventListener('turbo:submit-start', rememberPage);
addEventListener('pagehide', rememberPage);

/* ---------- Tiap halaman ---------- */

const widths = () => $$('[data-width]').forEach((el) => { el.style.width = `${Math.min(100, Number(el.dataset.width) || 0)}%`; });

const gauges = () => $$('.gauge .fill').forEach((el) => {
  requestAnimationFrame(() => requestAnimationFrame(() => { el.style.strokeDashoffset = String(100 - Number(el.dataset.value)); }));
});

const calculator = () => {
  const views = $('#views');
  if (!views) return;
  const range = $('#views-range');
  const rate = Number(views.closest('[data-rate]').dataset.rate);
  const update = () => {
    const value = Math.min(10000000, Math.max(0, Math.floor(Number(views.value) || 0)));
    $('#fee').textContent = `Rp${number.format(Math.floor(value / 1000) * rate)}`;
    $('#meter').value = value % 1000;
    $('#next').textContent = `${number.format(1000 - (value % 1000))} views lagi untuk +Rp${number.format(rate)}`;
  };
  views.addEventListener('input', () => { range.value = views.value; update(); });
  range.addEventListener('input', () => { views.value = range.value; update(); });
  update();
};

let charts = [];
const drawCharts = async (still = false) => {
  charts.forEach((c) => c.destroy());
  charts = [];
  const nodes = $$('canvas[data-chart]');
  if (!nodes.length) return;
  const { draw } = await import('./charts.js');
  charts = nodes.filter((n) => n.isConnected).map((n) => draw(n, still));
};

const dates = async () => {
  const nodes = $$('input[type="datetime-local"]:not([readonly])');
  if (!nodes.length) return;
  const { default: flatpickr } = await import('flatpickr');
  const { Indonesian } = await import('flatpickr/dist/l10n/id.js');
  nodes.forEach((el) => {
    const value = el.value;
    el.type = 'text';
    flatpickr(el, { disableMobile: true, enableTime: true, time_24hr: true, dateFormat: 'Y-m-d\\TH:i', altInput: true, altFormat: 'j M Y, H:i', locale: Indonesian, defaultDate: value || null });
  });
};

const currentChip = () => $$('.chips [aria-current]').forEach((el) => { el.parentElement.scrollLeft = Math.max(0, el.offsetLeft - 24); });

// Pilihan bawaan diganti daftar yang bisa dicari.
const selects = async () => {
  const nodes = $$('select:not(.tomselected)');
  if (!nodes.length) return;
  const { default: TomSelect } = await import('tom-select/base');
  nodes.filter((el) => el.isConnected && !el.tomselect).forEach((el) => new TomSelect(el, {
    create: false,
    maxOptions: null,
    placeholder: el.options[0]?.value === '' ? el.options[0].text : undefined,
    hidePlaceholder: true,
    allowEmptyOption: !el.required,
    controlInput: el.options.length > 7 ? undefined : null,
    render: { no_results: () => '<div class="no-results">Tidak ada pilihan</div>' },
  }));
};

const files = () => $$('.file input').forEach((el) => {
  const label = el.parentElement.querySelector('[data-file]');
  const size = (n) => (n > 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.ceil(n / 1024)} KB`);
  el.onchange = () => {
    const [file] = el.files;
    label.textContent = file ? `${file.name} (${size(file.size)})` : label.dataset.file;
    el.parentElement.classList.toggle('filled', Boolean(file));
  };
  ['dragenter', 'dragover'].forEach((n) => el.addEventListener(n, () => el.parentElement.classList.add('over')));
  ['dragleave', 'drop'].forEach((n) => el.addEventListener(n, () => el.parentElement.classList.remove('over')));
});

const init = () => {
  loading(false);
  prepare();
  selects();
  files();
  const formError = $('#kirim .notice.bad, [data-form-error]');
  if (formError) { toast.error({ message: formError.textContent.trim().replace(/[<>&]/g, ''), duration: 6000 }); requestAnimationFrame(() => setTimeout(() => formError.scrollIntoView({ block: 'center' }), 60)); }
  const flash = $('[data-flash]');
  if (flash) { toast.success({ message: flash.textContent.replace(/[<>&]/g, '') }); flash.remove(); }
  // Kabar utas diumumkan sekali per sesi; kartunya tetap di halaman sampai ditutup.
  const news = $('[data-news]');
  if (news) {
    let fresh = true;
    try { fresh = sessionStorage.getItem('news') !== news.dataset.news; sessionStorage.setItem('news', news.dataset.news); } catch { /* penyimpanan diblokir */ }
    if (fresh && !flash) toast.success({ message: news.dataset.news, duration: 5000 });
  }
  widths();
  sliders();
  gauges();
  calculator();
  drawCharts();
  dates();
  currentChip();
  counters();
  editor();
  initChat(toast);
  startNotifier(toast);
  startRefresh(toast, () => { gauges(); drawCharts(true); });
};

// turbo:load tidak terjadi setelah formulir ditolak (422), jadi halaman disiapkan pada setiap turbo:render.
document.addEventListener('turbo:load', init, { once: true });
document.addEventListener('turbo:render', () => {
  if (!document.documentElement.hasAttribute('data-turbo-preview')) init();
});

// Turbo mengganti <body> setiap pindah halaman: wadah toast dipindah ke body baru supaya tetap terlihat.
document.addEventListener('turbo:before-render', (event) => {
  toast.mount(event.detail.newBody);
  keepScroll(event.detail.newBody);
});

// Posisi gulir sidebar dan laci menu dipertahankan saat pindah halaman dan saat dimuat ulang.
const scrollers = ['.sidebar', '#drawer'];
const remember = (s, el) => {
  // Elemen tersembunyi (laci tertutup, sidebar di HP) selalu terbaca 0: jangan timpa posisi terakhir.
  if (!el || !el.clientHeight) return;
  try { sessionStorage.setItem(`scroll${s}`, String(el.scrollTop)); } catch { /* penyimpanan diblokir */ }
};
const saveScroll = () => scrollers.forEach((s) => remember(s, $(s)));
// Disimpan setiap kali digulir: laci bisa sudah tertutup saat halaman berganti.
document.addEventListener('scroll', (event) => {
  const s = event.target instanceof Element && scrollers.find((sel) => event.target.matches(sel));
  if (s) remember(s, event.target);
}, { capture: true, passive: true });
const keepScroll = (root = document) => {
  scrollers.forEach((s) => {
    const el = $(s, root);
    if (!el) return;
    let top = null;
    try { top = sessionStorage.getItem(`scroll${s}`); } catch { /* penyimpanan diblokir */ }
    if (top !== null) el.scrollTop = Number(top);
    if (root === document && top === null) $('[aria-current="page"]', el)?.scrollIntoView({ block: 'nearest' });
  });
};
document.addEventListener('turbo:before-visit', saveScroll);
document.addEventListener('turbo:submit-start', saveScroll);
addEventListener('pagehide', saveScroll);
document.addEventListener('turbo:render', () => keepScroll());
document.addEventListener('turbo:load', () => keepScroll());

document.addEventListener('turbo:before-cache', () => {
  charts.forEach((c) => c.destroy());
  charts = [];
  $$('dialog[open]').forEach((d) => d.close());
  $$('.menu[open]').forEach((m) => { m.open = false; });
  $$('select').forEach((el) => el.tomselect?.destroy());
  $$('.busy').forEach(idle);
  toast.clear();
});

/* ---------- Interaksi ---------- */

const theme = (name) => {
  document.documentElement.dataset.theme = name;
  document.cookie = `trycuan_theme=${name};path=/;max-age=31536000;samesite=lax${location.protocol === 'https:' ? ';secure' : ''}`;
  drawCharts(true);
};

const copy = async (button) => {
  const source = document.getElementById(button.dataset.copy);
  let done = false;
  try {
    await navigator.clipboard.writeText(source.textContent);
    done = true;
  } catch {
    // Clipboard API tidak tersedia di HTTP biasa.
    getSelection().selectAllChildren(source);
    done = document.execCommand('copy');
  }
  if (done) toast.success('Tersalin.');
  else toast.error('Tidak bisa menyalin otomatis. Salin manual.');
};

document.addEventListener('click', (event) => {
  const el = event.target.closest('[data-reveal], [data-copy], [data-theme-toggle], [data-open], [data-close], [data-filter]');
  if (event.target instanceof HTMLDialogElement) event.target.close();
  if (!el) return;
  if (el.dataset.reveal) {
    const input = document.getElementById(el.dataset.reveal);
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    el.setAttribute('aria-pressed', String(show));
    el.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Lihat password');
  } else if (el.dataset.copy) copy(el);
  else if ('themeToggle' in el.dataset) theme(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
  else if (el.dataset.open) {
    // Tombol di dalam lembar yang membuka lembar lain menutup lembar asalnya dulu.
    if ('close' in el.dataset) el.closest('dialog')?.close();
    document.getElementById(el.dataset.open)?.showModal();
    if (el.dataset.open === 'drawer') keepScroll();
  }
  else if ('close' in el.dataset) el.closest('dialog').close();
  else if ('filter' in el.dataset) {
    const group = el.closest('[data-filter-group]');
    $$('[data-filter]', group).forEach((b) => b.setAttribute('aria-pressed', String(b === el)));
    smooth(() => applyFilter(group));
  }
});

// Perubahan kecil di halaman ikut dianimasikan bila browser mendukung.
const smooth = (change) => {
  if (calm || !document.startViewTransition) change();
  else document.startViewTransition(change);
};

const applyFilter = (group) => {
  const state = $('[data-filter][aria-pressed="true"]', group)?.dataset.filter || '';
  const text = ($('[data-filter-text]', group)?.value || '').toLowerCase().trim();
  let shown = 0;
  $$('[data-item]', group).forEach((item) => {
    // data-only: hanya tampil di tab miliknya sendiri, tidak ikut tab Semua (misalnya campaign arsip).
    const ok = (state ? item.dataset.item.split(' ').includes(state) : !item.dataset.only) && (!text || item.textContent.toLowerCase().includes(text));
    item.hidden = !ok;
    if (ok) shown += 1;
  });
  const none = $('[data-none]', group);
  if (none) none.hidden = shown > 0;
};

document.addEventListener('input', (event) => {
  if (event.target.matches('[data-filter-text]')) applyFilter(event.target.closest('[data-filter-group]'));
  if (event.target.matches('[data-pick], [data-pick-all]')) {
    const all = $('[data-pick-all]');
    const picks = $$('[data-pick]');
    if (event.target === all) picks.forEach((p) => { p.checked = all.checked; });
    const total = picks.filter((p) => p.checked).length;
    all.checked = total === picks.length;
    all.indeterminate = total > 0 && total < picks.length;
    const bulk = $('.bulk');
    bulk.classList.toggle('show', total > 0);
    $('[data-picked]', bulk).textContent = `${total} dipilih`;
  }
});

// Enter pada pilihan langsung menyaring.
document.addEventListener('change', (event) => { if (event.target.matches('[data-submit]')) event.target.form.requestSubmit(); });

/* Slider banner: geser sendiri tiap 5 detik, berhenti saat disentuh atau disorot. */
const sliders = () => $$('[data-slider]').forEach((box) => {
  if (box.dataset.ready) return;
  box.dataset.ready = '1';
  const track = $('[data-slides]', box);
  const dots = $$('[data-go]', box);
  const count = track.children.length;
  let index = 0;
  let pause = false;
  const go = (to) => { index = (to + count) % count; track.scrollTo({ left: index * track.clientWidth, behavior: calm ? 'auto' : 'smooth' }); };
  track.addEventListener('scroll', () => {
    index = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
    dots.forEach((d, i) => d.setAttribute('aria-selected', String(i === index)));
  }, { passive: true });
  box.addEventListener('click', (event) => {
    const dot = event.target.closest('[data-go]');
    const step = event.target.closest('[data-step]');
    if (dot) go(Number(dot.dataset.go));
    if (step) go(index + Number(step.dataset.step));
  });
  ['pointerenter', 'touchstart', 'focusin'].forEach((n) => box.addEventListener(n, () => { pause = true; }, { passive: true }));
  ['pointerleave', 'touchend', 'focusout'].forEach((n) => box.addEventListener(n, () => { pause = false; }, { passive: true }));
  if (count < 2 || calm) return;
  const timer = setInterval(() => {
    if (!box.isConnected) { clearInterval(timer); return; }
    if (!pause && !document.hidden) go(index + 1);
  }, 5000);
});

/* Insight langsung: potongan halaman diambil ulang tiap 15 detik selama tab terlihat. */
let liveTimer = 0;
const refreshLive = async () => {
  const box = $('#insight-live');
  if (!box || document.hidden) return;
  const status = $('[data-live-status]');
  try {
    const response = await fetch(box.dataset.live, { headers: { Accept: 'text/html' } });
    const html = await response.text();
    if (!response.ok || !html.includes('panel')) throw new Error();
    // Potongan dibuat server dengan semua isi sudah di-escape.
    box.innerHTML = html;
    widths();
    drawCharts(true);
    status?.classList.remove('off');
  } catch {
    status?.classList.add('off');
  }
};
document.addEventListener('turbo:load', () => {
  clearInterval(liveTimer);
  if ($('#insight-live')) liveTimer = setInterval(refreshLive, 15000);
});
document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshLive(); });

/* Tautan /saldo#tarik, #klaim, #rekening dari halaman lain langsung membuka lembarnya; lembar dengan error terbuka sendiri. */
document.addEventListener('turbo:load', () => {
  const sheet = { '#tarik': 'withdraw', '#klaim': 'claim', '#rekening': 'payout', '#metode': 'payout' }[location.hash];
  const target = document.querySelector('dialog[data-autopen]') || (sheet && document.getElementById(sheet));
  if (target && !target.open) target.showModal();
});

/* Lipat atau buka langkah yang sudah selesai (HP). */
document.addEventListener('click', (event) => {
  const more = event.target.closest('[data-steps-more]');
  if (!more) return;
  const open = more.previousElementSibling.classList.toggle('open');
  more.setAttribute('aria-expanded', String(open));
  $('[data-closed]', more).hidden = open;
  $('[data-opened]', more).hidden = !open;
});

/* Nominal cepat di form penarikan. */
document.addEventListener('click', (event) => {
  const quick = event.target.closest('[data-amount]');
  if (!quick) return;
  const input = quick.form.elements.namedItem('amount');
  input.value = Number(quick.dataset.amount).toLocaleString('id-ID');
  input.dispatchEvent(new Event('input', { bubbles: true }));
});

/* Menu akun, avatar, dan editor dokumen */
document.addEventListener('click', (event) => {
  $$('.menu[open]').forEach((m) => { if (!m.contains(event.target) || event.target.closest('.menu-panel a')) m.open = false; });
  const shuffle = event.target.closest('[data-shuffle]');
  if (shuffle) {
    const box = shuffle.closest('[data-avatars]');
    const seed = [...crypto.getRandomValues(new Uint8Array(8))].map((n) => n.toString(16).padStart(2, '0')).join('');
    $('[name="avatar_seed"]', box).value = seed;
    $$('label', box).forEach((l) => { $('img', l).src = `${box.dataset.url}${$('input', l).value}/svg?seed=${seed}`; });
  }
  const mark = event.target.closest('[data-mark], [data-insert]');
  if (mark) insert(mark);
  // Daftar isi menutup sendiri di layar kecil.
  const toc = event.target.closest('.docs-nav nav a');
  if (toc && innerWidth < 1024) toc.closest('details').open = false;
});
document.addEventListener('keydown', (event) => {
  if (event.key !== 'Escape') return;
  const open = $('.menu[open]');
  if (open) { open.open = false; $('summary', open).focus(); }
});
// CDN avatar gagal: huruf awal di bawahnya yang tampil.
document.addEventListener('error', (event) => { if (event.target.matches?.('.avatar img')) event.target.remove(); }, true);

const counters = () => $$('[data-count]').forEach((el) => {
  const out = document.createElement('span');
  out.className = 'counter';
  const paint = () => { out.textContent = `${[...el.value].length}/${el.maxLength}`; };
  el.closest('.field').querySelector('.counter')?.remove();
  $('label', el.closest('.field')).after(out);
  el.addEventListener('input', paint);
  paint();
});

let previewTimer;
const preview = async (box) => {
  const text = $('textarea', box);
  try {
    const response = await fetch(box.dataset.preview, { method: 'POST', headers: { 'X-CSRF-Token': $('input[name="_csrf"]', text.form).value }, body: new URLSearchParams({ body: text.value }) });
    // Server meng-escape semua isi sebelum membentuk HTML.
    if (response.ok) $('[data-preview-out]', box).innerHTML = await response.text() || '<p class="hint">Pratinjau muncul di sini.</p>';
  } catch { /* Pratinjau dicoba lagi saat mengetik. */ }
};
const editor = () => $$('[data-editor]').forEach((box) => {
  preview(box);
  $('textarea', box).addEventListener('input', () => { clearTimeout(previewTimer); previewTimer = setTimeout(() => preview(box), 350); });
});
const insert = (button) => {
  const text = $('[data-editor] textarea', button.form);
  const { selectionStart: from, selectionEnd: to } = text;
  const picked = text.value.slice(from, to);
  const lead = from > 0 && text.value[from - 1] !== '\n' ? '\n' : '';
  const kind = button.dataset.mark;
  let out = button.dataset.insert;
  if (kind === '**') out = `**${picked || 'teks tebal'}**`;
  else if (kind === '[]') out = `[${picked || 'teks link'}](https://)`;
  else if (kind === '```') out = `${lead}\`\`\`Contoh utas\n${picked || 'Tulis teks di sini'}\n\`\`\`\n`;
  else if (kind) out = lead + (picked || 'teks').split('\n').map((l) => kind + l).join('\n');
  text.setRangeText(out, from, to, 'end');
  text.focus();
  text.dispatchEvent(new Event('input', { bubbles: true }));
};

/* Konfirmasi, lalu cegah kirim ganda. */
const ask = (text, label) => new Promise((resolve) => {
  const dialog = document.createElement('dialog');
  dialog.className = 'modal';
  dialog.innerHTML = '<h2></h2><p class="text-soft"></p><div class="actions"><button class="btn outline" value="no">Batal</button><button class="btn primary" value="yes"></button></div>';
  $('h2', dialog).textContent = 'Konfirmasi';
  $('p', dialog).textContent = text;
  $('.primary', dialog).textContent = label;
  const settle = (yes) => { dialog.close(); dialog.remove(); resolve(yes); };
  dialog.addEventListener('click', (e) => { if (e.target.value) settle(e.target.value === 'yes'); });
  // Esc atau ketuk di luar.
  dialog.addEventListener('close', () => settle(false), { once: true });
  document.body.append(dialog);
  dialog.showModal();
});

const busy = (button, text) => {
  if (!button) return;
  const label = $('span', button) || button;
  button.dataset.label = label.textContent;
  button.style.minWidth = `${button.offsetWidth}px`;
  label.textContent = text || label.textContent;
  button.classList.add('busy');
  button.setAttribute('aria-busy', 'true');
};
function idle(button) {
  if (!button.classList.contains('busy')) return;
  ($('span', button) || button).textContent = button.dataset.label;
  button.classList.remove('busy');
  button.removeAttribute('aria-busy');
  button.style.minWidth = '';
}

document.addEventListener('submit', async (event) => {
  const form = event.target;
  const button = event.submitter;
  if (!validate(form, button)) {
    event.preventDefault();
    event.stopImmediatePropagation();
    return;
  }
  const text = button?.dataset.confirm || form.dataset.confirm;
  if (text && form.dataset.agreed !== '1') {
    event.preventDefault();
    event.stopImmediatePropagation();
    if (await ask(text, button?.textContent.trim() || 'Lanjut')) {
      form.dataset.agreed = '1';
      form.requestSubmit(button);
      delete form.dataset.agreed;
    }
    return;
  }
  if (form.method === 'post') busy(button || $('[type="submit"]', form), form.dataset.once);
}, true);
document.addEventListener('turbo:submit-end', (event) => {
  const response = event.detail.fetchResponse?.response;
  if (!response?.redirected) $$('.busy', event.target).forEach(idle);
  if (!response) toast.error('Koneksi terputus. Coba lagi.');
  else if (response.status >= 400 && response.status < 500) {
    // Setelah halaman baru tergambar.
    document.addEventListener('turbo:render', () => {
      // Turbo menggulir ke atas setelah render, jadi ditunggu satu bingkai.
      requestAnimationFrame(() => setTimeout(() => {
        const bad = $('[aria-invalid], .notice.bad');
        const text = bad && ($('.error', bad.closest('.field') || document)?.textContent || bad.textContent || '').trim();
        if (text && !$('.auth')) toast.error({ message: text.replace(/[<>&]/g, ''), duration: 6000 });
        bad?.scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' });
        if (bad?.matches('input')) bad.focus({ preventScroll: true });
        else $('.auth input[type="password"]')?.focus({ preventScroll: true });
      }, 60));
    }, { once: true });
  }
});

// Formulir yang lama terbuka memakai token yang mungkin sudah berganti.
let shown = Date.now();
document.addEventListener('visibilitychange', async () => {
  if (document.hidden || Date.now() - shown < 900000 || !$('input[name="_csrf"]')) return;
  shown = Date.now();
  try {
    const page = new DOMParser().parseFromString(await (await fetch(location.href)).text(), 'text/html');
    const token = $('input[name="_csrf"]', page)?.value;
    if (token) $$('input[name="_csrf"]').forEach((el) => { el.value = token; });
  } catch { /* Dicoba lagi nanti. */ }
});

/* ---------- Pencarian cepat admin ---------- */

const pages = () => $$('.sidebar .side-nav a').map((a) => ({ group: 'Halaman', label: $('span', a).textContent, note: 'Halaman', url: a.getAttribute('href') }));
let timer;
let turn = 0;

const list = (rows) => {
  const box = $('#palette-list');
  box.replaceChildren(...rows.map((r, i) => {
    const li = document.createElement('li');
    const a = document.createElement('a');
    const note = document.createElement('span');
    a.href = r.url;
    a.textContent = r.label;
    note.textContent = r.note === r.group ? r.group : `${r.group}: ${r.note}`;
    a.append(note);
    if (i === 0) a.setAttribute('aria-selected', 'true');
    li.append(a);
    return li;
  }));
  $('#palette-none').hidden = rows.length > 0;
};

const find = async (text) => {
  const mine = ++turn;
  const q = text.trim().toLowerCase();
  const local = pages().filter((p) => p.label.toLowerCase().includes(q));
  list(local);
  if (q.length < 2) return;
  try {
    const response = await fetch(`/admin/cari?q=${encodeURIComponent(text.trim())}`, { headers: { Accept: 'application/json' } });
    if (!(response.headers.get('Content-Type') || '').includes('json')) return;
    const rows = await response.json();
    if (mine === turn) list([...local, ...rows]);
  } catch { /* Daftar halaman tetap tampil. */ }
};

document.addEventListener('input', (event) => {
  if (event.target.id !== 'palette-input') return;
  clearTimeout(timer);
  timer = setTimeout(() => find(event.target.value), 160);
});
document.addEventListener('keydown', (event) => {
  const palette = document.getElementById('palette');
  if (!palette) return;
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
    event.preventDefault();
    if (!palette.open) palette.showModal();
  }
  if (!palette.open || event.target.id !== 'palette-input') return;
  const links = $$('#palette-list a');
  const at = links.findIndex((a) => a.getAttribute('aria-selected') === 'true');
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault();
    if (!links.length) return;
    const next = (at + (event.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
    links.forEach((a, i) => a.toggleAttribute('aria-selected', false) || (i === next && a.setAttribute('aria-selected', 'true')));
    links[next].scrollIntoView({ block: 'nearest' });
  }
  if (event.key === 'Enter' && links[at]) { event.preventDefault(); palette.close(); Turbo.visit(links[at].getAttribute('href')); }
});
document.addEventListener('click', (event) => {
  if (event.target.closest('[data-open="palette"]')) find($('#palette-input').value);
  if (event.target.closest('#palette-list a')) document.getElementById('palette').close();
  if (event.target.closest('.drawer a')) event.target.closest('dialog').close();
});
document.addEventListener('focusin', (event) => { if (event.target.id === 'palette-input' && !$('#palette-list a')) find(''); });

/* ---------- Tutorial: geser satu langkah ---------- */
const tutorial = () => {
  const root = $('[data-tut]');
  if (!root || root.dataset.ready) return;
  root.dataset.ready = '1';
  const track = $('.tut-track', root);
  const slides = $$('.tut-slide', root);
  const count = $('[data-tut-count]', root);
  const fill = $('[data-tut-fill]', root);
  const prev = $('[data-tut-prev]', root);
  const next = $('[data-tut-next]', root);
  const done = $('[data-tut-done]', root);
  let current = -1;
  // Tujuan geser dicatat sendiri: ketukan cepat saat animasi masih berjalan tetap terhitung.
  let target = 0;
  const go = (i) => {
    target = Math.max(0, Math.min(slides.length - 1, i));
    track.scrollTo({ left: target * track.clientWidth });
  };
  const paint = () => {
    const i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
    if (i === current) return;
    current = i;
    count.textContent = `${i + 1} / ${slides.length}`;
    fill.style.width = `${((i + 1) / slides.length) * 100}%`;
    prev.disabled = i === 0;
    const last = i === slides.length - 1;
    next.hidden = last;
    done.hidden = !last;
    const part = slides[i].dataset.tutPart;
    $$('[data-tut-go]', root).forEach((chip) => {
      const on = chip.dataset.tutPart === part;
      chip.setAttribute('aria-pressed', on ? 'true' : 'false');
      if (on) chip.parentElement.scrollTo({ left: chip.offsetLeft - 12, behavior: 'smooth' });
    });
  };
  let raf = 0;
  // Setelah geseran berhenti (termasuk digeser jari), tujuan disamakan dengan posisi akhir.
  let settle = 0;
  const sync = () => { target = Math.round(track.scrollLeft / Math.max(1, track.clientWidth)); };
  track.addEventListener('scroll', () => {
    cancelAnimationFrame(raf);
    raf = requestAnimationFrame(paint);
    clearTimeout(settle);
    settle = setTimeout(sync, 180);
  }, { passive: true });
  prev.addEventListener('click', () => go(target - 1));
  next.addEventListener('click', () => go(target + 1));
  $$('[data-tut-go]', root).forEach((chip) => chip.addEventListener('click', () => go(Number(chip.dataset.tutGo))));
  track.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowRight') { event.preventDefault(); go(target + 1); }
    if (event.key === 'ArrowLeft') { event.preventDefault(); go(target - 1); }
  });
  paint();
};
document.addEventListener('turbo:load', tutorial);
document.addEventListener('turbo:render', tutorial);

/* Penarikan admin: /admin/penarikan/{id}#ubah langsung membuka form ubah; satu popover aksi cepat terbuka per kartu. */
document.addEventListener('turbo:load', () => {
  if (location.hash !== '#ubah') return;
  const edit = document.querySelector('details.wd-edit');
  if (!edit) return;
  edit.open = true;
  edit.scrollIntoView({ block: 'start' });
});
document.addEventListener('toggle', (event) => {
  const pop = event.target;
  if (!(pop instanceof HTMLDetailsElement) || !pop.matches('.wd-pop') || !pop.open) return;
  pop.closest('.wd-quick')?.querySelectorAll('.wd-pop[open]').forEach((other) => { if (other !== pop) other.open = false; });
  pop.querySelector('input[name="alasan"]')?.focus();
}, true);
