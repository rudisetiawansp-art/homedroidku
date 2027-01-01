PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    attempt_key TEXT NOT NULL,
    ip_address TEXT NOT NULL,
    username TEXT NOT NULL COLLATE NOCASE,
    success INTEGER NOT NULL DEFAULT 0 CHECK (success IN (0,1)),
    attempted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_key_time ON login_attempts(attempt_key, attempted_at DESC);
CREATE INDEX IF NOT EXISTS idx_login_attempts_ip_time ON login_attempts(ip_address, attempted_at DESC);

INSERT OR IGNORE INTO schema_migrations(version) VALUES ('006_login_rate_limits');
