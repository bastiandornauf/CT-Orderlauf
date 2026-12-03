-- Bestellverlauf: Bestelltexte je Runde und Lieferant. Rein additiv.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS order_archive (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    round_uid VARCHAR(64) NOT NULL,
    supplier_id INT UNSIGNED NOT NULL DEFAULT 0,
    supplier_name VARCHAR(255) NOT NULL DEFAULT '',
    target_date DATE NULL COMMENT 'Zieltag der Runde',
    delivery_date DATE NULL COMMENT 'Liefertag dieses Lieferanten',
    status VARCHAR(16) NOT NULL COMMENT 'draft|mailto|sent',
    subject VARCHAR(512) NOT NULL DEFAULT '',
    body MEDIUMTEXT NULL,
    positions SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    user_id INT UNSIGNED NULL,
    user_name VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_order_archive_round_supplier (round_uid, supplier_id),
    INDEX idx_order_archive_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
