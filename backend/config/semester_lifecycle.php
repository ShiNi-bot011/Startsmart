<?php
// backend/config/semester_lifecycle.php
// Manages current semester auto-progression and automatic archiving of past semesters.

/**
 * Returns the academic term row covering $today (or the latest term before/after).
 */
function sem_getCurrentAcademicTerm(mysqli $conn, ?string $today = null): ?array
{
    $today = $today ?: date('Y-m-d');
    $safeToday = mysqli_real_escape_string($conn, $today);

    $res = mysqli_query(
        $conn,
        "SELECT * FROM academic_semesters WHERE '$safeToday' BETWEEN startDate AND endDate ORDER BY startDate DESC LIMIT 1"
    );
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        return $row;
    }

    // Fallback: most recent term whose startDate <= today
    $res2 = mysqli_query(
        $conn,
        "SELECT * FROM academic_semesters WHERE startDate <= '$safeToday' ORDER BY startDate DESC LIMIT 1"
    );
    if ($res2 && ($row2 = mysqli_fetch_assoc($res2))) {
        return $row2;
    }

    return null;
}

/**
 * Checks if the student's recorded academic term has ended (today > endDate).
 * If so, advances currentSemester (+1, max 8) and archives all past semesters' subjects.
 * Returns the student's active semesterNumber (1..8, default 5 = Year 3, Semester 1).
 */
function sem_syncStudentSemester(mysqli $conn, int $studentId): int
{
    $today = date('Y-m-d');
    $stuRes = mysqli_query($conn, "SELECT currentSemester, activeTermStart FROM students WHERE studentId = $studentId LIMIT 1");
    $stu = $stuRes ? mysqli_fetch_assoc($stuRes) : null;
    if (!$stu) {
        return 5;
    }

    $currentSem = (int) ($stu['currentSemester'] ?? 5);
    if ($currentSem < 1 || $currentSem > 8) {
        $currentSem = 5;
    }

    $activeTerm = sem_getCurrentAcademicTerm($conn, $today);
    $recordedStart = $stu['activeTermStart'] ?? null;

    if ($activeTerm) {
        if ($recordedStart === null || $recordedStart === '') {
            // Initialize tracking to current academic term without jumping
            $startEsc = mysqli_real_escape_string($conn, $activeTerm['startDate']);
            mysqli_query($conn, "UPDATE students SET activeTermStart = '$startEsc' WHERE studentId = $studentId");
        } elseif ($activeTerm['startDate'] > $recordedStart) {
            // Count how many terms have passed since recordedStart
            $recEsc = mysqli_real_escape_string($conn, $recordedStart);
            $actEsc = mysqli_real_escape_string($conn, $activeTerm['startDate']);
            $cntRes = mysqli_query(
                $conn,
                "SELECT COUNT(*) AS passed FROM academic_semesters WHERE startDate > '$recEsc' AND startDate <= '$actEsc'"
            );
            $passed = $cntRes ? (int) mysqli_fetch_assoc($cntRes)['passed'] : 1;
            if ($passed > 0) {
                $currentSem = min(8, $currentSem + $passed);
                mysqli_query(
                    $conn,
                    "UPDATE students SET currentSemester = $currentSem, activeTermStart = '$actEsc' WHERE studentId = $studentId"
                );
            }
        }
    }

    // Automatically archive all past semesters (< currentSem) and keep current semester active
    mysqli_query($conn, "UPDATE subjects SET isArchived = 1 WHERE studentId = $studentId AND semesterNumber < $currentSem");
    mysqli_query($conn, "UPDATE subjects SET isArchived = 0 WHERE studentId = $studentId AND semesterNumber = $currentSem");

    return $currentSem;
}

function sem_formatLabel(int $semesterNumber): string
{
    $year = intdiv($semesterNumber - 1, 2) + 1;
    $sem = (($semesterNumber - 1) % 2) + 1;
    return "Year {$year}, Semester {$sem}";
}
