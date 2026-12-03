<?php

declare(strict_types=1);

namespace App\Helpers;

/** Kurztext einer Standardbestellung, z. B. „Standard 2 bei HANOS · Mi“ (gleich wie items-pages.js). */
final class StandingOrderText
{
    public const WEEKDAYS = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];

    /**
     * @param array{supplier_id: int, quantity: string, weekdays: list<int>}|null $rule
     * @param array<int, string> $supplierNames
     */
    public static function summary(?array $rule, array $supplierNames): string
    {
        if ($rule === null) {
            return '';
        }
        $days = $rule['weekdays'] === []
            ? 'jede Lieferung'
            : implode(', ', array_map(static fn (int $d): string => self::WEEKDAYS[$d] ?? '', $rule['weekdays']));
        $supplier = $supplierNames[$rule['supplier_id']] ?? '?';

        return 'Standard ' . str_replace('.', ',', $rule['quantity']) . ' bei ' . $supplier . ' · ' . $days;
    }
}
