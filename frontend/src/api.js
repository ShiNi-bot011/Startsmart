// API bridge to MAMP PHP backend (works via Vite dev proxy OR built inside backend/public/app/)
const API_BASE =
  window.location.port === '5173'
    ? '/api_garden.php'
    : '../api_garden.php';

async function request(action, body = null) {
  const opts = {
    method: body ? 'POST' : 'GET',
    credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
  };
  if (body) opts.body = JSON.stringify(body);
  const res = await fetch(`${API_BASE}?action=${encodeURIComponent(action)}`, opts);
  const data = await res.json();
  if (!res.ok || data.ok === false) {
    throw new Error(data.error || `HTTP ${res.status}`);
  }
  return data;
}

export const gardenApi = {
  bootstrap: () => request('bootstrap'),
  addCheck: (taskId, text) => request('add_check', { taskId, text }),
  toggleCheck: (taskId, itemId) => request('toggle_check', { taskId, itemId }),
  harvestFruit: (payload) => request('harvest_fruit', payload),
  archiveAction: (subjectId, op) => request('archive_action', { subjectId, op }),
  aiChat: (taskId, message) => request('ai_chat', { taskId, message }),
  toggleTokenSaver: (enabled) => request('toggle_token_saver', { enabled }),
};
