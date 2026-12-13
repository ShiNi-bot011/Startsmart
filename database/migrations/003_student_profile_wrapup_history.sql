-- =====================================================================
-- Migration 003: Student Profile fields, Session Wrap-up & Fruits/XP support
-- Aligned with StartSmart AI SRS: US013, US014, US016 & Student Profile
-- =====================================================================

-- 1. Enhance students table for Student Profile
ALTER TABLE students
    ADD COLUMN matricNumber VARCHAR(20) DEFAULT NULL AFTER name,
    ADD COLUMN programme VARCHAR(100) DEFAULT NULL AFTER matricNumber,
    ADD COLUMN faculty VARCHAR(100) DEFAULT 'Faculty of Computing' AFTER programme,
    ADD COLUMN currentSemester TINYINT UNSIGNED DEFAULT 1 AFTER faculty,
    ADD COLUMN avatarColor VARCHAR(20) DEFAULT '#5b4fe9' AFTER currentSemester,
    ADD COLUMN bio TEXT DEFAULT NULL AFTER avatarColor,
    ADD COLUMN totalXp INT NOT NULL DEFAULT 0 AFTER bio;

-- 2. Enhance session_wrapups table for US013
-- US013 requires: step/task completion status ('Done', 'Partly done', 'Parked'), reflection note, XP earned, fruit added
ALTER TABLE session_wrapups
    ADD COLUMN stepStatus VARCHAR(50) NOT NULL DEFAULT 'Done' AFTER reflection,
    ADD COLUMN xpEarned INT NOT NULL DEFAULT 20 AFTER stepStatus,
    ADD COLUMN sessionLengthMinutes INT NOT NULL DEFAULT 25 AFTER xpEarned,
    ADD COLUMN fruitType VARCHAR(50) NOT NULL DEFAULT 'apple' AFTER sessionLengthMinutes;

-- 3. Tree fruits table for Subject Tree tracking (US013 & US014)
CREATE TABLE IF NOT EXISTS subject_fruits (
    fruitId INT AUTO_INCREMENT,
    studentId INT NOT NULL,
    subjectId INT NOT NULL,
    taskId INT DEFAULT NULL,
    sessionId INT DEFAULT NULL,
    wrapUpId INT DEFAULT NULL,
    fruitType VARCHAR(50) NOT NULL DEFAULT 'apple',
    sessionLengthMinutes INT NOT NULL DEFAULT 25,
    note TEXT DEFAULT NULL,
    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_subject_fruits PRIMARY KEY (fruitId),
    CONSTRAINT fk_fruits_students FOREIGN KEY (studentId)
        REFERENCES students(studentId) ON DELETE CASCADE,
    CONSTRAINT fk_fruits_subjects FOREIGN KEY (subjectId)
        REFERENCES subjects(subjectId) ON DELETE CASCADE,
    CONSTRAINT fk_fruits_tasks FOREIGN KEY (taskId)
        REFERENCES academic_tasks(taskId) ON DELETE SET NULL,
    CONSTRAINT fk_fruits_sessions FOREIGN KEY (sessionId)
        REFERENCES focus_sessions(sessionId) ON DELETE SET NULL
);
