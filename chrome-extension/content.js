// content.js — Runs on https://elearning.utm.my/*
// Automatically extracts courses, deadlines, and PDF resources after login.

(function () {
  if (window.__startSmartSyncLoaded) return;
  window.__startSmartSyncLoaded = true;

  function showBanner(text, isError = false) {
    let el = document.getElementById('startsmart-sync-toast');
    if (!el) {
      el = document.createElement('div');
      el.id = 'startsmart-sync-toast';
      Object.assign(el.style, {
        position: 'fixed',
        bottom: '20px',
        right: '20px',
        zIndex: '999999',
        padding: '12px 18px',
        borderRadius: '14px',
        fontFamily: 'system-ui, -apple-system, sans-serif',
        fontSize: '13px',
        fontWeight: '500',
        maxWidth: '340px',
        boxShadow: '0 8px 24px rgba(0,0,0,0.16)',
        transition: 'opacity 0.25s ease',
      });
      document.body.appendChild(el);
    }
    el.style.background = isError ? '#98402f' : '#1f3a2e';
    el.style.color = '#f4f1e8';
    el.textContent = text;
    el.style.opacity = '1';
  }

  function hideBannerDelayed(ms = 5000) {
    setTimeout(() => {
      const el = document.getElementById('startsmart-sync-toast');
      if (el) el.style.opacity = '0';
    }, ms);
  }

  function isLoggedIn() {
    if (location.pathname.includes('/login/')) return false;
    return Boolean(
      document.querySelector('#usermenu, .usermenu, [data-region="drawer"], a[href*="logout.php"]')
    );
  }

  function getSemesterBaseUrl() {
    const match = location.pathname.match(/^(\/\d+)\//);
    const prefix = match ? match[1] : '/26271';
    return `${location.origin}${prefix}`;
  }

  function parseMoodleDate(text) {
    // Matches e.g. "Due: Friday, 11 December 2026, 5:00 PM" or "11 December 2026"
    const match = text.match(/(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/);
    if (!match) return '';
    const months = {
      january: '01', february: '02', march: '03', april: '04',
      may: '05', june: '06', july: '07', august: '08',
      september: '09', october: '10', november: '11', december: '12',
    };
    const day = match[1].padStart(2, '0');
    const month = months[match[2].toLowerCase()];
    const year = match[3];
    return month ? `${year}-${month}-${day}` : '';
  }

  function parseCourseTitle(rawText) {
    const clean = rawText
      .replace(/\bCourse name\b/gi, '')
      .replace(/\s+/g, ' ')
      .trim();
    const codeMatch = clean.match(/\b([A-Z]{3,4}\d{4}(?:-\d{2})?)\b/);
    const code = codeMatch ? codeMatch[1] : '';
    let name = clean;
    if (code) {
      name = clean.replace(code, '').replace(/^[\s\-:]+/, '').trim() || code;
    }
    return { code, name: name.slice(0, 100) };
  }

  function getAnchorTitle(a) {
    const clone = a.cloneNode(true);
    clone.querySelectorAll('.sr-only, .visually-hidden').forEach((el) => el.remove());
    return clone.textContent || a.textContent || '';
  }

  function getSesskey() {
    const logoutLink = document.querySelector('a[href*="sesskey="]');
    if (logoutLink) {
      const m = logoutLink.href.match(/sesskey=([A-Za-z0-9]+)/);
      if (m) return m[1];
    }
    const input = document.querySelector('input[name="sesskey"]');
    if (input && input.value) return input.value;
    const htmlMatch = document.documentElement.innerHTML.match(/"sesskey"\s*:\s*"([A-Za-z0-9]+)"/);
    return htmlMatch ? htmlMatch[1] : '';
  }

  async function fetchCoursesViaMoodleAjax(baseUrl) {
    const sesskey = getSesskey();
    if (!sesskey) return [];
    try {
      const url = `${baseUrl}/lib/ajax/service.php?sesskey=${encodeURIComponent(sesskey)}&info=core_course_get_enrolled_courses_by_timeline_classification`;
      const res = await fetch(url, {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify([{
          index: 0,
          methodname: 'core_course_get_enrolled_courses_by_timeline_classification',
          args: {
            offset: 0,
            limit: 50,
            classification: 'all',
            sort: 'fullname',
            customfieldname: '',
            customfieldvalue: '',
          },
        }]),
      });
      if (!res.ok) return [];
      const data = await res.json();
      const courses = data?.[0]?.data?.courses;
      if (!Array.isArray(courses)) return [];
      return courses.map((c) => {
        const parsed = parseCourseTitle(c.fullname || c.shortname || '');
        return {
          id: String(c.id),
          url: c.viewurl || `${baseUrl}/course/view.php?id=${c.id}`,
          code: parsed.code || (c.shortname ? c.shortname.slice(0, 20) : `COURSE-${c.id}`),
          name: parsed.name || c.fullname || `Course ${c.id}`,
        };
      });
    } catch (_err) {
      return [];
    }
  }

  async function waitForCourseLinks(timeoutMs = 5000) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
      const links = document.querySelectorAll('a[href*="/course/view.php?id="]');
      if (links.length > 0) return links;
      await new Promise((r) => setTimeout(r, 300));
    }
    return document.querySelectorAll('a[href*="/course/view.php?id="]');
  }

  async function fetchDocument(url) {
    const res = await fetch(url, { credentials: 'include' });
    if (!res.ok) throw new Error(`HTTP ${res.status} for ${url}`);
    const html = await res.text();
    return new DOMParser().parseFromString(html, 'text/html');
  }

  async function collectEnrolledCourses(baseUrl) {
    // 1. Best method: Moodle 4.x AJAX endpoint (works from any logged-in page)
    const ajaxCourses = await fetchCoursesViaMoodleAjax(baseUrl);
    if (ajaxCourses.length > 0) {
      return ajaxCourses;
    }

    // 2. Live DOM (wait for AJAX course cards to render on /my/courses.php or /my/)
    const seen = new Map();
    const links = (location.pathname.includes('/my/'))
      ? await waitForCourseLinks(5000)
      : (await fetchDocument(`${baseUrl}/my/`)).querySelectorAll('a[href*="/course/view.php?id="]');

    for (const a of links) {
      const urlObj = new URL(a.href, location.origin);
      const courseId = urlObj.searchParams.get('id');
      if (!courseId || seen.has(courseId)) continue;

      const rawTitle = getAnchorTitle(a).trim();
      if (!rawTitle || rawTitle.length < 3) continue;

      const parsed = parseCourseTitle(rawTitle);
      seen.set(courseId, {
        id: courseId,
        url: urlObj.toString(),
        code: parsed.code || `COURSE-${courseId}`,
        name: parsed.name,
      });
    }

    // 3. Fallback: if user is currently viewing a specific course page (/course/view.php?id=...)
    if (seen.size === 0 && location.pathname.includes('/course/view.php')) {
      const currentId = new URLSearchParams(location.search).get('id');
      if (currentId) {
        const h1 = document.querySelector('h1, .page-header-headings h1')?.textContent || document.title;
        const parsed = parseCourseTitle(h1);
        seen.set(currentId, {
          id: currentId,
          url: location.href,
          code: parsed.code || `COURSE-${currentId}`,
          name: parsed.name || 'Current Course',
        });
      }
    }

    return Array.from(seen.values());
  }

  function extractCourseDetails(course, doc) {
    const tasks = [];
    const pdfCandidates = [];
    const seenTaskUids = new Set();
    const seenUrls = new Set();

    // Extract general section metadata (lecturer, schedule)
    const generalSection = doc.querySelector('#section-0, .section.main');
    const generalText = generalSection
      ? generalSection.innerText.replace(/\s+/g, ' ').trim().slice(0, 400)
      : '';

    // Extract activities (assignments, quizzes, feedback, etc.)
    const activities = doc.querySelectorAll('li.activity, .activity-item');
    for (const act of activities) {
      const link = act.querySelector('a.aalink, a[href*="/mod/"]');
      if (!link) continue;

      const href = new URL(link.href, location.origin).toString();
      const title = (link.querySelector('.instancename')?.textContent || link.textContent || '')
        .replace(/\s+/g, ' ')
        .trim();
      const actText = (act.textContent || '').replace(/\s+/g, ' ');

      // Check for PDF / resource / folder / URL subpages (CI, Slides, Project Resources, Labs)
      const isUsefulUrlMod = href.includes('/mod/url/view.php') &&
        !/telegram|whatsapp|meet\.google|padlet|survey|form/i.test(title);
      if (
        href.includes('/mod/resource/view.php') ||
        href.includes('/mod/folder/view.php') ||
        isUsefulUrlMod ||
        /\.pdf(\?|$)/i.test(href) ||
        href.includes('pluginfile.php')
      ) {
        if (!seenUrls.has(href)) {
          seenUrls.add(href);
          pdfCandidates.push({
            url: href,
            title: title || 'Course Resource',
            courseCode: course.code,
          });
        }
      }

      // Check for dated tasks (assignments, quizzes, forums, or items with "Due:" / "Closed:" / "Closes:")
      const isTaskMod = /\/mod\/(assign|quiz|workshop|lti)\//i.test(href);
      const dueMatch = actText.match(/(?:Due|Closed?):\s*([^\n|]+?\d{4}[^\n|]*)/i);
      const dueDate = dueMatch ? parseMoodleDate(dueMatch[1]) : '';

      if ((isTaskMod || dueDate !== '') && title) {
        const uid = `moodle-${course.id}-${href}`;
        if (!seenTaskUids.has(uid)) {
          seenTaskUids.add(uid);
          let taskType = 'Individual Assignment';
          if (/\bfinal\s*exam/i.test(title)) {
            taskType = 'Final Exam';
          } else if (/\b(mid[\s-]*term|test)\b/i.test(title)) {
            taskType = 'Test';
          } else if (/\bquiz\b/i.test(title)) {
            taskType = 'Quiz';
          } else if (/\b(group|proposal|project|sprint|psa|milestone)\b/i.test(title + ' ' + actText)) {
            taskType = 'Group Assignment';
          } else if (/\b(tutorial|lab|h5p|forum|exercise)\b/i.test(title)) {
            taskType = 'Optional Tutorial';
          }
          const descParts = [`Course: ${course.code} — ${course.name}`];
          if (dueMatch) descParts.push(`Moodle Date: ${dueMatch[1].trim()}`);
          if (generalText) descParts.push(`Info: ${generalText.slice(0, 180)}`);
          descParts.push(`Link: ${href}`);

          tasks.push({
            uid,
            title,
            description: descParts.join('\n'),
            taskType,
            dueDate,
          });
        }
      }
    }

    // Also scan section summaries / IMPORTANT NOTES for explicit test/exam/project dates
    for (const sec of doc.querySelectorAll('.section .summary, .course-section .summarytext')) {
      const secText = (sec.textContent || '').replace(/\s+/g, ' ').trim();
      const testMatch = secText.match(/(MID-?TERM\s*TEST|FINAL\s*EXAM|QUIZ\s*\d+|PROJECT\s*(?:PROPOSAL|DEMO|SUBMISSION))[^.]{0,100}?(\d{1,2}\s+[A-Za-z]+\s+\d{4})/i);
      if (testMatch) {
        const parsedDate = parseMoodleDate(testMatch[2]);
        if (parsedDate) {
          const noteTitle = testMatch[1].trim();
          const uid = `moodle-note-${course.id}-${noteTitle.toLowerCase().replace(/\W+/g, '-')}-${parsedDate}`;
          if (!seenTaskUids.has(uid)) {
            seenTaskUids.add(uid);
            tasks.push({
              uid,
              title: `${course.code}: ${noteTitle}`,
              description: `Extracted from Moodle course notes:\n${secText.slice(0, 260)}`,
              taskType: /test|exam|quiz/i.test(noteTitle) ? 'Exam Prep' : 'Major Project',
              dueDate: parsedDate,
            });
          }
        }
      }
    }

    // Also scan any direct PDF links outside activity list items
    for (const a of doc.querySelectorAll('a[href*=".pdf"], a[href*="pluginfile.php"]')) {
      const href = new URL(a.href, location.origin).toString();
      if (!seenUrls.has(href)) {
        seenUrls.add(href);
        pdfCandidates.push({
          url: href,
          title: (a.textContent || 'Document').replace(/\s+/g, ' ').trim(),
          courseCode: course.code,
        });
      }
    }

    // Capture a clean human-readable snapshot of the course page sections (#region-main)
    const mainEl = doc.querySelector('#region-main, .course-content') || doc.body;
    const rawSnapshot = (mainEl?.innerText || mainEl?.textContent || '')
      .replace(/[ \t]+/g, ' ')
      .replace(/\n{3,}/g, '\n\n')
      .trim()
      .slice(0, 16000);

    return {
      code: course.code,
      name: course.name,
      url: course.url,
      tasks,
      pdfCandidates,
      pageSnapshotText: rawSnapshot,
    };
  }

  async function humanScrollDownPage() {
    const sections = Array.from(document.querySelectorAll('#region-main li.section, #region-main .course-section'));
    if (sections.length === 0) return;
    for (let i = 0; i < Math.min(sections.length, 10); i++) {
      sections[i].scrollIntoView({ behavior: 'smooth', block: 'start' });
      await politeDelay(350, 150);
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function politeDelay(minMs = 1200, jitterMs = 600) {
    const ms = minMs + Math.floor(Math.random() * jitterMs);
    return new Promise((r) => setTimeout(r, ms));
  }

  function isCourseInfoResource(title, url) {
    const text = `${title} ${url}`.toLowerCase();
    return /\bcourse\s*info(rmation)?\b|\bsyllabus\b|\bcourse\s*outline\b|\bci\b/.test(text);
  }

  function classifyPdfRole(title, url) {
    const t = `${title} ${url}`.toLowerCase();
    if (/\bcourse\s*info(rmation)?\b|\bsyllabus\b|\bcourse\s*outline\b|\bci\b/.test(t)) return 'ci';
    if (/\binstruction|\bguideline|\bproposal|\bassignment|\bproject|\brubric|\btemplate|\btask|\bspec/.test(t)) return 'guideline';
    if (/\btutorial|\blab|\bexercise|\bworkshop/.test(t)) return 'tutorial';
    return 'slide';
  }

  async function fetchSingleCourseFile(candidate) {
    try {
      await politeDelay(850, 350);
      let res = await fetch(candidate.url, { credentials: 'include', redirect: 'follow' });
      if (!res.ok) return null;

      let contentType = (res.headers.get('content-type') || '').toLowerCase();
      if (contentType.includes('text/html')) {
        const html = await res.text();
        const wrapDoc = new DOMParser().parseFromString(html, 'text/html');

        // Case A: Moodle Folder page (/mod/folder/view.php) containing multiple files
        if (candidate.url.includes('/mod/folder/view.php')) {
          const folderFiles = [];
          for (const fa of wrapDoc.querySelectorAll('a[href*="pluginfile.php"]')) {
            const fUrl = new URL(fa.href, location.origin).toString();
            if (/\.(pdf|xlsx)(\?|$)/i.test(fUrl)) {
              folderFiles.push({
                url: fUrl,
                title: (fa.textContent || candidate.title).trim(),
                courseCode: candidate.courseCode,
              });
            }
          }
          return { folderCandidates: folderFiles };
        }

        // Case B: Moodle URL or Resource wrapper page
        const fileEl = wrapDoc.querySelector(
          'a[href*="pluginfile.php"][href*=".pdf"], a[href*="pluginfile.php"][href*=".xlsx"], iframe[src*="pluginfile.php"], object[data*="pluginfile.php"], embed[src*="pluginfile.php"], .resourceworkaround a[href]'
        );
        const embeddedUrl = fileEl
          ? (fileEl.getAttribute('href') || fileEl.getAttribute('src') || fileEl.getAttribute('data'))
          : '';
        if (!embeddedUrl) {
          const extLink = wrapDoc.querySelector('.urlworkaround a[href], #region-main a[href*="drive.google.com"]');
          return extLink ? { externalUrl: extLink.getAttribute('href') || '', title: candidate.title } : null;
        }
        const absUrl = new URL(embeddedUrl, location.origin).toString();
        if (/drive\.google\.com/i.test(absUrl) || !absUrl.includes('elearning.utm.my')) {
          return { externalUrl: absUrl, title: candidate.title };
        }
        await politeDelay(800, 300);
        res = await fetch(absUrl, { credentials: 'include', redirect: 'follow' });
        if (!res.ok) return null;
        contentType = (res.headers.get('content-type') || '').toLowerCase();
      }

      const finalUrl = res.url || candidate.url;
      const isPdf = contentType.includes('application/pdf') || /\.pdf(\?|$)/i.test(finalUrl);
      const isXlsx = contentType.includes('spreadsheetml') || /\.xlsx(\?|$)/i.test(finalUrl);
      if (!isPdf && !isXlsx) return null;

      const buf = await res.arrayBuffer();
      if (buf.byteLength === 0 || buf.byteLength > 4 * 1024 * 1024) return null;

      const bytes = new Uint8Array(buf);
      let binary = '';
      const chunk = 0x8000;
      for (let i = 0; i < bytes.length; i += chunk) {
        binary += String.fromCharCode(...bytes.subarray(i, i + chunk));
      }
      const rawName = decodeURIComponent(finalUrl.split('/').pop().split('?')[0] || `${candidate.title}.${isXlsx ? 'xlsx' : 'pdf'}`);
      return {
        fileName: rawName,
        fileRole: classifyPdfRole(candidate.title, finalUrl),
        sourceUrl: finalUrl,
        ext: isXlsx ? 'xlsx' : 'pdf',
        base64: btoa(binary),
      };
    } catch (_err) {
      return null;
    }
  }

  async function collectCourseFiles(pdfCandidates) {
    // Prioritize CI & Guideline PDFs first, then Tutorials & Slides (max 10 subpages/files per course)
    const ranked = [...pdfCandidates].sort((a, b) => {
      const order = { ci: 0, guideline: 1, tutorial: 2, slide: 3 };
      return order[classifyPdfRole(a.title, a.url)] - order[classifyPdfRole(b.title, b.url)];
    }).slice(0, 10);

    const uploadedFiles = [];
    const externalLinks = [];
    let ciFile = null;

    for (const cand of ranked) {
      const fetched = await fetchSingleCourseFile(cand);
      if (!fetched) continue;

      if (fetched.folderCandidates) {
        for (const fc of fetched.folderCandidates.slice(0, 6)) {
          const sub = await fetchSingleCourseFile(fc);
          if (sub && sub.base64) {
            uploadedFiles.push({
              fileName: sub.fileName,
              fileRole: sub.fileRole,
              sourceUrl: sub.sourceUrl,
              base64: sub.base64,
            });
          }
        }
        continue;
      }

      if (fetched.externalUrl) {
        externalLinks.push({ url: fetched.externalUrl, title: cand.title });
        continue;
      }
      uploadedFiles.push({
        fileName: fetched.fileName,
        fileRole: fetched.fileRole,
        sourceUrl: fetched.sourceUrl,
        base64: fetched.base64,
      });
      if (!ciFile && fetched.fileRole === 'ci') {
        ciFile = fetched;
      }
    }

    return {
      fileBase64: ciFile ? ciFile.base64 : '',
      fileExt: ciFile ? ciFile.ext : '',
      externalLinks,
      uploadedFiles,
    };
  }

  async function runFullSync(options = { forceDownload: false }) {
    if (!isLoggedIn()) {
      return { ok: false, error: 'Please log into UTM e-Learning first.' };
    }

    showBanner('StartSmart: Scanning your UTM e-Learning courses (rate-limited)…');
    try {
      const baseUrl = getSemesterBaseUrl();
      const courses = (await collectEnrolledCourses(baseUrl)).slice(0, 12);

      if (courses.length === 0) {
        showBanner('StartSmart: No courses found on My courses yet.', true);
        hideBannerDelayed();
        return { ok: false, error: 'No courses found. Open My courses and try again.' };
      }

      const enrichedCourses = [];
      const allPdfCandidates = [];

      for (let i = 0; i < courses.length; i++) {
        const c = courses[i];
        if (i > 0) await politeDelay(1200, 600);
        showBanner(`StartSmart: Scanning ${c.code} (${i + 1}/${courses.length}) like a human…`);
        const isCurrentCourseTab = location.href.includes(`id=${c.id}`);
        if (isCurrentCourseTab) {
          await humanScrollDownPage();
        }
        const doc = isCurrentCourseTab ? document : await fetchDocument(c.url);
        const extracted = extractCourseDetails(c, doc);
        const ciAsset = await collectCourseFiles(extracted.pdfCandidates);
        for (const ext of ciAsset.externalLinks) {
          if (/drive\.google\.com/i.test(ext.url)) {
            showBanner(`StartSmart: Opening Drive folder "${ext.title}" for ${extracted.code}…`);
            const driveRes = await chrome.runtime.sendMessage({
              type: 'FETCH_DRIVE_FOLDER',
              url: ext.url,
              courseCode: extracted.code,
              roleHint: classifyPdfRole(ext.title, ext.url),
            });
            if (driveRes && Array.isArray(driveRes.files) && driveRes.files.length > 0) {
              for (const df of driveRes.files) {
                ciAsset.uploadedFiles.push(df);
                if (!ciAsset.fileBase64 && df.fileRole === 'ci') {
                  ciAsset.fileBase64 = df.base64;
                  ciAsset.fileExt = df.ext;
                }
              }
            }
          }
          extracted.tasks.push({
            uid: `moodle-ext-${c.id}-${ext.title.toLowerCase().replace(/\W+/g, '-').slice(0, 40)}`,
            title: `${extracted.code}: ${ext.title}`,
            description: `Synced resource link:\n${ext.url}`,
            taskType: 'Study Material',
            dueDate: '',
          });
        }
        enrichedCourses.push({
          code: extracted.code,
          name: extracted.name,
          tasks: extracted.tasks,
          courseInfoFileBase64: ciAsset.fileBase64,
          courseInfoExt: ciAsset.fileExt,
          uploadedFiles: ciAsset.uploadedFiles,
          pageSnapshotText: extracted.pageSnapshotText,
        });
        allPdfCandidates.push(...extracted.pdfCandidates);
      }

      showBanner(`StartSmart: Saving ${enrichedCourses.length} courses & checking PDFs…`);
      const response = await chrome.runtime.sendMessage({
        type: 'SYNC_AND_DOWNLOAD',
        courses: enrichedCourses,
        pdfCandidates: allPdfCandidates,
        forceDownload: Boolean(options.forceDownload),
      });

      if (response && response.ok) {
        showBanner(
          `StartSmart synced ${response.coursesSynced} courses, ${response.tasksSynced} tasks, and queued ${response.pdfsQueued} PDF(s).`
        );
      } else {
        showBanner(response?.error || 'StartSmart sync could not complete.', true);
      }
      hideBannerDelayed(6500);
      return response;
    } catch (err) {
      showBanner(`StartSmart sync error: ${err.message}`, true);
      hideBannerDelayed(6500);
      return { ok: false, error: err.message };
    }
  }

  // Listen for manual sync requests from popup
  chrome.runtime.onMessage.addListener((message, _sender, sendResponse) => {
    if (message?.type === 'RUN_SYNC') {
      (async () => {
        const result = await runFullSync({ forceDownload: Boolean(message.forceDownload) });
        sendResponse(result);
      })();
      return true;
    }
    return false;
  });

  // Auto-sync once per browser session immediately after login
  (async () => {
    if (!isLoggedIn()) return;
    if (sessionStorage.getItem('startsmart_auto_synced') === '1') return;

    const { autoSync = true } = await chrome.storage.local.get('autoSync');
    if (!autoSync) return;

    if (location.pathname.includes('/my/')) {
      sessionStorage.setItem('startsmart_auto_synced', '1');
      await runFullSync({ forceDownload: false });
    }
  })();
})();
