-- Migration 007: Academic Semester Lifecycle & Auto-Archiving
-- Allows admin to define yearly semester start/end dates and auto-advance/archive student semesters.

CREATE TABLE IF NOT EXISTS academic_semesters (
    termId INT AUTO_INCREMENT,
    sessionLabel VARCHAR(30) NOT NULL,
    termNumber TINYINT UNSIGNED NOT NULL,
    startDate DATE NOT NULL,
    endDate DATE NOT NULL,
    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_academic_semesters PRIMARY KEY (termId),
    CONSTRAINT uq_academic_term UNIQUE (sessionLabel, termNumber)
);

-- Seed UTM 2026/2027 Semester I & II
INSERT IGNORE INTO academic_semesters (sessionLabel, termNumber, startDate, endDate) VALUES
('2026/2027', 1, '2026-10-12', '2027-03-21'),
('2026/2027', 2, '2027-03-22', '2027-10-03');

ALTER TABLE students
    ADD COLUMN activeTermStart DATE DEFAULT NULL AFTER currentSemester;

ALTER TABLE subjects
    ADD COLUMN isArchived BOOLEAN NOT NULL DEFAULT FALSE AFTER semesterNumber;
