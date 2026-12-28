-- Schnellbestellung für Webshop-Lieferanten (Zeilen „Artikelnummer,Menge“ im Versand).
-- Rein additiv, überall aus. Einschalten im Lieferanten-Formular.
SET NAMES utf8mb4;

ALTER TABLE suppliers
    ADD COLUMN quick_order TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Webshop: Zeilen Artikelnummer,Menge für die Schnellbestellung' AFTER has_skus;
