PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS ai_usage_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    workspace TEXT NOT NULL CHECK (workspace IN ('teaching','bakery')),
    feature_key TEXT NOT NULL,
    provider_key TEXT NOT NULL,
    model_key TEXT,
    status TEXT NOT NULL CHECK (status IN ('success','error','blocked')),
    input_chars INTEGER NOT NULL DEFAULT 0 CHECK (input_chars >= 0),
    output_chars INTEGER NOT NULL DEFAULT 0 CHECK (output_chars >= 0),
    duration_ms INTEGER CHECK (duration_ms IS NULL OR duration_ms >= 0),
    error_code TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_ai_usage_user_date ON ai_usage_logs(user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_ai_usage_workspace_date ON ai_usage_logs(workspace, created_at DESC);

INSERT OR IGNORE INTO schema_migrations(version) VALUES ('005_ai');
