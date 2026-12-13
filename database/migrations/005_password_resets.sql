-- Run once on an existing database (fresh imports of schema.sql already include this).
CREATE TABLE IF NOT EXISTS password_resets (
    resetId INT AUTO_INCREMENT,
    studentId INT NOT NULL,
    tokenHash CHAR(64) NOT NULL,
    expiresAt DATETIME NOT NULL,
    usedAt DATETIME DEFAULT NULL,
    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_password_resets PRIMARY KEY (resetId),
    CONSTRAINT uq_password_resets_token UNIQUE (tokenHash),
    CONSTRAINT fk_password_resets_students FOREIGN KEY (studentId)
        REFERENCES students(studentId) ON DELETE CASCADE
);
