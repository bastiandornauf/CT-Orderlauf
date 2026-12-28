<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Helpers\Database;
use PDO;

final class SupplierRepository
{
    /** @return list<array<string, mixed>> */
    public function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM suppliers';
        if ($activeOnly) {
            $sql .= ' WHERE active = 1';
        }
        $sql .= ' ORDER BY active DESC, name ASC';
        return Database::pdo()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM suppliers WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findByName(string $name): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM suppliers WHERE name = ?');
        $stmt->execute([$name]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function create(
        string $name,
        ?string $email,
        ?string $phone,
        ?string $fax,
        ?string $mobile,
        ?string $street,
        ?string $city,
        string $orderType,
        ?string $emailTemplate,
        ?string $emailSubjectTemplate,
        bool $active,
        bool $attachPdf = false
    ): int {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO suppliers (name, email, phone, fax, mobile, street, city, order_type, email_template, email_subject_template, active, attach_pdf)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$name, $email, $phone, $fax, $mobile, $street, $city, $orderType, $emailTemplate, $emailSubjectTemplate, $active ? 1 : 0, $attachPdf ? 1 : 0]);
        return (int) Database::pdo()->lastInsertId();
    }

    public function update(
        int $id,
        string $name,
        ?string $email,
        ?string $phone,
        ?string $fax,
        ?string $mobile,
        ?string $street,
        ?string $city,
        string $orderType,
        ?string $emailTemplate,
        ?string $emailSubjectTemplate,
        bool $active,
        bool $attachPdf = false
    ): void {
        $stmt = Database::pdo()->prepare(
            'UPDATE suppliers SET name = ?, email = ?, phone = ?, fax = ?, mobile = ?,
             street = ?, city = ?, order_type = ?, email_template = ?, email_subject_template = ?, active = ?, attach_pdf = ? WHERE id = ?'
        );
        $stmt->execute([$name, $email, $phone, $fax, $mobile, $street, $city, $orderType, $emailTemplate, $emailSubjectTemplate, $active ? 1 : 0, $attachPdf ? 1 : 0, $id]);
    }

    /** Eigene Methode, damit ältere Aufrufer von update() die Spalte nicht kennen müssen. */
    public function updateHasSkus(int $id, bool $hasSkus): void
    {
        Database::pdo()->prepare('UPDATE suppliers SET has_skus = ? WHERE id = ?')->execute([$hasSkus ? 1 : 0, $id]);
    }

    public function updateQuickOrder(int $id, bool $quickOrder): void
    {
        Database::pdo()->prepare('UPDATE suppliers SET quick_order = ? WHERE id = ?')->execute([$quickOrder ? 1 : 0, $id]);
    }

    /** @return list<int> */
    public function deliveryWeekdays(int $supplierId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT weekday FROM supplier_delivery_days WHERE supplier_id = ? ORDER BY weekday'
        );
        $stmt->execute([$supplierId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @param list<int> $weekdays 1–7 */
    public function setDeliveryWeekdays(int $supplierId, array $weekdays): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM supplier_delivery_days WHERE supplier_id = ?')->execute([$supplierId]);
        $ins = $pdo->prepare('INSERT INTO supplier_delivery_days (supplier_id, weekday) VALUES (?, ?)');
        foreach (array_unique($weekdays) as $d) {
            $d = (int) $d;
            if ($d >= 1 && $d <= 7) {
                $ins->execute([$supplierId, $d]);
            }
        }
    }
}
