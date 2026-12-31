<?php
// backend/config/utm_calendar_2026_2027.php
// Official UTM Academic Calendar 2026/2027 (Bachelor, Master & Doctoral)
// Used to map Course Information (CI) Week numbers to real calendar dates and display holidays/weeks.

function utm_academic_weeks_2026_2027(): array
{
    return [
        // Semester I (12 Oct 2026 - 21 Mar 2027)
        ['sem' => 1, 'calWeek' => 1,  'lectureWeek' => 1,  'start' => '2026-10-12', 'end' => '2026-10-18', 'label' => 'Sem I · Week 1 (Lectures)'],
        ['sem' => 1, 'calWeek' => 2,  'lectureWeek' => 2,  'start' => '2026-10-19', 'end' => '2026-10-25', 'label' => 'Sem I · Week 2 (Lectures)'],
        ['sem' => 1, 'calWeek' => 3,  'lectureWeek' => 3,  'start' => '2026-10-26', 'end' => '2026-11-01', 'label' => 'Sem I · Week 3 (Lectures)'],
        ['sem' => 1, 'calWeek' => 4,  'lectureWeek' => 4,  'start' => '2026-11-02', 'end' => '2026-11-08', 'label' => 'Sem I · Week 4 (Lectures)'],
        ['sem' => 1, 'calWeek' => 5,  'lectureWeek' => 5,  'start' => '2026-11-09', 'end' => '2026-11-15', 'label' => 'Sem I · Week 5 (Lectures)'],
        ['sem' => 1, 'calWeek' => 6,  'lectureWeek' => 6,  'start' => '2026-11-16', 'end' => '2026-11-22', 'label' => 'Sem I · Week 6 (Lectures)'],
        ['sem' => 1, 'calWeek' => 7,  'lectureWeek' => 7,  'start' => '2026-11-23', 'end' => '2026-11-29', 'label' => 'Sem I · Week 7 (Lectures)'],
        ['sem' => 1, 'calWeek' => 8,  'lectureWeek' => null, 'start' => '2026-11-30', 'end' => '2026-12-06', 'label' => 'Sem I · Mid-Semester Break'],
        ['sem' => 1, 'calWeek' => 9,  'lectureWeek' => 8,  'start' => '2026-12-07', 'end' => '2026-12-13', 'label' => 'Sem I · Week 9 / Lec Wk 8'],
        ['sem' => 1, 'calWeek' => 10, 'lectureWeek' => 9,  'start' => '2026-12-14', 'end' => '2026-12-20', 'label' => 'Sem I · Week 10 / Lec Wk 9'],
        ['sem' => 1, 'calWeek' => 11, 'lectureWeek' => 10, 'start' => '2026-12-21', 'end' => '2026-12-27', 'label' => 'Sem I · Week 11 / Lec Wk 10'],
        ['sem' => 1, 'calWeek' => 12, 'lectureWeek' => 11, 'start' => '2026-12-28', 'end' => '2027-01-03', 'label' => 'Sem I · Week 12 / Lec Wk 11'],
        ['sem' => 1, 'calWeek' => 13, 'lectureWeek' => 12, 'start' => '2027-01-04', 'end' => '2027-01-10', 'label' => 'Sem I · Week 13 / Lec Wk 12'],
        ['sem' => 1, 'calWeek' => 14, 'lectureWeek' => 13, 'start' => '2027-01-11', 'end' => '2027-01-17', 'label' => 'Sem I · Week 14 / Lec Wk 13'],
        ['sem' => 1, 'calWeek' => 15, 'lectureWeek' => 14, 'start' => '2027-01-18', 'end' => '2027-01-24', 'label' => 'Sem I · Week 15 / Lec Wk 14'],
        ['sem' => 1, 'calWeek' => 16, 'lectureWeek' => null, 'start' => '2027-01-25', 'end' => '2027-01-30', 'label' => 'Sem I · Revision Period'],
        ['sem' => 1, 'calWeek' => 17, 'lectureWeek' => null, 'start' => '2027-01-31', 'end' => '2027-02-07', 'label' => 'Sem I · Final Exam (Wk 1)'],
        ['sem' => 1, 'calWeek' => 18, 'lectureWeek' => null, 'start' => '2027-02-08', 'end' => '2027-02-14', 'label' => 'Sem I · Final Exam (Wk 2)'],
        ['sem' => 1, 'calWeek' => 19, 'lectureWeek' => null, 'start' => '2027-02-15', 'end' => '2027-02-19', 'label' => 'Sem I · Final Exam (End)'],
        // Semester II (22 Mar 2027 - 3 Oct 2027)
        ['sem' => 2, 'calWeek' => 24, 'lectureWeek' => 1,  'start' => '2027-03-22', 'end' => '2027-03-28', 'label' => 'Sem II · Week 1 (Lectures)'],
        ['sem' => 2, 'calWeek' => 25, 'lectureWeek' => 2,  'start' => '2027-03-29', 'end' => '2027-04-04', 'label' => 'Sem II · Week 2 (Lectures)'],
        ['sem' => 2, 'calWeek' => 26, 'lectureWeek' => 3,  'start' => '2027-04-05', 'end' => '2027-04-11', 'label' => 'Sem II · Week 3 (Lectures)'],
        ['sem' => 2, 'calWeek' => 27, 'lectureWeek' => 4,  'start' => '2027-04-12', 'end' => '2027-04-18', 'label' => 'Sem II · Week 4 (Lectures)'],
        ['sem' => 2, 'calWeek' => 28, 'lectureWeek' => 5,  'start' => '2027-04-19', 'end' => '2027-04-25', 'label' => 'Sem II · Week 5 (Lectures)'],
        ['sem' => 2, 'calWeek' => 29, 'lectureWeek' => 6,  'start' => '2027-04-26', 'end' => '2027-05-02', 'label' => 'Sem II · Week 6 (Lectures)'],
        ['sem' => 2, 'calWeek' => 30, 'lectureWeek' => 7,  'start' => '2027-05-03', 'end' => '2027-05-09', 'label' => 'Sem II · Week 7 (Lectures)'],
        ['sem' => 2, 'calWeek' => 31, 'lectureWeek' => 8,  'start' => '2027-05-10', 'end' => '2027-05-16', 'label' => 'Sem II · Week 8 (Lectures)'],
        ['sem' => 2, 'calWeek' => 32, 'lectureWeek' => null, 'start' => '2027-05-17', 'end' => '2027-05-23', 'label' => 'Sem II · Mid-Semester Break'],
        ['sem' => 2, 'calWeek' => 33, 'lectureWeek' => 9,  'start' => '2027-05-24', 'end' => '2027-05-30', 'label' => 'Sem II · Week 9 (Lectures)'],
        ['sem' => 2, 'calWeek' => 34, 'lectureWeek' => 10, 'start' => '2027-05-31', 'end' => '2027-06-06', 'label' => 'Sem II · Week 10 (Lectures)'],
        ['sem' => 2, 'calWeek' => 35, 'lectureWeek' => 11, 'start' => '2027-06-07', 'end' => '2027-06-13', 'label' => 'Sem II · Week 11 (Lectures)'],
        ['sem' => 2, 'calWeek' => 36, 'lectureWeek' => 12, 'start' => '2027-06-14', 'end' => '2027-06-20', 'label' => 'Sem II · Week 12 (Lectures)'],
        ['sem' => 2, 'calWeek' => 37, 'lectureWeek' => 13, 'start' => '2027-06-21', 'end' => '2027-06-27', 'label' => 'Sem II · Week 13 (Lectures)'],
        ['sem' => 2, 'calWeek' => 38, 'lectureWeek' => 14, 'start' => '2027-06-28', 'end' => '2027-07-04', 'label' => 'Sem II · Week 14 (Lectures)'],
        ['sem' => 2, 'calWeek' => 39, 'lectureWeek' => null, 'start' => '2027-07-05', 'end' => '2027-07-11', 'label' => 'Sem II · Revision Period'],
        ['sem' => 2, 'calWeek' => 40, 'lectureWeek' => null, 'start' => '2027-07-12', 'end' => '2027-07-18', 'label' => 'Sem II · Final Exam (Wk 1)'],
        ['sem' => 2, 'calWeek' => 41, 'lectureWeek' => null, 'start' => '2027-07-19', 'end' => '2027-07-25', 'label' => 'Sem II · Final Exam (Wk 2)'],
    ];
}

function utm_public_holidays_2026_2027(): array
{
    return [
        '2026-11-08' => 'Deepavali',
        '2026-11-09' => 'Deepavali (Replacement)',
        '2026-12-25' => 'Christmas Day',
        '2027-01-01' => 'New Year\'s Day (KL)',
        '2027-01-22' => 'Thaipusam (Johor)',
        '2027-02-01' => 'Federal Territory Day (KL)',
        '2027-02-06' => 'Chinese New Year',
        '2027-02-07' => 'Chinese New Year',
        '2027-02-08' => 'CNY & Awal Ramadhan',
        '2027-02-24' => 'Nuzul Al-Quran (KL)',
        '2027-03-10' => 'Eidul Fitri',
        '2027-03-11' => 'Eidul Fitri',
        '2027-03-23' => 'Sultan Johor\'s Birthday',
        '2027-05-01' => 'Labour Day',
        '2027-05-17' => 'Eidul Adha',
        '2027-05-20' => 'Wesak Day',
        '2027-06-06' => 'Awal Muharram (Johor)',
        '2027-06-07' => 'YDP Agong\'s Birthday',
        '2027-07-10' => 'Hol Almarhum Sultan Iskandar',
        '2027-08-15' => 'Prophet Muhammad\'s Birthday',
        '2027-08-16' => 'Prophet Muhammad\'s Birthday',
        '2027-08-31' => 'Merdeka Day',
        '2027-09-16' => 'Malaysia Day',
    ];
}

/**
 * Resolves a Course Information week number (1..14) to the Friday of that UTM academic week.
 * When $usesLectureWeeks is true (e.g. CI lists Weeks 1..7, MID-SEM BREAK, Weeks 8..14),
 * Week 8 maps to Calendar Week 9 (2026-12-07..13) instead of Mid-Sem Break.
 */
function utm_resolve_week_to_friday(int $weekNum, int $sem = 1, bool $usesLectureWeeks = true): ?string
{
    foreach (utm_academic_weeks_2026_2027() as $w) {
        if ($w['sem'] !== $sem) {
            continue;
        }
        $match = $usesLectureWeeks ? ($w['lectureWeek'] === $weekNum) : ($w['calWeek'] === $weekNum);
        if ($match) {
            // Return Friday of that Monday-Sunday week (start + 4 days)
            $dt = new DateTime($w['start']);
            $dt->modify('+4 days');
            return $dt->format('Y-m-d');
        }
    }
    return null;
}

function utm_week_for_date(string $ymd): ?array
{
    foreach (utm_academic_weeks_2026_2027() as $w) {
        if ($ymd >= $w['start'] && $ymd <= $w['end']) {
            return $w;
        }
    }
    return null;
}
