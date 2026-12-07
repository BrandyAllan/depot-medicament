PRAGMA foreign_keys = ON;
CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT NOT NULL, email TEXT NOT NULL COLLATE NOCASE UNIQUE,
 password_hash TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('utilisateur','gestionnaire','administrateur')),
 is_active INTEGER NOT NULL DEFAULT 1 CHECK(is_active IN (0,1)), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL COLLATE NOCASE UNIQUE, is_active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS medicines (
 id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL COLLATE NOCASE UNIQUE, name TEXT NOT NULL,
 active_ingredient TEXT, strength TEXT, dosage_form TEXT NOT NULL, prescription_required INTEGER NOT NULL DEFAULT 0 CHECK(prescription_required IN (0,1)),
 base_unit TEXT NOT NULL, category_id INTEGER REFERENCES categories(id) ON DELETE SET NULL,
 alert_threshold INTEGER NOT NULL DEFAULT 0 CHECK(alert_threshold >= 0), is_active INTEGER NOT NULL DEFAULT 1 CHECK(is_active IN (0,1)),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS medicine_packagings (
 id INTEGER PRIMARY KEY AUTOINCREMENT, medicine_id INTEGER NOT NULL REFERENCES medicines(id) ON DELETE RESTRICT,
 label TEXT NOT NULL, units_per_pack INTEGER NOT NULL CHECK(units_per_pack > 0), price_ar INTEGER NOT NULL CHECK(price_ar >= 0),
 is_active INTEGER NOT NULL DEFAULT 1 CHECK(is_active IN (0,1)), UNIQUE(medicine_id,label)
);
CREATE TABLE IF NOT EXISTS customers (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT NOT NULL, contact TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS import_batches (
 id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL CHECK(kind IN ('initial','restock')), filename TEXT NOT NULL,
 imported_by INTEGER NOT NULL REFERENCES users(id), imported_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 rows_ok INTEGER NOT NULL DEFAULT 0, rows_error INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS sales (
 id INTEGER PRIMARY KEY AUTOINCREMENT, created_by INTEGER NOT NULL REFERENCES users(id), customer_id INTEGER REFERENCES customers(id) ON DELETE RESTRICT,
 total_ar INTEGER NOT NULL CHECK(total_ar >= 0), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS sale_lines (
 id INTEGER PRIMARY KEY AUTOINCREMENT, sale_id INTEGER NOT NULL REFERENCES sales(id) ON DELETE RESTRICT,
 medicine_id INTEGER NOT NULL REFERENCES medicines(id) ON DELETE RESTRICT, packaging_id INTEGER REFERENCES medicine_packagings(id) ON DELETE SET NULL,
 medicine_name_snapshot TEXT NOT NULL, packaging_label_snapshot TEXT NOT NULL, units_per_pack_snapshot INTEGER NOT NULL,
 quantity_packs INTEGER NOT NULL CHECK(quantity_packs > 0), unit_price_ar INTEGER NOT NULL CHECK(unit_price_ar >= 0), line_total_ar INTEGER NOT NULL CHECK(line_total_ar >= 0)
);
CREATE TABLE IF NOT EXISTS payments (
 id INTEGER PRIMARY KEY AUTOINCREMENT, sale_id INTEGER NOT NULL REFERENCES sales(id) ON DELETE RESTRICT,
 received_by INTEGER NOT NULL REFERENCES users(id), amount_ar INTEGER NOT NULL CHECK(amount_ar > 0), method TEXT NOT NULL DEFAULT 'Espèces', reference TEXT,
 received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS stock_movements (
 id INTEGER PRIMARY KEY AUTOINCREMENT, medicine_id INTEGER NOT NULL REFERENCES medicines(id) ON DELETE RESTRICT,
 kind TEXT NOT NULL CHECK(kind IN ('opening','restock','sale','adjustment')), quantity_base INTEGER NOT NULL CHECK(quantity_base <> 0),
 sale_line_id INTEGER REFERENCES sale_lines(id) ON DELETE RESTRICT, import_batch_id INTEGER REFERENCES import_batches(id) ON DELETE RESTRICT,
 note TEXT, created_by INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_medicines_name ON medicines(name);
CREATE INDEX IF NOT EXISTS idx_stock_medicine ON stock_movements(medicine_id);
CREATE INDEX IF NOT EXISTS idx_sales_created_at ON sales(created_at);
CREATE INDEX IF NOT EXISTS idx_payments_sale ON payments(sale_id);
CREATE INDEX IF NOT EXISTS idx_sales_customer ON sales(customer_id);
