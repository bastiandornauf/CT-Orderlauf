<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Helpers\Database;
use PDO;

/**
 * Standardbestellung: je Artikel Lieferant, Menge und Liefertage.
 * Wird beim Laden einer Runde als Vorschlag angeboten, nie automatisch eingetragen.
 */
final class StandingOrderRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::pdo();
    }

    /** @return array<int, array{supplier_id: int, quantity: string, weekdays: list<int>}> item_id => Regel */
    public function allByItem(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT item_id, supplier_id, quantity, weekdays FROM item_standing_orders') as $r) {
            $out[(int) $r['item_id']] = self::rowToRule($r);
        }

        return $out;
    }

    /** @return array{supplier_id: int, quantity: string, weekdays: list<int>}|null */
    public function forItem(int $itemId): ?array
    {
        $st = $this->pdo->prepare('SELECT supplier_id, quantity, weekdays FROM item_standing_orders WHERE item_id = ?');
        $st->execute([$itemId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);

        return $r ? self::rowToRule($r) : null;
    }

    /** @param array{supplier_id: int, quantity: string, weekdays: list<int>}|null $rule null = Regel entfernen */
    public function save(int $itemId, ?array $rule): void
    {
        if ($rule === null) {
            $this->pdo->prepare('DELETE FROM item_standing_orders WHERE item_id = ?')->execute([$itemId]);

            return;
        }
        $this->pdo->prepare(
            'INSERT INTO item_standing_orders (item_id, supplier_id, quantity, weekdays) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE supplier_id = VALUES(supplier_id), quantity = VALUES(quantity),
                weekdays = VALUES(weekdays), updated_at = CURRENT_TIMESTAMP'
        )->execute([$itemId, $rule['supplier_id'], $rule['quantity'], implode(',', $rule['weekdays'])]);
    }

    /**
     * Vorschläge für eine Runde: aktive Artikel, Lieferant noch zugeordnet, aktiv und mit Liefertag zur Runde
     * (ohne Liefertag ist er in der Bestellung nicht wählbar), Wochentag dieses Liefertags passt.
     * @param array<int, string> $deliveryDates supplier_id => Y-m-d (nächster Liefertag ab Zieltag)
     * @return list<array{item_id: int, supplier_id: int, quantity: string, delivery_date: string}>
     */
    public function suggestionsFor(array $deliveryDates): array
    {
        $rows = $this->pdo->query(
            'SELECT so.item_id, so.supplier_id, so.quantity, so.weekdays
             FROM item_standing_orders so
             JOIN items i ON i.id = so.item_id AND i.active = 1
             JOIN locations l ON l.id = i.location_id AND l.active = 1
             JOIN suppliers s ON s.id = so.supplier_id AND s.active = 1
             JOIN item_supplier isup ON isup.item_id = so.item_id AND isup.supplier_id = so.supplier_id
             ORDER BY so.item_id'
        )->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $rule = self::rowToRule($r);
            $date = $deliveryDates[$rule['supplier_id']] ?? null;
            if ($date === null || !self::matchesDay($rule['weekdays'], $date)) {
                continue;
            }
            $out[] = [
                'item_id' => (int) $r['item_id'],
                'supplier_id' => $rule['supplier_id'],
                'quantity' => $rule['quantity'],
                'delivery_date' => $date,
            ];
        }

        return $out;
    }

    /**
     * Lieferanten, bei denen für diesen Liefertag schon eine Bestellung rausging (Bestellverlauf).
     * Hinweis gegen doppeltes Bestellen, wenn zwei Runden auf denselben Liefertag zielen.
     * @param list<array{supplier_id: int, delivery_date: string}> $suggestions
     * @return list<array{supplier_id: int, delivery_date: string, quantity: string, item_id: int, already_ordered: bool}>
     */
    public function markAlreadyOrdered(array $suggestions): array
    {
        if ($suggestions === []) {
            return [];
        }
        $cache = [];
        try {
            $st = $this->pdo->prepare(
                "SELECT 1 FROM order_archive WHERE supplier_id = ? AND delivery_date = ? AND status IN ('sent', 'mailto') LIMIT 1"
            );
            foreach ($suggestions as $s) {
                $key = $s['supplier_id'] . '|' . $s['delivery_date'];
                if (!isset($cache[$key])) {
                    $st->execute([$s['supplier_id'], $s['delivery_date']]);
                    $cache[$key] = (bool) $st->fetchColumn();
                }
            }
        } catch (\PDOException) {
            $cache = [];   // Bestellverlauf noch nicht eingespielt – Vorschläge trotzdem anbieten
        }
        foreach ($suggestions as &$s) {
            $s['already_ordered'] = $cache[$s['supplier_id'] . '|' . $s['delivery_date']] ?? false;
        }
        unset($s);

        return $suggestions;
    }

    /** @param list<int> $weekdays leer = jeder Tag */
    public static function matchesDay(array $weekdays, string $dateYmd): bool
    {
        if ($weekdays === []) {
            return true;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $dateYmd);

        return $dt !== false && in_array((int) $dt->format('N'), $weekdays, true);
    }

    /**
     * Eingabe aus dem Artikel-Dialog prüfen.
     * @param mixed $raw {supplier_id, quantity, weekdays: int[]} oder null/leer = keine Regel
     * @param list<int> $linkedSupplierIds Lieferanten, die der Artikel nach dem Speichern hat
     * @return array{supplier_id: int, quantity: string, weekdays: list<int>}|null|string Regel, null oder Fehlertext
     */
    public static function parseInput(mixed $raw, array $linkedSupplierIds): array|null|string
    {
        if (!is_array($raw)) {
            return null;
        }
        $qtyRaw = str_replace(',', '.', trim((string) ($raw['quantity'] ?? '')));
        $supplierId = (int) ($raw['supplier_id'] ?? 0);
        if ($qtyRaw === '' && $supplierId <= 0) {
            return null;
        }
        if (!is_numeric($qtyRaw) || (float) $qtyRaw <= 0 || strlen($qtyRaw) > 16) {
            return 'Standardbestellung: Menge als Zahl größer 0 angeben.';
        }
        if (!in_array($supplierId, $linkedSupplierIds, true)) {
            return 'Standardbestellung: Lieferant muss beim Artikel eingetragen sein.';
        }
        $days = [];
        foreach (is_array($raw['weekdays'] ?? null) ? $raw['weekdays'] : [] as $d) {
            $d = (int) $d;
            if ($d >= 1 && $d <= 7) {
                $days[$d] = $d;
            }
        }
        ksort($days);
        // "2.0" → "2", "1.50" → "1.5"
        $qty = rtrim(rtrim(number_format((float) $qtyRaw, 3, '.', ''), '0'), '.');

        return ['supplier_id' => $supplierId, 'quantity' => $qty, 'weekdays' => array_values($days)];
    }

    /** @param array<string, mixed> $r */
    private static function rowToRule(array $r): array
    {
        $days = array_values(array_filter(array_map('intval', explode(',', (string) $r['weekdays'])), static fn (int $d): bool => $d >= 1 && $d <= 7));

        return ['supplier_id' => (int) $r['supplier_id'], 'quantity' => (string) $r['quantity'], 'weekdays' => $days];
    }
}
