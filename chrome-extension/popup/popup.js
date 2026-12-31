const DEFAULT_URL = 'http://localhost:8888/newest%20startsmart/backend/public';

document.addEventListener('DOMContentLoaded', async () => {
  const serverInput = document.getElementById('serverUrl');
  const autoToggle = document.getElementById('autoSyncToggle');
  const syncBtn = document.getElementById('syncNowBtn');
  const openBtn = document.getElementById('openAppBtn');
  const statusEl = document.getElementById('statusText');
  const logBox = document.getElementById('syncLogBox');

  async function refreshLogs() {
    const { syncLogs = [] } = await chrome.storage.local.get('syncLogs');
    if (syncLogs.length > 0) {
      logBox.style.display = 'block';
      logBox.textContent = syncLogs.join('\n');
      logBox.scrollTop = logBox.scrollHeight;
    }
  }

  const stored = await chrome.storage.local.get(['startsmartUrl', 'autoSync', 'lastSync']);
  serverInput.value = stored.startsmartUrl || DEFAULT_URL;
  autoToggle.checked = stored.autoSync !== false;
  await refreshLogs();

  if (stored.lastSync) {
    const s = stored.lastSync;
    const when = new Date(s.at).toLocaleTimeString();
    if (s.error) {
      statusEl.textContent = `Last sync (${when}): ${s.error}`;
    } else {
      const missingNote = (s.missingCiCourses && s.missingCiCourses.length > 0)
        ? ` Please upload CI manually in Calendar for: ${s.missingCiCourses.join(', ')}.`
        : '';
      statusEl.textContent = `Last sync (${when}): ${s.coursesSynced} courses, ${s.tasksSynced} tasks, ${s.pdfsQueued} PDFs.${missingNote}`;
    }
  }

  serverInput.addEventListener('change', async () => {
    await chrome.storage.local.set({ startsmartUrl: serverInput.value.trim() || DEFAULT_URL });
  });

  autoToggle.addEventListener('change', async () => {
    await chrome.storage.local.set({ autoSync: autoToggle.checked });
  });

  openBtn.addEventListener('click', async () => {
    const base = (serverInput.value.trim() || DEFAULT_URL).replace(/\/+$/, '');
    await chrome.tabs.create({ url: `${base}/home.php` });
  });

  syncBtn.addEventListener('click', async () => {
    await chrome.storage.local.set({ startsmartUrl: serverInput.value.trim() || DEFAULT_URL });
    syncBtn.disabled = true;
    statusEl.textContent = 'Syncing from your active UTM e-Learning tab…';

    try {
      const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
      if (!tab) {
        statusEl.textContent = 'No active tab found. Open elearning.utm.my first.';
        syncBtn.disabled = false;
        return;
      }

      const result = await chrome.tabs.sendMessage(tab.id, {
        type: 'RUN_SYNC',
        forceDownload: false,
      });

      if (result && result.ok) {
        const missingNote = (result.missingCiCourses && result.missingCiCourses.length > 0)
          ? ` Please upload CI manually in Calendar for: ${result.missingCiCourses.join(', ')}.`
          : '';
        statusEl.textContent = `Synced ${result.coursesSynced} courses, ${result.tasksSynced} tasks, ${result.pdfsQueued} PDF(s).${missingNote}`;
      } else {
        statusEl.textContent = result?.error || 'Could not sync. Refresh the e-Learning tab and try again.';
      }
      await refreshLogs();
    } catch (err) {
      statusEl.textContent = `Error: ${err.message}. Try refreshing elearning.utm.my.`;
    } finally {
      syncBtn.disabled = false;
    }
  });
});
