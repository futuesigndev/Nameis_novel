// darkmode.js — Dark/Light mode toggle + localStorage persistence
(function () {
  const KEY = 'nin_theme';
  const html = document.documentElement;

  // Apply saved theme immediately (before DOM renders to avoid flash)
  const saved = localStorage.getItem(KEY) || 'light';
  html.setAttribute('data-theme', saved);

  function toggle() {
    const current = html.getAttribute('data-theme');
    const next    = current === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', next);
    localStorage.setItem(KEY, next);
    updateIcon();
  }

  function updateIcon() {
    const btn = document.getElementById('btn-theme-toggle');
    if (!btn) return;
    btn.textContent = html.getAttribute('data-theme') === 'dark' ? '☀️' : '🌙';
    btn.setAttribute('aria-label', html.getAttribute('data-theme') === 'dark' ? 'เปลี่ยนเป็น Light Mode' : 'เปลี่ยนเป็น Dark Mode');
  }

  document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btn-theme-toggle');
    if (btn) {
      btn.addEventListener('click', toggle);
      updateIcon();
    }
  });
})();
