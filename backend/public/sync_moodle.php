<?php
session_start();
include '../config/database.php';
include '../config/ci_parser.php';
include '../config/semester_lifecycle.php';

// Allow Chrome Extension requests with session cookies from localhost or chrome-extension://
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (strpos($origin, 'chrome-extension://') === 0 || preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#', $origin)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['studentId'])) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'error' => 'Not logged into StartSmart. Please log in at StartSmart first, then click Sync again.'
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);

if (!is_array($payload) || !isset($payload['courses']) || !is_array($payload['courses'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid payload: expected courses array.']);
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$semesterNumber = sem_syncStudentSemester($conn, $studentId);

$coursesSynced = 0;
$tasksSynced = 0;
$filesSaved = 0;
$missingCiCourses = [];
$subjectsAudit = [];

try {
    mysqli_begin_transaction($conn);

    $subjectLookup = mysqli_prepare(
        $conn,
        'SELECT subjectId FROM subjects WHERE studentId = ? AND semesterNumber = ? AND (subjectCode = ? OR subjectName = ?) LIMIT 1'
    );
    $subjectInsert = mysqli_prepare(
        $conn,
        'INSERT INTO subjects (studentId, subjectName, subjectCode, semesterNumber) VALUES (?, ?, ?, ?)'
    );
    $taskUpsert = mysqli_prepare(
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

    foreach ($payload['courses'] as $course) {
        $code = substr(trim((string) ($course['code'] ?? '')), 0, 20);
        $name = substr(trim((string) ($course['name'] ?? $code)), 0, 100);
        if ($name === '') {
            continue;
        }

        $subjectId = null;
        mysqli_stmt_bind_param($subjectLookup, 'iiss', $studentId, $semesterNumber, $code, $name);
        mysqli_stmt_execute($subjectLookup);
        mysqli_stmt_store_result($subjectLookup);
        if (mysqli_stmt_num_rows($subjectLookup) > 0) {
            mysqli_stmt_bind_result($subjectLookup, $subjectId);
            mysqli_stmt_fetch($subjectLookup);
        }
        mysqli_stmt_free_result($subjectLookup);

        if ($subjectId === null) {
            mysqli_stmt_bind_param($subjectInsert, 'issi', $studentId, $name, $code, $semesterNumber);
            mysqli_stmt_execute($subjectInsert);
            $subjectId = mysqli_insert_id($conn);
        }
        $coursesSynced++;

        $tasks = is_array($course['tasks'] ?? null) ? $course['tasks'] : [];
        $auditTasks = [];
        $auditPdfs = [];
        foreach ($tasks as $t) {
            $title = substr(trim((string) ($t['title'] ?? '')), 0, 150);
            $uid = substr(trim((string) ($t['uid'] ?? '')), 0, 255);
            if ($title === '' || $uid === '') {
                continue;
            }

            $description = trim((string) ($t['description'] ?? ''));
            $allowedTypes = [
                'Individual Assignment', 'Group Assignment', 'Quiz', 'Test',
                'Final Exam', 'Optional Tutorial', 'Study Material',
                'General', 'Exam Prep', 'Major Project'
            ];
            $taskType = in_array(($t['taskType'] ?? 'Individual Assignment'), $allowedTypes, true)
                ? $t['taskType']
                : 'Individual Assignment';
            $dueDate = trim((string) ($t['dueDate'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
                $dueDate = null;
            }

            mysqli_stmt_bind_param(
                $taskUpsert,
                'iisssss',
                $studentId,
                $subjectId,
                $title,
                $description,
                $taskType,
                $dueDate,
                $uid
            );
            mysqli_stmt_execute($taskUpsert);
            $tasksSynced++;
            $auditTasks[] = $title . ($dueDate ? " ({$dueDate})" : '');
        }

        // Save uploaded course PDFs/XLSX (CI, Requirement Guidelines, Slides, Tutorials) into storage/course_files
        $uploadedFiles = is_array($course['uploadedFiles'] ?? null) ? $course['uploadedFiles'] : [];
        $storageDir = __DIR__ . "/../storage/course_files/{$studentId}/{$subjectId}";
        if (!empty($uploadedFiles) && !is_dir($storageDir)) {
            @mkdir($storageDir, 0775, true);
        }
        foreach ($uploadedFiles as $uf) {
            $fName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) ($uf['fileName'] ?? 'document.pdf')));
            $fRole = in_array(($uf['fileRole'] ?? 'slide'), ['ci', 'guideline', 'tutorial', 'slide'], true)
                ? $uf['fileRole']
                : 'slide';
            $fUrl = substr(trim((string) ($uf['sourceUrl'] ?? '')), 0, 500);
            $fB64 = (string) ($uf['base64'] ?? '');
            if ($fName === '' || $fB64 === '') {
                continue;
            }
            $fBytes = base64_decode($fB64, true);
            if ($fBytes === false || strlen($fBytes) === 0) {
                continue;
            }
            $destPath = $storageDir . '/' . $fName;
            if (file_put_contents($destPath, $fBytes) !== false) {
                $relPath = "storage/course_files/{$studentId}/{$subjectId}/{$fName}";
                $chkCf = mysqli_prepare($conn, 'SELECT fileId FROM course_files WHERE studentId = ? AND subjectId = ? AND fileName = ? LIMIT 1');
                mysqli_stmt_bind_param($chkCf, 'iis', $studentId, $subjectId, $fName);
                mysqli_stmt_execute($chkCf);
                mysqli_stmt_store_result($chkCf);
                $existsCf = mysqli_stmt_num_rows($chkCf) > 0;
                mysqli_stmt_close($chkCf);

                if (!$existsCf) {
                    // Use Gemini LLM to briefly inspect every newly uploaded PDF and categorize it accurately
                    $pdfInsight = null;
                    if (strtolower(pathinfo($fName, PATHINFO_EXTENSION)) === 'pdf') {
                        $pdfInsight = ci_classifyAndSummarizePdfWithGemini($fBytes, $fName, $code);
                        if ($pdfInsight !== null) {
                            $cat = $pdfInsight['category'] ?? '';
                            if ($cat === 'ci') {
                                $fRole = 'ci';
                            } elseif ($cat === 'project_specification') {
                                $fRole = 'guideline';
                            } elseif ($cat === 'tutorial_question') {
                                $fRole = 'tutorial';
                            } elseif ($cat === 'tutorial_slides') {
                                $fRole = 'slide';
                            }
                        }
                    }

                    $insCf = mysqli_prepare($conn, 'INSERT INTO course_files (studentId, subjectId, fileName, fileRole, storagePath, sourceUrl) VALUES (?, ?, ?, ?, ?, ?)');
                    mysqli_stmt_bind_param($insCf, 'iissss', $studentId, $subjectId, $fName, $fRole, $relPath, $fUrl);
                    mysqli_stmt_execute($insCf);
                    mysqli_stmt_close($insCf);

                    // Extract deliverables & attach Project Specification guidelines directly onto matching tasks
                    if ($pdfInsight !== null) {
                        $cat = $pdfInsight['category'] ?? '';
                        if ($cat === 'ci') {
                            $docExtracted = ci_extractWithGemini($fBytes, '');
                            if ($docExtracted !== null && !empty($docExtracted['milestones'])) {
                                $tasksSynced += ci_saveMilestones($conn, $studentId, $subjectId, $code, $docExtracted, $semesterNumber);
                            }
                        } elseif (!empty($pdfInsight['deliverables'])) {
                            $tasksSynced += ci_saveMilestones($conn, $studentId, $subjectId, $code, [
                                'usesLectureWeeks' => true,
                                'marksSummary' => '',
                                'milestones' => $pdfInsight['deliverables'],
                            ], $semesterNumber);
                        }
                        if ($cat === 'project_specification') {
                            ci_attachSpecGuidelinesToTasks($conn, $studentId, $subjectId, $fName, $pdfInsight);
                        }
                    }
                }
                $filesSaved++;
                $auditPdfs[] = "[{$fRole}] {$fName}";
            }
        }

        // If the extension fetched a Course Information PDF or XLSX for this course, extract its milestones & marks %
        $ciBase64 = trim((string) ($course['courseInfoFileBase64'] ?? $course['courseInfoPdfBase64'] ?? ''));
        $ciExt = strtolower(trim((string) ($course['courseInfoExt'] ?? 'pdf')));
        $ciSavedForCourse = 0;
        if ($ciBase64 !== '') {
            $fileBytes = base64_decode($ciBase64, true);
            if ($fileBytes !== false && strlen($fileBytes) > 0) {
                $extracted = null;
                if ($ciExt === 'xlsx') {
                    $xlsxText = ci_extractTextFromXlsx($fileBytes);
                    if ($xlsxText !== '') {
                        $extracted = ci_extractWithGemini(null, $xlsxText) ?: ci_extractFromTextFallback($xlsxText);
                    }
                } else {
                    $extracted = ci_extractWithGemini($fileBytes, '');
                }
                if ($extracted !== null && !empty($extracted['milestones'])) {
                    $ciSavedForCourse = ci_saveMilestones($conn, $studentId, $subjectId, $code, $extracted, $semesterNumber);
                    $tasksSynced += $ciSavedForCourse;
                }
            }
        }
        if ($ciSavedForCourse === 0) {
            $missingCiCourses[] = $code !== '' ? $code : $name;
        }
        $subjectsAudit[] = [
            'code' => $code ?: $name,
            'name' => $name,
            'tasksCount' => count($auditTasks),
            'tasks' => array_slice($auditTasks, 0, 12),
            'pdfsCount' => count($auditPdfs),
            'pdfs' => $auditPdfs,
            'missingCi' => $ciSavedForCourse === 0,
        ];

        // Human-like full page snapshot pass via Gemini (catches announcements, steps, Padlets, informal dates)
        $pageSnapshotText = trim((string) ($course['pageSnapshotText'] ?? ''));
        if ($pageSnapshotText !== '') {
            $aiItems = moodle_extractFromPageSnapshotWithGemini($code, $name, $pageSnapshotText);
            foreach ($aiItems as $item) {
                $aiTitle = substr(trim((string) ($item['title'] ?? '')), 0, 150);
                if ($aiTitle === '') {
                    continue;
                }
                $aiPrefix = $code !== '' ? "{$code}: " : '';
                $fullAiTitle = substr($aiPrefix . $aiTitle, 0, 150);
                $aiDesc = trim((string) ($item['details'] ?? 'Extracted from Moodle course page'));
                $aiType = in_array(($item['taskType'] ?? 'General'), ['General', 'Exam Prep', 'Major Project'], true)
                    ? $item['taskType']
                    : 'General';
                $aiDue = trim((string) ($item['dueDate'] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $aiDue)) {
                    $aiDue = null;
                }
                $aiUid = 'moodle-snap-' . $subjectId . '-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($aiTitle));

                mysqli_stmt_bind_param($taskUpsert, 'iisssss', $studentId, $subjectId, $fullAiTitle, $aiDesc, $aiType, $aiDue, $aiUid);
                mysqli_stmt_execute($taskUpsert);
                $tasksSynced++;
            }
        }
    }

    mysqli_stmt_close($subjectLookup);
    mysqli_stmt_close($subjectInsert);
    mysqli_stmt_close($taskUpsert);

    mysqli_commit($conn);

    echo json_encode([
        'ok' => true,
        'coursesSynced' => $coursesSynced,
        'tasksSynced' => $tasksSynced,
        'filesSaved' => $filesSaved,
        'missingCiCourses' => $missingCiCourses,
        'subjectsAudit' => $subjectsAudit,
    ]);
} catch (Throwable $e) {
    mysqli_rollback($conn);
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Failed to save synced Moodle data: ' . $e->getMessage(),
    ]);
}
