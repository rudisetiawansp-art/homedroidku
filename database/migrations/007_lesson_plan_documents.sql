PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS lesson_plan_documents (
    lesson_plan_id INTEGER NOT NULL REFERENCES lesson_plans(id) ON DELETE CASCADE,
    document_id INTEGER NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (lesson_plan_id, document_id)
);
CREATE INDEX IF NOT EXISTS idx_lesson_plan_documents_doc ON lesson_plan_documents(document_id);

INSERT OR IGNORE INTO schema_migrations(version) VALUES ('007_lesson_plan_documents');
