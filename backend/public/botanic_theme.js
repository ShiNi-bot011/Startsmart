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

    if (nav && !document.getElementById('tokenSaverToggle')) {
      const tBtn = document.createElement('button');
      tBtn.type = 'button';
      tBtn.id = 'tokenSaverToggle';
      tBtn.className = 'botanic-mode-btn';
      tBtn.title = 'Pause all Gemini LLM calls (Chat, Hints, Obstacles, CI & PDF parsing) to save tokens';
      tBtn.textContent = '🔋 Save Tokens';
      let isOn = false;

      const renderTokenBtn = (on) => {
        isOn = !!on;
        tBtn.textContent = isOn ? '🔋 Save Tokens: ON' : '🔋 Save Tokens';
        tBtn.style.borderColor = isOn ? 'var(--accent)' : '';
        tBtn.style.color = isOn ? 'var(--accent)' : '';
      };

      fetch('api_garden.php?action=bootstrap', { credentials: 'include' })
        .then((r) => r.json())
        .then((d) => { if (d && d.ok) renderTokenBtn(!!d.saveTokens); })
        .catch(() => {});

      tBtn.addEventListener('click', () => {
        fetch('api_garden.php?action=toggle_token_saver', {
          method: 'POST',
          credentials: 'include',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ enabled: !isOn }),
        })
          .then((r) => r.json())
          .then((d) => { if (d && d.ok) renderTokenBtn(!!d.saveTokens); })
          .catch(() => {});
      });

      nav.appendChild(tBtn);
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
