// StartSmart Living Botanic Garden — Night Bioluminescent <-> Morning Meadow toggle
// Syncs <meta name="color-scheme">, body.mode-morning, and localStorage across tabs.
(function () {
  const KEY = 'startsmart-botanic-mode';

  function ensureMeta() {
    let meta = document.querySelector('meta[name="color-scheme"]');
    if (!meta) {
      meta = document.createElement('meta');
      meta.name = 'color-scheme';
      meta.content = 'dark light';
      document.head.appendChild(meta);
    }
    return meta;
  }

  function applyMode(mode) {
    const isMorning = mode === 'morning';
    document.body.classList.toggle('mode-morning', isMorning);
    document.body.classList.toggle('mode-night', !isMorning);
    const meta = ensureMeta();
    meta.content = isMorning ? 'light' : 'dark';

    const btn = document.getElementById('botanicModeToggle');
    if (btn) {
      btn.textContent = isMorning ? '🌙 Night' : '☀️ Morning';
      btn.setAttribute('aria-pressed', String(isMorning));
    }
    window.dispatchEvent(new CustomEvent('botanic-mode-change', { detail: { isMorning } }));
  }

  function initToggle() {
    let saved = 'night';
    try { saved = localStorage.getItem(KEY) || 'night'; } catch (e) {}
    applyMode(saved);

    const nav = document.querySelector('.navbar nav');
    if (nav && !document.getElementById('botanicModeToggle')) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.id = 'botanicModeToggle';
      btn.className = 'botanic-mode-btn';
      btn.title = 'Switch Night Bioluminescent / Morning Meadow';
      btn.textContent = saved === 'morning' ? '🌙 Night' : '☀️ Morning';
      btn.addEventListener('click', () => {
        const next = document.body.classList.contains('mode-morning') ? 'night' : 'morning';
        try { localStorage.setItem(KEY, next); } catch (e) {}
        applyMode(next);
      });
      nav.appendChild(btn);
    }
  }

  window.addEventListener('storage', (e) => {
    if (e.key === KEY && e.newValue) applyMode(e.newValue);
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initToggle);
  } else {
    initToggle();
  }
})();
