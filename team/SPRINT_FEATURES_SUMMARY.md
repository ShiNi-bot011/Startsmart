# Sprint 2 & 3 Features Summary

## Completed Features

### 1. Database for Student & Profile Enhancements
- Migration file created: `database/migrations/003_student_profile_wrapup_history.sql`
- Enhanced `students` table: matric number, programme, faculty, current semester, avatar accent color, bio, and total XP.
- Enhanced `session_wrapups` table: step completion status (`Done`, `Partly done`, `Parked`), session duration, and fixed XP earned.
- Added `subject_fruits` table: ties session wrap-ups and fruits directly to subjects and tasks to power subject trees and achievements.

### 2. Profile Page for Student (`profile.php`)
- Displays student academic profile, avatar initials with customizable accent color, and matric/programme info.
- Live stats dashboard: Total Tasks, Completed Tasks, Enrolled Subjects, Grown Fruits, and Total Experience Points (XP).
- Editable personal details (name, matric number, programme, faculty, current semester, avatar color, study bio).
- Security section to update account password.

### 3. US013: Complete Session Wrap-up (`session_wrapup.php`)
- Prompts "What did you accomplish?" with an optional reflection note.
- Mandatory selection of step status: `Done`, `Partly done`, or `Parked for later`.
- Fixed XP calculation (20 base XP + 10 XP bonus for Done status; stopping early still counts and never reduces XP).
- Grows a fruit (🍎) on the subject tree.
- Displays summary with the canonical motivation motto: *"Your trees grow with your effort. No wilted leaves, no broken streaks."*
- Unlocks achievements such as "First Fruit" and "Steady Effort" on milestone sessions.
- Graceful error handling (keeps user data on screen upon retry).

### 4. US016: View Task History (`task_history.php`)
- Tabbed subject navigation with task count and semester information.
- Task listing per subject showing completion percentage, number of focus sessions, and date of last activity.
- Deep-dive task view restoring:
  - Checklist progress and state.
  - History of focus sessions and reflections.
  - Fruits grown on tree.
  - Saved AI conversations with chronological message ordering.
- Non-destructive view: viewing history does not modify any state.
