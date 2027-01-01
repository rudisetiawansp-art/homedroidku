PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS academic_periods (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    label TEXT NOT NULL,
    academic_year TEXT NOT NULL,
    semester TEXT NOT NULL CHECK (semester IN ('ganjil','genap','antara')),
    starts_on TEXT,
    ends_on TEXT,
    is_active INTEGER NOT NULL DEFAULT 0 CHECK (is_active IN (0,1)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(owner_user_id, academic_year, semester),
    CHECK (ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on)
);
CREATE INDEX IF NOT EXISTS idx_academic_period_owner ON academic_periods(owner_user_id, is_active);

CREATE TABLE IF NOT EXISTS subjects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    name TEXT NOT NULL,
    code TEXT,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(owner_user_id, name)
);

CREATE TABLE IF NOT EXISTS classes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    name TEXT NOT NULL,
    grade_level TEXT,
    academic_year TEXT,
    notes TEXT,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(owner_user_id, name, academic_year)
);

CREATE TABLE IF NOT EXISTS teaching_schedules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    academic_period_id INTEGER REFERENCES academic_periods(id) ON DELETE RESTRICT,
    subject_id INTEGER NOT NULL REFERENCES subjects(id) ON DELETE RESTRICT,
    class_id INTEGER NOT NULL REFERENCES classes(id) ON DELETE RESTRICT,
    weekday INTEGER NOT NULL CHECK (weekday BETWEEN 1 AND 7),
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    room TEXT,
    notes TEXT,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (end_time > start_time)
);
CREATE INDEX IF NOT EXISTS idx_teaching_schedule_owner_day ON teaching_schedules(owner_user_id, weekday, start_time);

CREATE TABLE IF NOT EXISTS lesson_plans (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    academic_period_id INTEGER REFERENCES academic_periods(id) ON DELETE SET NULL,
    teaching_schedule_id INTEGER REFERENCES teaching_schedules(id) ON DELETE SET NULL,
    subject_id INTEGER REFERENCES subjects(id) ON DELETE SET NULL,
    class_id INTEGER REFERENCES classes(id) ON DELETE SET NULL,
    plan_date TEXT,
    title TEXT NOT NULL,
    topic TEXT,
    learning_objectives TEXT,
    learning_materials TEXT,
    learning_activities TEXT,
    assessment_plan TEXT,
    reflection TEXT,
    status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','ready','used','archived')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_lesson_plans_owner_date ON lesson_plans(owner_user_id, plan_date DESC);
CREATE INDEX IF NOT EXISTS idx_lesson_plans_subject_class ON lesson_plans(subject_id, class_id);

CREATE TABLE IF NOT EXISTS teaching_journals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    lesson_plan_id INTEGER REFERENCES lesson_plans(id) ON DELETE SET NULL,
    teaching_date TEXT NOT NULL,
    actual_topic TEXT,
    implementation_notes TEXT,
    learning_outcomes TEXT,
    reflection TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_teaching_journals_owner_date ON teaching_journals(owner_user_id, teaching_date DESC);

INSERT OR IGNORE INTO schema_migrations(version) VALUES ('002_teaching');
