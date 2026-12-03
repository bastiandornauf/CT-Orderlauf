<?php

declare(strict_types=1);

namespace Tests\Db;

use App\Helpers\StandingOrderText;
use App\Repositories\StandingOrderRepository;
use Tests\DbTestCase;

final class StandingOrderTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('TRUNCATE TABLE item_standing_orders');
    }

    private function link(int $itemId, int $supplierId): void
    {
        $this->pdo->prepare('INSERT INTO item_supplier (item_id, supplier_id, priority) VALUES (?, ?, 0)')->execute([$itemId, $supplierId]);
    }

    public function testParseInputValidatesAndNormalizes(): void
    {
        self::assertNull(StandingOrderRepository::parseInput(null, [1]));
        self::assertNull(StandingOrderRepository::parseInput(['quantity' => '', 'supplier_id' => 0], [1]));
        self::assertIsString(StandingOrderRepository::parseInput(['quantity' => 'zwei', 'supplier_id' => 1], [1]));
        self::assertIsString(StandingOrderRepository::parseInput(['quantity' => '0', 'supplier_id' => 1], [1]));
        self::assertIsString(StandingOrderRepository::parseInput(['quantity' => '2', 'supplier_id' => 3], [1]), 'Lieferant nicht am Artikel');

        self::assertSame(
            ['supplier_id' => 1, 'quantity' => '1.5', 'weekdays' => [3, 5]],
            StandingOrderRepository::parseInput(['quantity' => '1,50', 'supplier_id' => '1', 'weekdays' => [5, '3', 9, 3]], [1, 2])
        );
        self::assertSame('2', StandingOrderRepository::parseInput(['quantity' => '2.0', 'supplier_id' => 1], [1])['quantity']);
    }

    public function testSuggestionsMatchWeekdayOfSupplierDeliveryDate(): void
    {
        $baguette = $this->insertItem('Demi-Baguette', 'Kiste');
        $milch = $this->insertItem('Milch', 'l');
        $alt = $this->insertItem('Alter Artikel');
        $weg = $this->insertItem('Lieferant entfernt');
        $this->link($baguette, 1);
        $this->link($milch, 2);
        $this->link($alt, 1);
        $this->link($weg, 2);
        $this->pdo->exec("UPDATE items SET active = 0 WHERE id = {$alt}");

        $repo = new StandingOrderRepository();
        $repo->save($baguette, ['supplier_id' => 1, 'quantity' => '2', 'weekdays' => [3]]);   // nur Mittwoch
        $repo->save($milch, ['supplier_id' => 2, 'quantity' => '6', 'weekdays' => []]);       // jede Lieferung
        $repo->save($alt, ['supplier_id' => 1, 'quantity' => '1', 'weekdays' => []]);         // inaktiv
        $repo->save($weg, ['supplier_id' => 1, 'quantity' => '1', 'weekdays' => []]);         // Lieferant 1 nicht zugeordnet

        // Lieferant 1 liefert Mi 09.12., Lieferant 2 Do 10.12.
        $wednesday = $repo->suggestionsFor([1 => '2026-12-09', 2 => '2026-12-10']);
        self::assertSame([
            ['item_id' => $baguette, 'supplier_id' => 1, 'quantity' => '2', 'delivery_date' => '2026-12-09'],
            ['item_id' => $milch, 'supplier_id' => 2, 'quantity' => '6', 'delivery_date' => '2026-12-10'],
        ], $wednesday);

        // Lieferant 1 liefert Fr → kein Baguette; Lieferant 2 ohne Liefertag → keine Milch
        self::assertSame([], $repo->suggestionsFor([1 => '2026-12-11']));
    }

    public function testRuleCanBeChangedAndRemoved(): void
    {
        $id = $this->insertItem('Demi-Baguette', 'Kiste');
        $repo = new StandingOrderRepository();
        $repo->save($id, ['supplier_id' => 1, 'quantity' => '2', 'weekdays' => [3]]);
        $repo->save($id, ['supplier_id' => 2, 'quantity' => '3', 'weekdays' => [1, 4]]);
        self::assertSame(['supplier_id' => 2, 'quantity' => '3', 'weekdays' => [1, 4]], $repo->forItem($id));
        self::assertSame('Standard 3 bei Pütz · Mo, Do', StandingOrderText::summary($repo->forItem($id), [2 => 'Pütz']));

        $repo->save($id, null);
        self::assertNull($repo->forItem($id));
        self::assertSame([], $repo->allByItem());
    }

    public function testSuggestionIsFlaggedWhenSupplierAlreadyOrderedForThatDay(): void
    {
        $this->pdo->exec('TRUNCATE TABLE order_archive');
        $this->pdo->exec("INSERT INTO order_archive (round_uid, supplier_id, delivery_date, status, body)
            VALUES ('r1', 1, '2026-12-09', 'sent', 'x'), ('r2', 2, '2026-12-10', 'draft', 'y')");
        $marked = (new StandingOrderRepository())->markAlreadyOrdered([
            ['item_id' => 1, 'supplier_id' => 1, 'quantity' => '2', 'delivery_date' => '2026-12-09'],
            ['item_id' => 2, 'supplier_id' => 1, 'quantity' => '2', 'delivery_date' => '2026-12-16'],
            ['item_id' => 3, 'supplier_id' => 2, 'quantity' => '1', 'delivery_date' => '2026-12-10'],
        ]);

        self::assertSame([true, false, false], array_column($marked, 'already_ordered'));
    }
}
