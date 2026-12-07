-- Run once on an existing database (fresh imports of schema.sql already include this).
-- A checklist is a draft until the student accepts it (US007).
ALTER TABLE checklists
    ADD COLUMN isAccepted BOOLEAN NOT NULL DEFAULT FALSE AFTER taskId;
