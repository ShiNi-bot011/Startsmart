-- Migration 008: Course Files storage & Sync Audit support
CREATE TABLE IF NOT EXISTS course_files (
    fileId INT AUTO_INCREMENT,
    studentId INT NOT NULL,
    subjectId INT NOT NULL,
    fileName VARCHAR(255) NOT NULL,
    fileRole VARCHAR(30) NOT NULL DEFAULT 'slide',
    storagePath VARCHAR(500) NOT NULL,
    sourceUrl VARCHAR(500) DEFAULT NULL,
    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_course_files PRIMARY KEY (fileId),
    CONSTRAINT fk_cf_students FOREIGN KEY (studentId)
        REFERENCES students(studentId) ON DELETE CASCADE,
    CONSTRAINT fk_cf_subjects FOREIGN KEY (subjectId)
        REFERENCES subjects(subjectId) ON DELETE CASCADE
);
