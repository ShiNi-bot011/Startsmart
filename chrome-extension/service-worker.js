// service-worker.js — Manifest V3 background service worker
// Stores no state in global variables; uses chrome.storage.local.

const DEFAULT_STARTSMART_URL = 'http://localhost:8888/newest%20startsmart/backend/public';

function sanitizeFilenamePart(str) {
  return String(str || 'file')
    .replace(/[<>:"/\\|?*\x00-\x1F]/g, '_')
    .replace(/\s+/g, ' ')
    .trim()
    .slice(0, 80);
}

async function alreadyDownloadedInChrome(targetPath, url) {
  const { downloadedUrls = [] } = await chrome.storage.local.get('downloadedUrls');
  if (downloadedUrls.includes(url)) return true;
  try {
    const fileNameOnly = targetPath.split('/').pop();
    const matches = await chrome.downloads.search({ query: [fileNameOnly], exists: true });
    if (matches && matches.some((m) => m.filename && m.filename.includes('StartSmart') && m.filename.endsWith(fileNameOnly))) {
      return true;
    }
  } catch (_e) {}
  return false;
}

async function resolvePdfDownload(candidate) {
  const url = candidate.url;
  // Direct pluginfile PDF link
  if (/\.pdf(\?|$)/i.test(url)) {
    const rawName = decodeURIComponent(url.split('/').pop().split('?')[0] || `${candidate.title}.pdf`);
    return { finalUrl: url, filename: rawName };
  }

  // Moodle /mod/resource/view.php?id=... either redirects to the PDF or renders an HTML wrapper
  if (url.includes('/mod/resource/view.php')) {
    try {
      const res = await fetch(url, { method: 'GET', credentials: 'include', redirect: 'follow' });
      const contentType = (res.headers.get('content-type') || '').toLowerCase();
      let finalUrl = res.url || url;

      if (contentType.includes('text/html')) {
        const html = await res.text();
        const m = html.match(/https:\/\/elearning\.utm\.my\/[^"'\s<>]*pluginfile\.php[^"'\s<>]*\.pdf/i);
        if (m) {
          finalUrl = m[0].replace(/&amp;/g, '&');
        } else {
          return null;
        }
      } else if (!contentType.includes('application/pdf') && !/\.pdf(\?|$)/i.test(finalUrl)) {
        return null;
      }

      const rawName = decodeURIComponent(finalUrl.split('/').pop().split('?')[0] || `${candidate.title}.pdf`);
      const safeName = rawName.toLowerCase().endsWith('.pdf') ? rawName : `${rawName}.pdf`;
      return { finalUrl, filename: safeName };
    } catch (_err) {
      // Ignore unreachable/blocked resources
    }
  }

  return null;
}

async function appendSyncLog(entry) {
  const { syncLogs = [] } = await chrome.storage.local.get('syncLogs');
  const time = new Date().toLocaleTimeString();
  syncLogs.push(`[${time}] ${entry}`);
  await chrome.storage.local.set({ syncLogs: syncLogs.slice(-30) });
}

async function handleSyncAndDownload(message) {
  await chrome.storage.local.set({ syncLogs: [] });
  await appendSyncLog(`Received ${(message.courses || []).length} course(s) and ${(message.pdfCandidates || []).length} resource link(s).`);

  for (const c of message.courses || []) {
    const ciNote = (c.courseInfoFileBase64 || c.courseInfoPdfBase64)
      ? `CI ${(c.courseInfoExt || 'pdf').toUpperCase()} attached`
      : 'No CI file';
    await appendSyncLog(`• ${c.code}: ${(c.tasks || []).length} Moodle task(s), ${ciNote}, snapshot ${c.pageSnapshotText ? 'OK' : 'empty'}`);
  }

  const {
    startsmartUrl = DEFAULT_STARTSMART_URL,
    downloadedUrls = [],
  } = await chrome.storage.local.get(['startsmartUrl', 'downloadedUrls']);

  const base = startsmartUrl.replace(/\/+$/, '');
  const endpoint = `${base}/sync_moodle.php`;

  let coursesSynced = 0;
  let tasksSynced = 0;
  let missingCiCourses = [];
  let syncWarning = '';

  try {
    await appendSyncLog(`POST ${endpoint} ...`);
    const res = await fetch(endpoint, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        semesterNumber: 1,
        courses: message.courses || [],
      }),
    });
    const data = await res.json();
    if (!res.ok || !data.ok) {
      syncWarning = data.error || `StartSmart returned HTTP ${res.status}`;
      await appendSyncLog(`ERROR: ${syncWarning}`);
    } else {
      coursesSynced = data.coursesSynced || 0;
      tasksSynced = data.tasksSynced || 0;
      missingCiCourses = Array.isArray(data.missingCiCourses) ? data.missingCiCourses : [];
      await appendSyncLog(`Saved: ${coursesSynced} courses, ${tasksSynced} tasks, ${data.filesSaved || 0} PDF/XLSX files.`);
      for (const audit of data.subjectsAudit || []) {
        await appendSyncLog(`=== ${audit.code} (${audit.tasksCount} tasks, ${audit.pdfsCount} files${audit.missingCi ? ', MISSING CI' : ''}) ===`);
        for (const p of audit.pdfs || []) {
          await appendSyncLog(`  File: ${p}`);
        }
        for (const t of audit.tasks || []) {
          await appendSyncLog(`  Task: ${t}`);
        }
      }
      if (missingCiCourses.length > 0) {
        await appendSyncLog(`Manual CI needed for: ${missingCiCourses.join(', ')} (upload in Calendar).`);
      }
    }
  } catch (err) {
    syncWarning = `Could not reach StartSmart (${err.message}).`;
    await appendSyncLog(`ERROR: ${syncWarning}`);
  }

  // Queue PDF downloads into Downloads/StartSmart/<CourseCode>/ sequentially with polite rate limiting
  const seen = new Set(message.forceDownload ? [] : downloadedUrls);
  let pdfsQueued = 0;

  for (const candidate of message.pdfCandidates || []) {
    if (seen.has(candidate.url)) continue;
    await new Promise((r) => setTimeout(r, 1100));
    const resolved = await resolvePdfDownload(candidate);
    if (!resolved) continue;

    const folder = sanitizeFilenamePart(candidate.courseCode || 'UTM');
    const file = sanitizeFilenamePart(resolved.filename);
    const targetPath = `StartSmart/${folder}/${file}`;

    try {
      await chrome.downloads.download({
        url: resolved.finalUrl,
        filename: targetPath,
        conflictAction: 'uniquify',
        saveAs: false,
      });
      seen.add(candidate.url);
      pdfsQueued++;
      await appendSyncLog(`Downloaded: ${targetPath}`);
    } catch (_downloadErr) {
      await appendSyncLog(`Skipped download (${resolved.filename}): ${_downloadErr.message || 'blocked'}`);
    }
  }

  const now = new Date().toISOString();
  await chrome.storage.local.set({
    downloadedUrls: Array.from(seen).slice(-500),
    lastSync: {
      at: now,
      coursesSynced,
      tasksSynced,
      pdfsQueued,
      missingCiCourses,
      error: syncWarning,
    },
  });

  if (syncWarning && pdfsQueued === 0) {
    return { ok: false, error: syncWarning };
  }

  return {
    ok: true,
    coursesSynced,
    tasksSynced,
    pdfsQueued,
    missingCiCourses,
    warning: syncWarning,
  };
}

async function fetchPublicDriveFolderFiles(folderUrl, courseCode, roleHint = 'guideline') {
  const files = [];
  try {
    const { downloadedUrls = [] } = await chrome.storage.local.get('downloadedUrls');
    const seen = new Set(downloadedUrls);

    // Handle single file link: drive.google.com/file/d/<ID>/...
    const fileIdMatch = folderUrl.match(/\/file\/d\/([A-Za-z0-9_-]{20,50})/);
    const fileIds = new Set();
    if (fileIdMatch) {
      fileIds.add(fileIdMatch[1]);
    } else {
      const res = await fetch(folderUrl, { credentials: 'include', redirect: 'follow' });
      if (!res.ok) return files;
      const html = await res.text();
      for (const m of html.matchAll(/data-id="([A-Za-z0-9_-]{20,50})"/g)) {
        fileIds.add(m[1]);
      }
    }

    let idx = 0;
    let changed = false;
    for (const fid of Array.from(fileIds).slice(0, 10)) {
      const dlUrl = `https://drive.google.com/uc?export=download&id=${encodeURIComponent(fid)}`;
      if (seen.has(dlUrl)) {
        await appendSyncLog(`Skipped already-downloaded Drive file (${fid.slice(0, 8)}…)`);
        continue;
      }
      if (idx > 0) await new Promise((r) => setTimeout(r, 900));
      idx++;

      const fRes = await fetch(dlUrl, { credentials: 'include', redirect: 'follow' });
      if (!fRes.ok) continue;
      const ct = (fRes.headers.get('content-type') || '').toLowerCase();
      const disp = fRes.headers.get('content-disposition') || '';
      const isPdf = ct.includes('application/pdf') || /\.pdf/i.test(disp);
      const isXlsx = ct.includes('spreadsheetml') || /\.xlsx/i.test(disp);
      if (!isPdf && !isXlsx) continue;

      const buf = await fRes.arrayBuffer();
      if (buf.byteLength === 0 || buf.byteLength > 4 * 1024 * 1024) continue;

      const bytes = new Uint8Array(buf);
      let binary = '';
      const chunk = 0x8000;
      for (let i = 0; i < bytes.length; i += chunk) {
        binary += String.fromCharCode(...bytes.subarray(i, i + chunk));
      }
      const nameMatch = disp.match(/filename\*?=(?:UTF-8'')?"?([^";\r\n]+)"?/i);
      const rawName = nameMatch ? decodeURIComponent(nameMatch[1]) : `${courseCode}_drive_${idx}.${isXlsx ? 'xlsx' : 'pdf'}`;
      const isCi = roleHint === 'ci' || /\b(ci|course|map|syllabus|outline)\b/i.test(rawName);
      files.push({
        fileName: rawName,
        fileRole: isCi ? 'ci' : roleHint,
        sourceUrl: dlUrl,
        ext: isXlsx ? 'xlsx' : 'pdf',
        base64: btoa(binary),
      });

      // Download once to Downloads/StartSmart/<CourseCode>/ and remember in downloadedUrls
      const targetPath = `StartSmart/${sanitizeFilenamePart(courseCode)}/${sanitizeFilenamePart(rawName)}`;
      if (!(await alreadyDownloadedInChrome(targetPath, dlUrl))) {
        try {
          await chrome.downloads.download({
            url: dlUrl,
            filename: targetPath,
            conflictAction: 'uniquify',
            saveAs: false,
          });
          seen.add(dlUrl);
          changed = true;
        } catch (_e) {}
      } else {
        await appendSyncLog(`Already exists in Downloads: ${rawName}`);
      }
    }

    if (changed) {
      await chrome.storage.local.set({ downloadedUrls: Array.from(seen).slice(-500) });
    }
  } catch (_err) {
    // Private or unreachable Drive folder; user can upload manually
  }
  return files;
}

chrome.runtime.onMessage.addListener((message, _sender, sendResponse) => {
  if (message?.type === 'SYNC_AND_DOWNLOAD') {
    (async () => {
      const result = await handleSyncAndDownload(message);
      sendResponse(result);
    })();
    return true;
  }
  if (message?.type === 'FETCH_DRIVE_FOLDER') {
    (async () => {
      const files = await fetchPublicDriveFolderFiles(
        message.url || '',
        message.courseCode || 'UTM',
        message.roleHint || 'guideline'
      );
      sendResponse({ ok: true, files });
    })();
    return true;
  }
  return false;
});
