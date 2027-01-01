PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS ingredients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE COLLATE NOCASE,
    base_unit TEXT NOT NULL,
    minimum_stock_milli INTEGER NOT NULL DEFAULT 0 CHECK (minimum_stock_milli >= 0),
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS recipes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
    version_no INTEGER NOT NULL DEFAULT 1 CHECK (version_no > 0),
    name TEXT NOT NULL,
    output_quantity_milli INTEGER NOT NULL DEFAULT 1000 CHECK (output_quantity_milli > 0),
    instructions TEXT,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
    created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(product_id, version_no)
);
CREATE INDEX IF NOT EXISTS idx_recipes_product_active ON recipes(product_id, is_active);

CREATE TABLE IF NOT EXISTS recipe_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    recipe_id INTEGER NOT NULL REFERENCES recipes(id) ON DELETE CASCADE,
    ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT,
    quantity_milli INTEGER NOT NULL CHECK (quantity_milli > 0),
    notes TEXT,
    UNIQUE(recipe_id, ingredient_id)
);

CREATE TABLE IF NOT EXISTS ingredient_purchases (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    purchase_no TEXT NOT NULL UNIQUE,
    supplier_name TEXT,
    purchased_at TEXT NOT NULL,
    notes TEXT,
    status TEXT NOT NULL DEFAULT 'received' CHECK (status IN ('draft','received','cancelled')),
    created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_ingredient_purchases_date ON ingredient_purchases(purchased_at DESC);

CREATE TABLE IF NOT EXISTS purchase_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    purchase_id INTEGER NOT NULL REFERENCES ingredient_purchases(id) ON DELETE RESTRICT,
    ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT,
    quantity_milli INTEGER NOT NULL CHECK (quantity_milli > 0),
    unit_cost INTEGER NOT NULL CHECK (unit_cost >= 0),
    line_total INTEGER NOT NULL CHECK (line_total >= 0),
    notes TEXT
);
CREATE INDEX IF NOT EXISTS idx_purchase_items_purchase ON purchase_items(purchase_id);

CREATE TABLE IF NOT EXISTS ingredient_purchase_payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    purchase_id INTEGER NOT NULL REFERENCES ingredient_purchases(id) ON DELETE RESTRICT,
    amount INTEGER NOT NULL CHECK (amount > 0),
    payment_method TEXT NOT NULL CHECK (payment_method IN ('cash','transfer','qris','other')),
    paid_at TEXT NOT NULL,
    reference_note TEXT,
    status TEXT NOT NULL DEFAULT 'valid' CHECK (status IN ('valid','voided')),
    void_reason TEXT,
    paid_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_purchase_payments_purchase_date ON ingredient_purchase_payments(purchase_id, paid_at);

CREATE TABLE IF NOT EXISTS production_consumptions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    production_task_id INTEGER NOT NULL REFERENCES production_tasks(id) ON DELETE RESTRICT,
    ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT,
    quantity_used_milli INTEGER NOT NULL CHECK (quantity_used_milli > 0),
    unit_cost_snapshot INTEGER NOT NULL CHECK (unit_cost_snapshot >= 0),
    total_cost INTEGER NOT NULL CHECK (total_cost >= 0),
    recorded_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    recorded_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_production_consumptions_task ON production_consumptions(production_task_id);

CREATE TABLE IF NOT EXISTS stock_movements (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT,
    movement_type TEXT NOT NULL CHECK (movement_type IN ('purchase_in','production_out','adjustment_in','adjustment_out','waste_out','return_in')),
    quantity_delta_milli INTEGER NOT NULL CHECK (quantity_delta_milli <> 0),
    source_key TEXT NOT NULL UNIQUE,
    unit_cost_snapshot INTEGER CHECK (unit_cost_snapshot IS NULL OR unit_cost_snapshot >= 0),
    source_type TEXT NOT NULL,
    source_id INTEGER,
    reason TEXT,
    created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK ((movement_type IN ('purchase_in','adjustment_in','return_in') AND quantity_delta_milli > 0) OR (movement_type IN ('production_out','adjustment_out','waste_out') AND quantity_delta_milli < 0))
);
CREATE INDEX IF NOT EXISTS idx_stock_movements_ingredient_date ON stock_movements(ingredient_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_stock_movements_source ON stock_movements(source_type, source_id);

CREATE TABLE IF NOT EXISTS expenses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expense_date TEXT NOT NULL,
    category TEXT NOT NULL,
    description TEXT NOT NULL,
    amount INTEGER NOT NULL CHECK (amount > 0),
    payment_method TEXT NOT NULL CHECK (payment_method IN ('cash','transfer','qris','other')),
    paid_at TEXT NOT NULL,
    notes TEXT,
    created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_expenses_date_category ON expenses(expense_date, category);

CREATE TABLE IF NOT EXISTS cash_transactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    source_key TEXT NOT NULL UNIQUE,
    direction TEXT NOT NULL CHECK (direction IN ('in','out')),
    category TEXT NOT NULL,
    source_type TEXT NOT NULL,
    source_id INTEGER NOT NULL,
    amount INTEGER NOT NULL CHECK (amount > 0),
    payment_method TEXT NOT NULL CHECK (payment_method IN ('cash','transfer','qris','other')),
    occurred_at TEXT NOT NULL,
    description TEXT,
    created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cash_transactions_date_direction ON cash_transactions(occurred_at, direction);
CREATE INDEX IF NOT EXISTS idx_cash_transactions_category ON cash_transactions(category, occurred_at);

INSERT OR IGNORE INTO schema_migrations(version) VALUES ('004_bakery_inventory_finance');
