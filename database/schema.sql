PRAGMA foreign_keys = ON;
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL,
    email TEXT NOT NULL COLLATE NOCASE UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL CHECK(role IN ('utilisateur','gestionnaire','administrateur')),
    is_active INTEGER NOT NULL DEFAULT 1 CHECK(is_active IN (0,1)),
    email_verified_at TEXT NULL,
    pending_email TEXT NULL COLLATE NOCASE,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS email_verifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    target_email TEXT NOT NULL COLLATE NOCASE,
    purpose TEXT NOT NULL CHECK(purpose IN ('register', 'change_email')),
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL COLLATE NOCASE UNIQUE, is_active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS medicines (
 id INTEGER PRIMARY KEY AUTOINCREMENT, 
 code TEXT NOT NULL COLLATE NOCASE UNIQUE, 
 name TEXT NOT NULL,
 active_ingredient TEXT, 
 strength TEXT, 
 dosage_form TEXT NOT NULL, 
 prescription_required INTEGER NOT NULL DEFAULT 0 CHECK(prescription_required IN (0,1)),
 base_unit TEXT NOT NULL, 
 category_id INTEGER REFERENCES categories(id) ON DELETE SET NULL,
 alert_threshold INTEGER NOT NULL DEFAULT 0 CHECK(alert_threshold >= 0), 
 is_active INTEGER NOT NULL DEFAULT 1 CHECK(is_active IN (0,1)),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, 
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS medicine_packagings (
 id INTEGER PRIMARY KEY AUTOINCREMENT, 
 medicine_id INTEGER NOT NULL REFERENCES medicines(id) ON DELETE RESTRICT,
 label TEXT NOT NULL, 
 units_per_pack INTEGER NOT NULL CHECK(units_per_pack > 0), 
 price_ar INTEGER NOT NULL CHECK(price_ar >= 0),
 is_active INTEGER NOT NULL DEFAULT 1 CHECK(is_active IN (0,1)), 
 UNIQUE(medicine_id,label)
);
CREATE TABLE IF NOT EXISTS customers (
 id INTEGER PRIMARY KEY AUTOINCREMENT, 
 full_name TEXT NOT NULL, 
 contact TEXT NOT NULL, 
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
CREATE TABLE IF NOT EXISTS import_batches (
 id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL CHECK(kind IN ('initial','restock')), filename TEXT NOT NULL,
 imported_by INTEGER NOT NULL REFERENCES users(id), imported_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 rows_ok INTEGER NOT NULL DEFAULT 0, rows_error INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS orders (
 id INTEGER PRIMARY KEY AUTOINCREMENT, 
 created_by INTEGER NOT NULL REFERENCES users(id), 
 customer_id INTEGER REFERENCES customers(id) ON DELETE RESTRICT,
 total_ar INTEGER NOT NULL CHECK(total_ar >= 0), 
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 status TEXT NOT NULL DEFAULT 'draft' CHECK(status IN ('draft', 'validated', 'delivered', 'cancelled'))
);
CREATE TABLE IF NOT EXISTS order_lines (
 id INTEGER PRIMARY KEY AUTOINCREMENT, 
 orders_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
 medicine_id INTEGER NOT NULL REFERENCES medicines(id) ON DELETE RESTRICT, 
 packaging_id INTEGER REFERENCES medicine_packagings(id) ON DELETE SET NULL,
 medicine_name_snapshot TEXT NOT NULL, 
 packaging_label_snapshot TEXT NOT NULL, 
 units_per_pack_snapshot INTEGER NOT NULL CHECK(units_per_pack_snapshot > 0),
 quantity_packs INTEGER NOT NULL CHECK(quantity_packs > 0), 
 unit_price INTEGER NOT NULL CHECK(unit_price >= 0), 
 line_total INTEGER NOT NULL CHECK(line_total >= 0)
);
CREATE TABLE IF NOT EXISTS orders_status_history (
 id INTEGER PRIMARY KEY AUTOINCREMENT, 
 orders_id INTEGER NOT NULL REFERENCES orders(id),
 users_id INTEGER NOT NULL REFERENCES users(id),
 update_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 new_status TEXT NOT NULL CHECK(new_status IN ('draft', 'validated', 'delivered', 'cancelled'))
);
CREATE TABLE IF NOT EXISTS payments (
 id INTEGER PRIMARY KEY AUTOINCREMENT, orders_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
 received_by INTEGER NOT NULL REFERENCES users(id), amount_ar INTEGER NOT NULL CHECK(amount_ar > 0), method TEXT NOT NULL DEFAULT 'Espèces', reference TEXT,
 received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS stock_movements (
 id INTEGER PRIMARY KEY AUTOINCREMENT, medicine_id INTEGER NOT NULL REFERENCES medicines(id) ON DELETE RESTRICT,
 kind TEXT NOT NULL CHECK(kind IN ('opening','restock','sale','adjustment')), quantity_base INTEGER NOT NULL CHECK(quantity_base <> 0),
 orderline_id INTEGER REFERENCES order_lines(id) ON DELETE RESTRICT, import_batch_id INTEGER REFERENCES import_batches(id) ON DELETE RESTRICT,
 note TEXT, created_by INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_medicines_name ON medicines(name);
CREATE INDEX IF NOT EXISTS idx_stock_medicine ON stock_movements(medicine_id);
CREATE INDEX IF NOT EXISTS idx_orders_created_at ON orders(created_at);
CREATE INDEX IF NOT EXISTS idx_payments_order ON payments(orders_id);
CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders(customer_id);

ALTER TABLE medicines ADD COLUMN deleted_at TEXT NULL;

CREATE TABLE IF NOT EXISTS password_resets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_password_resets_token
    ON password_resets(token_hash, expires_at, used_at);

CREATE TABLE IF NOT EXISTS password_reset_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email_hash TEXT NOT NULL,
    ip_hash TEXT NOT NULL,
    requested_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_password_reset_requests_email_date
    ON password_reset_requests(email_hash, requested_at);

CREATE INDEX IF NOT EXISTS idx_password_reset_requests_ip_date
    ON password_reset_requests(ip_hash, requested_at);