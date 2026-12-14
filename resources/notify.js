/* ---------- Notifikasi chat: bunyi + toast, di semua halaman admin dan freelancer ---------- */

let audio = null;
const unlock = () => {
  try {
    audio ??= new (window.AudioContext || window.webkitAudioContext)();
    if (audio.state === 'suspended') audio.resume();
  } catch { /* browser tanpa Web Audio */ }
};
// Browser hanya mengizinkan suara setelah ada sentuhan atau klik pertama.
['pointerdown', 'keydown', 'touchstart'].forEach((e) => addEventListener(e, unlock, { passive: true }));

const store = {
  get: (k) => { try { return sessionStorage.getItem(k); } catch { return null; } },
  set: (k, v) => { try { sessionStorage.setItem(k, String(v)); } catch { /* diblokir */ } },
};
export const muted = () => { try { return localStorage.getItem('chat-sound') === 'off'; } catch { return false; } };

/** Dua nada lembut. kind 'admin' sedikit lebih tinggi daripada 'user'. */
export function ding(kind = 'user') {
  if (muted() || !audio || audio.state !== 'running') return;
  const notes = kind === 'admin' ? [784, 1175] : [659, 988];
  const now = audio.currentTime;
  notes.forEach((freq, i) => {
    const osc = audio.createOscillator();
    const gain = audio.createGain();
    osc.type = 'sine';
    osc.frequency.value = freq;
    const t = now + i * 0.13;
    gain.gain.setValueAtTime(0.0001, t);
    gain.gain.exponentialRampToValueAtTime(0.22, t + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.45);
    osc.connect(gain).connect(audio.destination);
    osc.start(t);
    osc.stop(t + 0.5);
  });
  if (navigator.vibrate) navigator.vibrate(60);
}

const paintToggle = () => document.querySelectorAll('[data-sound-toggle]').forEach((b) => {
  b.setAttribute('aria-pressed', muted() ? 'false' : 'true');
  b.title = muted() ? 'Suara notifikasi mati' : 'Suara notifikasi nyala';
  const label = b.querySelector('[data-sound-label]');
  if (label) label.textContent = muted() ? 'Suara mati' : 'Suara nyala';
});
document.addEventListener('click', (e) => {
  const b = e.target.closest('[data-sound-toggle]');
  if (!b) return;
  try { localStorage.setItem('chat-sound', muted() ? 'on' : 'off'); } catch { /* diblokir */ }
  paintToggle();
  unlock();
  if (!muted()) setTimeout(() => ding(b.dataset.soundToggle || 'user'), 50);
});

let timer = 0;

export function startNotifier(toast) {
  paintToggle();
  if (timer) return;
  // Notyf menulis pesan sebagai HTML: nama dan isi chat dari pengguna wajib dibersihkan.
  const say = (message, url, kind) => {
    const note = toast.success({ message: message.replace(/[<>&"']/g, ''), duration: 7000, dismissible: true });
    if (url) note.on('click', () => (window.Turbo ? window.Turbo.visit(url) : location.assign(url)));
    ding(kind);
  };
  const title = (n) => { document.title = document.title.replace(/^\(\d+\) /, '') ; if (n > 0) document.title = `(${n}) ${document.title}`; };

  const tick = async () => {
    const root = document.querySelector('[data-notify]');
    if (!root || document.hidden) return;
    const url = root.dataset.notify;
    const admin = root.dataset.notifyRole === 'admin';
    try {
      if (admin) {
        const last = Number(store.get('chat-admin-last') || 0);
        const res = await fetch(`${url}?setelah=${last}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await res.json();
        if (!data.ok) return;
        const open = document.querySelector('[data-chat="admin"]')?.dataset.base;
        const fresh = (data.items || []).filter((m) => !open || !open.endsWith(`/chat/${m.session}`));
        if (last && fresh.length) say(`💬 ${fresh[0].name}: ${fresh[0].text}${fresh.length > 1 ? ` (+${fresh.length - 1})` : ''}`, `${root.dataset.notifyBase}/${fresh[0].session}`, 'admin');
        const queue = Number(store.get('chat-admin-queue') || 0);
        if (last && data.queue > queue) say(`⏳ ${data.queue - queue} freelancer masuk antrean chat`, `${root.dataset.notifyBase}?tab=antrean`, 'admin');
        store.set('chat-admin-last', data.last);
        store.set('chat-admin-queue', data.queue);
        const total = data.waiting + data.queue;
        document.querySelectorAll('a[href$="/chat"]').forEach((a) => {
          let b = a.querySelector('b');
          if (!b && total) { b = document.createElement('b'); b.className = 'hot'; a.append(b); }
          if (b) { b.textContent = total; b.hidden = !total; }
        });
        title(total);
      } else {
        const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await res.json();
        if (!data.ok) return;
        const onChat = !!document.querySelector('[data-chat="user"]');
        const last = Number(store.get('chat-user-last') || 0);
        if (!onChat && data.last > last && last) {
          say('💬 Admin membalas chat kamu', '/chat', 'user');
          const fab = document.querySelector('.chat-fab');
          if (fab) { fab.classList.remove('ping'); void fab.offsetWidth; fab.classList.add('ping'); }
        }
        store.set('chat-user-last', data.last);
        document.querySelectorAll('[data-fab-count]').forEach((b) => { b.textContent = data.unread; b.hidden = onChat || !data.unread; });
        title(onChat ? 0 : data.unread);
      }
    } catch { /* jaringan putus: coba lagi di putaran berikutnya */ }
  };
  const every = document.querySelector('[data-notify]')?.dataset.notifyRole === 'admin' ? 8000 : 12000;
  timer = setInterval(tick, every);
  setTimeout(tick, 1500);
}
