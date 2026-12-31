<?php
// backend/config/ci_parser.php
// Shared Course Information (CI) parser for both calendar.php and sync_moodle.php.
// Extracts prearranged tests, assignments, presentations, weeks/dates, and marks percentage breakdown.

require_once __DIR__ . '/utm_calendar_2026_2027.php';
require_once __DIR__ . '/ai_obstacles_hints.php';
require_once __DIR__ . '/token_saver.php';

/**
 * Extracts readable row-by-row text from an .xlsx (Excel) file using PHP's built-in ZipArchive.
 */
function ci_extractTextFromXlsx(string $xlsxBytes): string
{
    if (!class_exists('ZipArchive') || $xlsxBytes === '') {
        return '';
    }

    $tmp = tempnam(sys_get_temp_dir(), 'ci_xlsx_');
    if ($tmp === false) {
        return '';
    }
    file_put_contents($tmp, $xlsxBytes);

    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) {
        @unlink($tmp);
        return '';
    }

    $sharedStrings = [];
    $ssXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($ssXml !== false) {
        $xml = @simplexml_load_string($ssXml);
        if ($xml && isset($xml->si)) {
            foreach ($xml->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string) $si->t;
                } elseif (isset($si->r)) {
                    $buf = '';
                    foreach ($si->r as $r) {
                        $buf .= (string) ($r->t ?? '');
                    }
                    $sharedStrings[] = $buf;
                } else {
                    $sharedStrings[] = '';
                }
            }
        }
    }

    // Map sheet filenames to their workbook tab names so we can prioritize CI_Template_New over sample CI_Template
    $sheetNames = [];
    $wbXml = $zip->getFromName('xl/workbook.xml');
    $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
    $ridToTarget = [];
    if ($relsXml !== false) {
        $rxml = @simplexml_load_string($relsXml);
        if ($rxml) {
            foreach ($rxml->Relationship as $rel) {
                $ridToTarget[(string) $rel['Id']] = 'xl/' . ltrim((string) $rel['Target'], '/');
            }
        }
    }
    if ($wbXml !== false) {
        $wxml = @simplexml_load_string($wbXml);
        if ($wxml && isset($wxml->sheets->sheet)) {
            foreach ($wxml->sheets->sheet as $sh) {
                $attrs = $sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $rid = (string) ($attrs['id'] ?? '');
                $target = $ridToTarget[$rid] ?? '';
                if ($target !== '') {
                    $sheetNames[$target] = (string) ($sh['name'] ?? '');
                }
            }
        }
    }

    $sheetEntries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entryName = $zip->getNameIndex($i);
        if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $entryName)) {
            $sheetEntries[] = $entryName;
        }
    }

    // If CI_Template_New exists, prioritize it first and skip generic template/checklist/explanation sheets
    $hasNewTemplate = false;
    foreach ($sheetEntries as $entryName) {
        if (stripos($sheetNames[$entryName] ?? '', 'CI_Template_New') !== false) {
            $hasNewTemplate = true;
            break;
        }
    }
    usort($sheetEntries, function ($a, $b) use ($sheetNames) {
        $na = $sheetNames[$a] ?? '';
        $nb = $sheetNames[$b] ?? '';
        $pa = (stripos($na, 'CI_Template_New') !== false) ? 0 : 1;
        $pb = (stripos($nb, 'CI_Template_New') !== false) ? 0 : 1;
        return $pa <=> $pb;
    });

    $lines = [];
    foreach ($sheetEntries as $entryName) {
        $sName = $sheetNames[$entryName] ?? $entryName;
        if ($hasNewTemplate && preg_match('/^(CI_Template|CI Checklist|CI_Explanation|Course_Index)$/i', trim($sName))) {
            continue;
        }
        $sheetXml = $zip->getFromName($entryName);
        $sxml = @simplexml_load_string($sheetXml);
        if (!$sxml || !isset($sxml->sheetData->row)) {
            continue;
        }
        $lines[] = "=== SHEET: {$sName} ===";
        foreach ($sxml->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $type = (string) ($cell['t'] ?? '');
                $val = isset($cell->v) ? (string) $cell->v : '';
                if ($type === 's' && is_numeric($val)) {
                    $val = $sharedStrings[(int) $val] ?? '';
                } elseif ($type === 'inlineStr' && isset($cell->is->t)) {
                    $val = (string) $cell->is->t;
                }
                $val = trim(preg_replace('/\s+/', ' ', $val));
                if ($val !== '') {
                    $cells[] = $val;
                }
            }
            if (!empty($cells)) {
                $lines[] = implode(' | ', $cells);
            }
        }
    }

    $zip->close();
    @unlink($tmp);
    return implode("\n", $lines);
}

/**
 * Uses Gemini (PDF inline_data or plain text) to extract CI milestones + marks percentage breakdown.
 */
function ci_extractWithGemini(?string $pdfBytes, string $plainText): ?array
{
    if (function_exists('startsmart_isTokenSaverEnabled') && startsmart_isTokenSaverEnabled()) {
        return null;
    }
    $apiKey = defined('US005_US009_AI_API_KEY') ? trim(US005_US009_AI_API_KEY) : '';
    if ($apiKey === '' || !function_exists('curl_init')) {
        return null;
    }

    $model = defined('US005_US009_AI_MODEL') && US005_US009_AI_MODEL ? US005_US009_AI_MODEL : 'gemini-flash-lite-latest';
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

    $prompt = "Extract the course code, course name, and ALL deliverables/assessments (quizzes, mid-term tests, final exams, assignments, project proposals, sprints/iterations, reports, presentations/showcases, peer assessments) from this UTM Course Information document.\n"
        . "Also extract the marks percentage weightage for each item from the Continuous/Final Assessment table.\n"
        . "Return ONLY valid JSON with this exact schema:\n"
        . '{"courseCode":"SECJ3623","courseName":"Mobile Application Programming","usesLectureWeeks":false,"marksSummary":"Project Proposal (7%), Project Sprints x4 (28%), Project Showcase (10%), Teamworking (5%), Mid Term Test (20%), Final Exam (30%)","milestones":[{"title":"Project Proposal","week":3,"explicitDate":"","taskType":"Group Assignment","weight":"7%","guidelineNote":"Proposal slides & presentation"}]}. '
        . "Rules:\n"
        . "- Expand shorthand like 'A1', 'A2', 'A3' into 'Assignment 1', 'Assignment 2', 'Assignment 3' (e.g. 'Assignment 2 Kick-Off', 'Assignment 2 Submission').\n"
        . "- Every Sprint or Iteration (e.g. 'Sprint 1', 'Iteration 1 / Sprint #1', 'Iteration 3 / Sprint #3') is a deliverable: set taskType to 'Group Assignment' and include what that sprint/iteration delivers in guidelineNote.\n"
        . "- taskType MUST be one of 'Individual Assignment', 'Group Assignment', 'Quiz', 'Test', 'Final Exam', 'Optional Tutorial', 'Study Material'.\n"
        . "- Convert any explicit date (like '11/12/2026' or 'Thu 10 Dec 26') to YYYY-MM-DD, otherwise ''.\n"
        . "- CRITICAL for usesLectureWeeks: if the table lists 'Week 8: Mid Semester Break' or 'Week 7: Mid-Semester Break' (meaning that week number IS the break and the next number follows it), set usesLectureWeeks to false. Only set usesLectureWeeks to true if Mid-Sem Break sits BETWEEN Week 7 and Week 8 (so Week 8 is actually Calendar Week 9).";

    $parts = [['text' => $prompt]];
    if ($pdfBytes !== null && $pdfBytes !== '') {
        $parts[] = [
            'inline_data' => [
                'mime_type' => 'application/pdf',
                'data' => base64_encode($pdfBytes),
            ],
        ];
    } else {
        $parts[] = ['text' => substr($plainText, 0, 28000)];
    }

    $payload = [
        'contents' => [['role' => 'user', 'parts' => $parts]],
        'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 1800],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $code < 200 || $code >= 300) {
        error_log("ci_extractWithGemini HTTP {$code}: " . ($raw ?: $curlErr));
        return null;
    }

    $data = json_decode($raw, true);
    $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if (preg_match('/\{[\s\S]*\}/', $text, $m)) {
        $parsed = json_decode($m[0], true);
        if (is_array($parsed) && isset($parsed['milestones']) && is_array($parsed['milestones'])) {
            return $parsed;
        }
    }
    return null;
}

/**
 * Deterministic fallback parser for pasted UTM Course Information text.
 */
function ci_extractFromTextFallback(string $text): array
{
    $courseCode = '';
    if (preg_match('/\b([A-Z]{3,4}\d{4})\b/', $text, $cm)) {
        $courseCode = $cm[1];
    }
    $courseName = $courseCode ?: 'Imported Course';
    if (preg_match('/Course name:\s*([^\r\n]+)/i', $text, $nm)) {
        $courseName = trim($nm[1]);
    }

    // Extract weightages like "Quiz 1 (5%)", "A1 (5%)", "M (10%)", "F (30%)"
    $weights = [];
    if (preg_match_all('/\b(Quiz\s*\d*|A\d+|M|F|P|PGS|Test\s*\d*|Presentation)\s*\((\d+(?:\.\d+)?%)\)/i', $text, $wm, PREG_SET_ORDER)) {
        foreach ($wm as $match) {
            $k = strtoupper(preg_replace('/\s+/', '', $match[1]));
            $pct = (float) rtrim($match[2], '%');
            $weights[$k] = ($weights[$k] ?? 0) + $pct;
        }
    }

    $summaryParts = [];
    foreach ($weights as $k => $pct) {
        $summaryParts[] = "{$k} ({$pct}%)";
    }
    $marksSummary = implode(', ', $summaryParts);

    $usesLectureWeeks = stripos($text, 'MID-SEM BREAK') !== false || stripos($text, 'MID-SEMESTER BREAK') !== false;
    $milestones = [];
    $seen = [];

    $parts = preg_split('/\bWeek\s+(\d{1,2})\b/i', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    for ($i = 1; $i < count($parts); $i += 2) {
        $weekNum = (int) $parts[$i];
        $chunk = substr($parts[$i + 1] ?? '', 0, 900);

        $patterns = [
            '/\b(Quiz\s*\d*)\b/i' => 'Exam Prep',
            '/\b(Mid[\s-]*Term\s*Test(?:\s*\(\d{1,2}\/\d{1,2}\/\d{4}\))?)\b/i' => 'Exam Prep',
            '/\b(Final\s*Exam(?:ination)?)\b/i' => 'Exam Prep',
            '/\b(A\d+\s*(?:Kick-?Off|Submission))\b/i' => 'General',
            '/\b(Project\s*(?:&\s*Assignment\s*)?(?:Briefing|Kick-?Off|Submission|Demo|Proposal|Presentation))\b/i' => 'Major Project',
            '/\b(Presentation\s*\d*)\b/i' => 'Major Project',
            '/\b(Lab\s*\d+\s*(?:Submission|Test)?)\b/i' => 'General',
        ];

        foreach ($patterns as $regex => $taskType) {
            if (preg_match_all($regex, $chunk, $matches)) {
                foreach ($matches[1] as $rawLabel) {
                    $label = trim(preg_replace('/\s+/', ' ', $rawLabel));
                    $explicitDate = '';
                    if (preg_match('/\((\d{1,2})\/(\d{1,2})\/(\d{4})\)/', $label, $dm)) {
                        $explicitDate = sprintf('%04d-%02d-%02d', (int) $dm[3], (int) $dm[2], (int) $dm[1]);
                    }

                    // Match weightage if detected
                    $weight = '';
                    $norm = strtoupper(preg_replace('/\s+/', '', $label));
                    if (preg_match('/^(QUIZ\d*)/', $norm, $km) && isset($weights[$km[1]])) {
                        $weight = $weights[$km[1]] . '%';
                    } elseif (preg_match('/^(A\d+)/', $norm, $km) && isset($weights[$km[1]])) {
                        $weight = $weights[$km[1]] . '%';
                    } elseif (stripos($label, 'Mid') !== false && isset($weights['M'])) {
                        $weight = $weights['M'] . '%';
                    } elseif (stripos($label, 'Final') !== false && isset($weights['F'])) {
                        $weight = $weights['F'] . '%';
                    } elseif (stripos($label, 'Project') !== false && isset($weights['P'])) {
                        $weight = $weights['P'] . '%';
                    }

                    $key = strtolower($label) . '-' . $weekNum;
                    if (!isset($seen[$key])) {
                        $seen[$key] = true;
                        $milestones[] = [
                            'title' => $label,
                            'week' => $weekNum,
                            'explicitDate' => $explicitDate,
                            'taskType' => $taskType,
                            'weight' => $weight,
                        ];
                    }
                }
            }
        }
    }

    return [
        'courseCode' => $courseCode,
        'courseName' => $courseName,
        'usesLectureWeeks' => $usesLectureWeeks,
        'marksSummary' => $marksSummary,
        'milestones' => $milestones,
    ];
}

/**
 * Upserts extracted CI milestones into academic_tasks for a student & subject.
 */
function ci_saveMilestones(mysqli $conn, int $studentId, int $subjectId, string $courseCode, array $extracted, int $semesterNumber = 1): int
{
    $usesLectureWeeks = (bool) ($extracted['usesLectureWeeks'] ?? true);
    $marksSummary = trim((string) ($extracted['marksSummary'] ?? ''));
    $semForCal = ($semesterNumber % 2 === 1) ? 1 : 2;
    $savedCount = 0;

    $stmt = mysqli_prepare(
        $conn,
        'INSERT INTO academic_tasks (studentId, subjectId, title, description, taskType, dueDate, externalEventUid)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            subjectId = VALUES(subjectId),
            title = VALUES(title),
            description = VALUES(description),
            taskType = VALUES(taskType),
            dueDate = VALUES(dueDate)'
    );

    foreach ($extracted['milestones'] ?? [] as $m) {
        $title = trim((string) ($m['title'] ?? ''));
        if ($title === '') {
            continue;
        }
        $weekNum = (int) ($m['week'] ?? 0);
        $explicitDate = trim((string) ($m['explicitDate'] ?? ''));
        $weight = trim((string) ($m['weight'] ?? ''));
        $allowedTypes = [
            'Individual Assignment', 'Group Assignment', 'Quiz', 'Test',
            'Final Exam', 'Optional Tutorial', 'Study Material',
            'General', 'Exam Prep', 'Major Project'
        ];
        $taskType = in_array(($m['taskType'] ?? 'Individual Assignment'), $allowedTypes, true)
            ? $m['taskType']
            : 'Individual Assignment';
        $guidelineNote = trim((string) ($m['guidelineNote'] ?? ''));

        $dueDate = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $explicitDate)) {
            $dueDate = $explicitDate;
        } elseif ($weekNum >= 1 && $weekNum <= 15) {
            $dueDate = utm_resolve_week_to_friday($weekNum, $semForCal, $usesLectureWeeks);
        }

        $labelPrefix = $courseCode !== '' ? "{$courseCode}: " : '';
        $weightTag = ($weight !== '' && strpos($title, $weight) === false) ? " ({$weight})" : '';
        $fullTitle = substr($labelPrefix . $title . $weightTag, 0, 150);

        $descParts = ['Imported from Course Information'];
        if ($weekNum > 0) {
            $descParts[] = "CI Week {$weekNum}" . ($dueDate ? " → {$dueDate} (UTM 2026/2027 Calendar)" : '');
        }
        if ($weight !== '') {
            $descParts[] = "Assessment Weightage: {$weight}";
        }
        if ($guidelineNote !== '') {
            $descParts[] = "Deliverable Guideline: {$guidelineNote}";
        }
        if ($marksSummary !== '') {
            $descParts[] = "Course Marks Breakdown: {$marksSummary}";
        }
        $desc = implode("\n", $descParts);
        $uid = 'ci-' . $subjectId . '-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($title)) . '-w' . $weekNum;

        mysqli_stmt_bind_param($stmt, 'iisssss', $studentId, $subjectId, $fullTitle, $desc, $taskType, $dueDate, $uid);
        if (mysqli_stmt_execute($stmt)) {
            $savedCount++;
        }
    }

    mysqli_stmt_close($stmt);
    return $savedCount;
}

/**
 * Uses Gemini to read a full Moodle course page text snapshot like a human,
 * catching informal announcements (e.g. MID-TERM TEST 11 DECEMBER 2026), steps, quizzes, and projects.
 */
function moodle_extractFromPageSnapshotWithGemini(string $courseCode, string $courseName, string $pageText): array
{
    if (function_exists('startsmart_isTokenSaverEnabled') && startsmart_isTokenSaverEnabled()) {
        return [];
    }
    $apiKey = defined('US005_US009_AI_API_KEY') ? trim(US005_US009_AI_API_KEY) : '';
    if ($apiKey === '' || trim($pageText) === '' || !function_exists('curl_init')) {
        return [];
    }

    $model = defined('US005_US009_AI_MODEL') && US005_US009_AI_MODEL ? US005_US009_AI_MODEL : 'gemini-flash-lite-latest';
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

    $prompt = "You are reading a student's UTM e-Learning Moodle course page ({$courseCode} - {$courseName}) top-to-bottom.\n"
        . "Extract EVERY assignment, project step, quiz, mid-term test, final exam, or required Padlet/forum activity with a deadline or date.\n"
        . "Return ONLY valid JSON array:\n"
        . '[{"title":"Mid-Term Test","dueDate":"2026-12-11","taskType":"Exam Prep","details":"8.00 PM - 10.00 PM at DK9, N24"}]. '
        . "Rules: dueDate must be YYYY-MM-DD or '' if no date is stated. taskType must be 'General', 'Exam Prep', or 'Major Project'.";

    $payload = [
        'contents' => [[
            'role' => 'user',
            'parts' => [
                ['text' => $prompt],
                ['text' => substr($pageText, 0, 16000)],
            ],
        ]],
        'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 1500],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $code < 200 || $code >= 300) {
        error_log("moodle_extractFromPageSnapshotWithGemini HTTP {$code}: " . ($raw ?: $curlErr));
        return [];
    }

    $data = json_decode($raw, true);
    $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if (preg_match('/\[[\s\S]*\]/', $text, $m)) {
        $items = json_decode($m[0], true);
        if (is_array($items)) {
            return $items;
        }
    }
    return [];
}

/**
 * Uses Gemini to briefly inspect any course PDF, categorize it into:
 * 'ci', 'project_specification', 'tutorial_question', or 'tutorial_slides',
 * and (especially for project_specification / ci) extract deliverables & key guidelines.
 */
function ci_classifyAndSummarizePdfWithGemini(string $pdfBytes, string $fileName, string $courseCode = ''): ?array
{
    if (function_exists('startsmart_isTokenSaverEnabled') && startsmart_isTokenSaverEnabled()) {
        return null;
    }
    $apiKey = defined('US005_US009_AI_API_KEY') ? trim(US005_US009_AI_API_KEY) : '';
    if ($apiKey === '' || $pdfBytes === '' || !function_exists('curl_init')) {
        return null;
    }

    $model = defined('US005_US009_AI_MODEL') && US005_US009_AI_MODEL ? US005_US009_AI_MODEL : 'gemini-flash-lite-latest';
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

    $prompt = "Briefly inspect this university course PDF (filename: {$fileName}, course: {$courseCode}).\n"
        . "Categorize it into EXACTLY ONE of:\n"
        . "- \"ci\" (Course Information / Syllabus / Weekly SLT & Assessment table)\n"
        . "- \"project_specification\" (Project specification, Sprint requirements, Assignment instructions, Proposal rubric/template, or Test/Exam guideline)\n"
        . "- \"tutorial_question\" (Tutorial sheet, lab exercise, sample/past-year exam questions, homework questions)\n"
        . "- \"tutorial_slides\" (Lecture slides, notes, walkthroughs, reference material)\n\n"
        . "Return ONLY valid JSON:\n"
        . '{"category":"project_specification","briefSummary":"1-2 sentence summary","keyRequirements":["Requirement 1","Requirement 2","Requirement 3"],"matchingKeywords":["Sprint 1","Proposal","Project"],"deliverables":[{"title":"Sprint 1: User Account Management","week":6,"explicitDate":"","taskType":"Group Assignment","weight":"7%","guidelineNote":"Firebase auth, user profiles, role personalization; Planning + Execution slides PDF + GitHub"}]}. '
        . "Rules:\n"
        . "- If category is \"tutorial_slides\", deliverables can be [] and keyRequirements can be [].\n"
        . "- If category is \"project_specification\", extract ALL deliverables/sprints/phases with their exact requirements in guidelineNote, and list matchingKeywords (e.g. 'Sprint 1', 'Proposal', 'Assignment 1', 'Project') so they can be attached to matching tasks.\n"
        . "- taskType must be one of 'Individual Assignment', 'Group Assignment', 'Quiz', 'Test', 'Final Exam', 'Optional Tutorial', 'Study Material'.";

    $payload = [
        'contents' => [[
            'role' => 'user',
            'parts' => [
                ['text' => $prompt],
                [
                    'inline_data' => [
                        'mime_type' => 'application/pdf',
                        'data' => base64_encode($pdfBytes),
                    ],
                ],
            ],
        ]],
        'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 1800],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $code < 200 || $code >= 300) {
        error_log("ci_classifyAndSummarizePdfWithGemini HTTP {$code}: " . ($raw ?: $curlErr));
        return null;
    }

    $data = json_decode($raw, true);
    $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if (preg_match('/\{[\s\S]*\}/', $text, $m)) {
        $parsed = json_decode($m[0], true);
        if (is_array($parsed) && isset($parsed['category'])) {
            return $parsed;
        }
    }
    return null;
}

/**
 * Attaches Project Specification summary & key requirements directly onto matching academic_tasks
 * for that subject so guidelines appear inside the task itself.
 */
function ci_attachSpecGuidelinesToTasks(mysqli $conn, int $studentId, int $subjectId, string $fileName, array $specInfo): int
{
    $brief = trim((string) ($specInfo['briefSummary'] ?? ''));
    $reqs = array_values(array_filter(array_map('trim', (array) ($specInfo['keyRequirements'] ?? []))));
    $keywords = array_values(array_filter(array_map('trim', (array) ($specInfo['matchingKeywords'] ?? []))));

    if ($brief === '' && empty($reqs)) {
        return 0;
    }

    $guidelineBlock = "\n\n[Project Specification: {$fileName}]";
    if ($brief !== '') {
        $guidelineBlock .= "\n" . $brief;
    }
    if (!empty($reqs)) {
        $guidelineBlock .= "\nKey Requirements:\n• " . implode("\n• ", array_slice($reqs, 0, 6));
    }

    $sel = mysqli_prepare($conn, 'SELECT taskId, title, description, taskType FROM academic_tasks WHERE studentId = ? AND subjectId = ?');
    mysqli_stmt_bind_param($sel, 'ii', $studentId, $subjectId);
    mysqli_stmt_execute($sel);
    $res = mysqli_stmt_get_result($sel);

    $upd = mysqli_prepare($conn, 'UPDATE academic_tasks SET description = ? WHERE taskId = ?');
    $updated = 0;
    while ($row = mysqli_fetch_assoc($res)) {
        $desc = (string) ($row['description'] ?? '');
        if (strpos($desc, "[Project Specification: {$fileName}]") !== false) {
            continue;
        }
        $haystack = strtolower($row['title'] . ' ' . $desc);
        $matched = false;
        foreach ($keywords as $kw) {
            if ($kw !== '' && stripos($haystack, $kw) !== false) {
                $matched = true;
                break;
            }
        }
        if (!$matched && in_array($row['taskType'], ['Group Assignment', 'Major Project'], true)) {
            $matched = true;
        }
        if ($matched) {
            $newDesc = trim($desc) . $guidelineBlock;
            mysqli_stmt_bind_param($upd, 'si', $newDesc, $row['taskId']);
            if (mysqli_stmt_execute($upd)) {
                $updated++;
            }
        }
    }
    mysqli_stmt_close($upd);
    mysqli_stmt_close($sel);
    return $updated;
}
