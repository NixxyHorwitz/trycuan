/* ---------- Toast ringan: pengganti Notyf, ikon SVG langsung di DOM ---------- */

const ICONS = {
  success: '<path d="M20 6 9 17l-5-5" />',
  error: '<path d="M12 8v5" /><path d="M12 16.5h.01" /><circle cx="12" cy="12" r="9.5" />',
  info: '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />',
};
const MAX = 3;
const svg = (type) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[type]}</svg>`;
// Pesan selalu dipasang sebagai teks, jadi isi dari pengguna tidak pernah menjadi HTML.
const text = (s) => String(s ?? '').trim();

export function createToast({ duration = 4000 } = {}) {
  const box = document.createElement('section');
  box.className = 'toasts';
  box.setAttribute('aria-live', 'polite');
  box.setAttribute('aria-label', 'Notifikasi');

  const mount = (body = document.body) => { if (box.parentNode !== body) body.append(box); };

  const close = (el) => {
    if (!el.isConnected || el.classList.contains('out')) return;
    clearTimeout(el._timer);
    el.classList.add('out');
    el.addEventListener('animationend', () => el.remove(), { once: true });
    setTimeout(() => el.remove(), 400);
  };

  const show = (type, options) => {
    const o = typeof options === 'string' ? { message: options } : (options || {});
    const life = o.duration ?? duration;
    mount();
    const el = document.createElement('div');
    el.className = `toast ${type}${o.url || o.onClick ? ' link' : ''}`;
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    el.innerHTML = `<span class="toast-ic">${svg(type)}</span><p></p><button type="button" class="toast-x" aria-label="Tutup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg></button><i class="toast-time"></i>`;
    el.querySelector('p').textContent = text(o.message);
    if (life > 0) el.style.setProperty('--life', `${life}ms`);
    else el.querySelector('.toast-time').remove();

    const handlers = [];
    el.addEventListener('click', (e) => {
      if (e.target.closest('.toast-x')) return close(el);
      if (!handlers.length) return;
      handlers.forEach((fn) => fn(e));
      close(el);
    });
    // Jeda saat disentuh atau disorot supaya sempat dibaca.
    const start = () => { if (life > 0) el._timer = setTimeout(() => close(el), el._left ?? life); el._at = Date.now(); };
    const pause = () => { clearTimeout(el._timer); el._left = Math.max(800, (el._left ?? life) - (Date.now() - el._at)); el.classList.add('hold'); };
    const resume = () => { el.classList.remove('hold'); start(); };
    el.addEventListener('pointerenter', pause);
    el.addEventListener('pointerleave', resume);

    box.prepend(el);
    [...box.children].slice(MAX).forEach(close);
    start();
    const note = { el, on: (event, fn) => { if (event === 'click') { handlers.push(fn); el.classList.add('link'); } return note; }, close: () => close(el) };
    return note;
  };

  return {
    success: (o) => show('success', o),
    error: (o) => show('error', o),
    info: (o) => show('info', o),
    clear: () => [...box.children].forEach((el) => el.remove()),
    mount,
  };
}
