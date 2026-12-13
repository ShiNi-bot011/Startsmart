-- Run once on an existing database (fresh imports of schema.sql already include this).
ALTER TABLE students
    ADD COLUMN role ENUM('student','admin') NOT NULL DEFAULT 'student' AFTER password;
