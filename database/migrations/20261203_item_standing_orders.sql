-- Standardbestellung je Artikel. Rein additiv.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS item_standing_orders (
    item_id INT UNSIGNED NOT NULL PRIMARY KEY,
    supplier_id INT UNSIGNED NOT NULL,
    quantity VARCHAR(16) NOT NULL,
    weekdays VARCHAR(16) NOT NULL DEFAULT '',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_iso_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
    CONSTRAINT fk_iso_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
