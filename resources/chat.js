import { ding } from './notify.js';

/* ---------- Live chat: dipakai halaman freelancer (data-chat="user") dan admin (data-chat="admin") ---------- */

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

/** Teks aman lebih dulu, baru format sederhana. Tautan hanya http(s). */
const format = (text) => {
  let s = esc(text);
  s = s.replace(/```([\s\S]+?)```/g, '<pre>$1</pre>');
  s = s.replace(/`([^`\n]+)`/g, '<code>$1</code>');
  s = s.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
  s = s.replace(/(^|[\s(])\*([^*\n]+)\*(?=[\s).,!?]|$)/g, '$1<em>$2</em>');
  s = s.replace(/^#{1,3}\s+(.+)$/gm, '<strong>$1</strong>');
  s = s.replace(/^\s*[-*•]\s+(.+)$/gm, '<span class="li">$1</span>');
  s = s.replace(/^\s*(\d+)\.\s+(.+)$/gm, '<span class="li n" data-n="$1.">$2</span>');
  s = s.replace(/\bhttps?:\/\/[^\s<]+[^\s<.,!?)]/g, (url) => `<a href="${url}" target="_blank" rel="noopener noreferrer nofollow">${url}</a>`);
  return s.replace(/\n/g, '<br>').replace(/(<\/span>)<br>/g, '$1');
};

export function initChat(toast) {
  const root = document.querySelector('[data-chat]');
  if (!root || root.dataset.ready) return;
  root.dataset.ready = '1';
  const $ = (s) => root.querySelector(s);
  const role = root.dataset.chat;
  const base = root.dataset.base;
  const data = JSON.parse($('[data-chat-data]').textContent);
  const log = $('[data-chat-log]');
  const input = $('[data-chat-input]');
  const fileInput = $('[data-chat-file]');
  const chip = $('[data-chat-chip]');
  const seen = new Set();
  let session = data.session;
  let mode = data.mode;
  let last = 0;
  let pollTimer = 0;
  let queueTimer = 0;
  let busy = false;

  const request = async (path, body = null) => {
    const options = { headers: { 'X-CSRF-Token': root.dataset.csrf, Accept: 'application/json' }, credentials: 'same-origin' };
    if (body) {
      options.method = 'POST';
      if (!(body instanceof FormData)) { const fd = new FormData(); Object.entries(body).forEach(([k, v]) => fd.append(k, v)); body = fd; }
      body.append('_csrf', root.dataset.csrf);
      options.body = body;
    }
    const res = await fetch(base + path, options);
    let json = {};
    try { json = await res.json(); } catch { json = { ok: false, error: 'Jawaban server tidak terbaca. Muat ulang halaman.' }; }
    if (!json.ok && json.closed) closed();
    return json;
  };

  const label = (m) => {
    if (m.sender === 'ai') return 'Asisten AI';
    if (m.sender === 'admin') return role === 'admin' ? `${m.name || 'Admin'} (kamu)` : (m.name || 'Admin');
    if (m.sender === 'user' && role === 'admin') return 'Freelancer';
    return '';
  };

  const add = (m, live = false, slot = null) => {
    if (seen.has(m.id)) { slot?.remove(); return; }
    seen.add(m.id);
    last = Math.max(last, m.id);
    const mine = role === 'admin' ? m.sender === 'admin' : m.sender === 'user';
    const el = document.createElement('div');
    el.className = `msg ${m.sender === 'system' ? 'system' : mine ? 'mine' : 'theirs'} ${m.sender}`;
    let file = '';
    if (m.file) {
      file = m.image
        ? `<a class="att img" href="${esc(m.file)}" target="_blank" rel="noopener"><img src="${esc(m.file)}" alt="${esc(m.file_name || 'Lampiran')}" loading="lazy"></a>`
        : `<a class="att" href="${esc(m.file)}" target="_blank" rel="noopener">📎 ${esc(m.file_name || 'Lampiran')}</a>`;
    }
    const who = m.sender !== 'system' && !mine ? label(m) : '';
    el.innerHTML = m.sender === 'system'
      ? `<span>${esc(m.text)}</span>`
      : `${who ? `<small class="who">${esc(who)}</small>` : ''}<div class="msg-body">${file}${m.text ? format(m.text) : ''}</div><time>${esc(m.time)}</time>`;
    // Gelembung sementara diganti di tempat, tanpa animasi ulang, supaya tidak berkedip.
    if (slot?.isConnected) { el.classList.add('settled'); slot.replaceWith(el); } else log.append(el);
    log.scrollTop = log.scrollHeight;
    // Pesan masuk dari pihak lain berbunyi; pesan lama yang dimuat di awal tidak.
    if (live && !mine && m.sender !== 'system' && m.sender !== 'ai') ding(role);
  };

  const setMode = (next) => {
    mode = next;
    root.querySelectorAll('[data-chat-mode]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.chatMode === mode ? 'true' : 'false'));
    const sub = $('[data-chat-sub]');
    if (sub && role === 'user') sub.textContent = mode === 'ai' ? 'Dijawab Asisten AI' : 'Dibalas admin';
  };

  const opened = (json) => {
    session = json.session;
    $('[data-chat-start]')?.setAttribute('hidden', '');
    $('[data-chat-queue]')?.setAttribute('hidden', '');
    $('[data-chat-closed]')?.setAttribute('hidden', '');
    log.hidden = false;
    $('[data-chat-compose]').hidden = false;
    $('[data-chat-modes]')?.removeAttribute('hidden');
    $('[data-chat-end]')?.removeAttribute('hidden');
    (json.messages || []).forEach(add);
    setMode(json.mode);
    clearInterval(queueTimer);
    poll();
    input.focus({ preventScroll: true });
  };

  function closed() {
    clearInterval(pollTimer);
    session = null;
    $('[data-chat-compose]').hidden = true;
    $('[data-chat-modes]')?.setAttribute('hidden', '');
    $('[data-chat-end]')?.setAttribute('hidden', '');
    $('[data-chat-closed]').hidden = false;
  }

  async function poll() {
    clearInterval(pollTimer);
    const tick = async () => {
      if (!root.isConnected) { clearInterval(pollTimer); return; }
      if (document.hidden || busy) return;
      const json = await request(`/pesan?setelah=${last}`).catch(() => null);
      if (!json?.ok) return;
      (json.messages || []).forEach((m) => add(m, true));
      if (json.mode && json.mode !== mode) setMode(json.mode);
      if (json.status === 'closed') closed();
    };
    pollTimer = setInterval(tick, 2500);
  }

  const queued = (json) => {
    $('[data-chat-start]').hidden = true;
    const box = $('[data-chat-queue]');
    box.hidden = false;
    $('[data-chat-pos]').textContent = json.position;
    $('[data-chat-ahead]').textContent = json.ahead;
    clearInterval(queueTimer);
    queueTimer = setInterval(async () => {
      if (!root.isConnected) { clearInterval(queueTimer); return; }
      const state = await request('/antrean').catch(() => null);
      if (!state?.ok) return;
      if (state.status === 'ready') opened(state);
      else if (state.status === 'waiting') { $('[data-chat-pos]').textContent = state.position; $('[data-chat-ahead]').textContent = state.ahead; }
      else { clearInterval(queueTimer); box.hidden = true; $('[data-chat-start]').hidden = false; toast.error('Antrean berakhir. Coba mulai lagi.'); }
    }, 3000);
  };

  const clearFile = () => { if (fileInput) fileInput.value = ''; if (chip) chip.hidden = true; };
  fileInput?.addEventListener('change', () => {
    const f = fileInput.files[0];
    if (!f) return clearFile();
    if (f.size > 5 * 1024 * 1024) { toast.error('Ukuran lampiran maksimal 5 MB.'); return clearFile(); }
    chip.querySelector('span').textContent = f.name;
    chip.hidden = false;
  });
  $('[data-chat-unfile]')?.addEventListener('click', clearFile);

  const resize = () => { input.style.height = 'auto'; input.style.height = `${Math.min(input.scrollHeight, 140)}px`; };
  input?.addEventListener('input', resize);
  input?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); $('[data-chat-compose]').requestSubmit(); }
  });

  $('[data-chat-compose]')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const text = input.value.trim();
    const file = fileInput?.files[0];
    if ((!text && !file) || busy) return;
    busy = true;
    const button = e.target.querySelector('.chat-send');
    button.disabled = true;
    const fd = new FormData();
    fd.append('pesan', text);
    if (file) fd.append('lampiran', file);
    if (role === 'admin') fd.append('tindakan', 'balas');
    input.value = '';
    resize();
    // Gelembung langsung muncul; jam diganti ikon putar sampai server menjawab.
    const pending = document.createElement('div');
    pending.className = 'msg mine pending';
    pending.innerHTML = `<div class="msg-body">${file ? `<span class="att">📎 ${esc(file.name)}</span>` : ''}${text ? format(text) : ''}</div><time><i class="spin" aria-hidden="true"></i>Mengirim</time>`;
    log.append(pending);
    clearFile();
    // Mode AI: gelembung balasan dengan titik bergerak sampai jawabannya datang.
    let thinking = null;
    if (role === 'user' && mode === 'ai') {
      thinking = document.createElement('div');
      thinking.className = 'msg theirs ai thinking';
      thinking.innerHTML = '<small class="who">Asisten AI</small><div class="msg-body" aria-label="Asisten AI sedang mengetik"><span class="dots"><i></i><i></i><i></i></span></div>';
      log.append(thinking);
    }
    log.scrollTop = log.scrollHeight;
    const json = await request(role === 'admin' ? '' : '/kirim', fd).catch(() => ({ ok: false, error: 'Koneksi terputus. Coba lagi.' }));
    busy = false;
    button.disabled = false;
    if (!json.ok) {
      pending.remove();
      thinking?.remove();
      if (!json.closed && !input.value) { input.value = text; resize(); }
      toast.error(json.error || 'Pesan gagal dikirim.');
      return;
    }
    const own = role === 'admin' ? 'admin' : 'user';
    let ownSlot = pending;
    (json.messages || []).forEach((m) => {
      if (m.sender === own && ownSlot) { add(m, false, ownSlot); ownSlot = null; } else if (m.sender === 'ai' && thinking) { add(m, false, thinking); thinking = null; } else add(m);
    });
    pending.remove();
    thinking?.remove();
    if (role === 'admin' && json.messages?.some((m) => m.sender === 'system')) setMode('admin');
    input.focus({ preventScroll: true });
  });

  root.querySelectorAll('[data-chat-mode]').forEach((b) => b.addEventListener('click', async () => {
    if (b.dataset.chatMode === mode || !session) return;
    const json = await request('/mode', { mode: b.dataset.chatMode });
    if (!json.ok) { toast.error(json.error || 'Gagal ganti mode.'); return; }
    (json.messages || []).forEach(add);
    setMode(json.mode);
  }));

  $('[data-chat-begin]')?.addEventListener('click', async (e) => {
    const button = e.currentTarget; // currentTarget kosong lagi setelah await
    const picked = root.querySelector('input[name="chat-mode"]:checked')?.value || data.modes[0];
    button.disabled = true;
    const json = await request('/mulai', { mode: picked }).catch(() => ({ ok: false, error: 'Koneksi terputus.' }));
    button.disabled = false;
    if (!json.ok) { toast.error(json.error || 'Gagal memulai chat.'); return; }
    if (json.queued) queued(json); else opened(json);
  });

  $('[data-chat-unqueue]')?.addEventListener('click', async () => {
    clearInterval(queueTimer);
    await request('/antrean/batal', {});
    $('[data-chat-queue]').hidden = true;
    $('[data-chat-start]').hidden = false;
  });

  // Kembali ke halaman sebelumnya di situs ini; sesi chat tetap terbuka dan notifikasi tetap jalan.
  const back = $('[data-chat-back]');
  try {
    const prev = sessionStorage.getItem('nav-prev');
    if (back && prev && prev.startsWith('/') && !prev.startsWith('//') && !prev.startsWith('/chat')) back.href = prev;
  } catch { /* penyimpanan diblokir: tetap ke beranda */ }

  $('[data-chat-end]')?.addEventListener('click', async () => {
    if (!window.confirm('Akhiri chat ini?')) return;
    await request('/tutup', {});
    const json = await request(`/pesan?setelah=${last}`).catch(() => null);
    (json?.messages || []).forEach(add);
    closed();
  });

  $('[data-chat-new]')?.addEventListener('click', () => {
    log.innerHTML = '';
    seen.clear();
    last = 0;
    log.hidden = true;
    $('[data-chat-closed]').hidden = true;
    $('[data-chat-start]').hidden = false;
  });

  (data.messages || []).forEach(add);
  setMode(mode);
  if (data.closed) closed();
  else if (session) { $('[data-chat-modes]')?.removeAttribute('hidden'); poll(); }
  document.addEventListener('turbo:before-visit', () => { clearInterval(pollTimer); clearInterval(queueTimer); }, { once: true });
}
