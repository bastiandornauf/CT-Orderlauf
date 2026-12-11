<?php

declare(strict_types=1);

namespace Tests\Db;

use App\Repositories\OrderArchiveRepository;
use Tests\DbTestCase;

final class OrderArchiveTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('TRUNCATE TABLE order_archive');
    }

    /** @return array{round_uid: string, target_date: string, status: string, user_id: null, user_name: string} */
    private static function round(string $status, string $uid = 'r1', ?string $targetDate = '2026-12-04'): array
    {
        return ['round_uid' => $uid, 'target_date' => $targetDate, 'status' => $status, 'user_id' => null, 'user_name' => 'Ben'];
    }

    /** @return array{supplier_id: int, supplier_name: string, delivery_date: string, subject: string, body: string, positions: int} */
    private static function block(int $supplierId, string $body): array
    {
        return ['supplier_id' => $supplierId, 'supplier_name' => "Lieferant {$supplierId}", 'delivery_date' => '2026-12-04',
            'subject' => 'Bestellung', 'body' => $body, 'positions' => 1];
    }

    /** @return array<int, array{status: string, body: string}> supplier_id => Eintrag */
    private function rows(string $uid = 'r1'): array
    {
        $out = [];
        $st = $this->pdo->prepare('SELECT supplier_id, status, body FROM order_archive WHERE round_uid = ? ORDER BY supplier_id');
        $st->execute([$uid]);
        foreach ($st->fetchAll() as $r) {
            $out[(int) $r['supplier_id']] = ['status' => $r['status'], 'body' => $r['body']];
        }

        return $out;
    }

    public function testDiscardedRoundDoesNotOverwriteSentSupplierButKeepsTheRest(): void
    {
        $repo = new OrderArchiveRepository();
        $repo->save(self::round('sent'), [self::block(1, '2x Baguette')]);
        // danach noch geändert, aber nicht erneut gesendet, dann Runde verworfen
        $saved = $repo->save(self::round('draft'), [self::block(1, '3x Baguette'), self::block(2, '1x Milch'), self::block(0, '5x Zitronen')]);

        self::assertSame(2, $saved);
        self::assertSame([
            0 => ['status' => 'draft', 'body' => '5x Zitronen'],
            1 => ['status' => 'sent', 'body' => '2x Baguette'],
            2 => ['status' => 'draft', 'body' => '1x Milch'],
        ], $this->rows());
    }

    public function testResendingReplacesTextWithoutDuplicates(): void
    {
        $repo = new OrderArchiveRepository();
        $repo->save(self::round('draft'), [self::block(1, 'alt')]);
        $repo->save(self::round('mailto'), [self::block(1, 'neu')]);
        $repo->save(self::round('sent'), [self::block(1, 'neuer')]);
        $repo->save(self::round('sent', 'r2'), [self::block(1, 'andere Runde')]);

        self::assertSame(['status' => 'sent', 'body' => 'neuer'], $this->rows()[1]);
        self::assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM order_archive')->fetchColumn());
        self::assertCount(2, $repo->listRounds());
    }

    public function testRoundsAreListedByDeliveryDayNotByLastSave(): void
    {
        $repo = new OrderArchiveRepository();
        $repo->save(self::round('sent', 'dez11', '2026-12-11'), [self::block(1, 'neu')]);
        $repo->save(self::round('sent', 'dez10', '2026-12-10'), [self::block(1, 'gestern')]);
        // eine alte Runde wird erst später gesichert (z. B. beim Verwerfen auf einem anderen Gerät)
        $repo->save(self::round('draft', 'nov20', '2026-11-20'), [self::block(1, 'alt')]);
        $this->pdo->exec("UPDATE order_archive SET updated_at = '2026-12-10 16:16:00' WHERE round_uid = 'nov20'");
        $this->pdo->exec("UPDATE order_archive SET updated_at = '2026-12-10 15:44:00' WHERE round_uid = 'dez11'");
        $this->pdo->exec("UPDATE order_archive SET updated_at = '2026-12-09 14:08:00' WHERE round_uid = 'dez10'");

        self::assertSame(['dez11', 'dez10', 'nov20'], array_column($repo->listRounds(), 'round_uid'));
    }

    public function testRoundWithoutDeliveryDayIsSortedByItsCreationDay(): void
    {
        $repo = new OrderArchiveRepository();
        $repo->save(self::round('sent', 'dez11', '2026-12-11'), [self::block(1, 'a')]);
        $repo->save(self::round('sent', 'ohne', null), [self::block(1, 'b')]);
        $repo->save(self::round('sent', 'dez09', '2026-12-09'), [self::block(1, 'c')]);
        $this->pdo->exec("UPDATE order_archive SET created_at = '2026-12-10 09:00:00', updated_at = '2026-12-10 09:00:00' WHERE round_uid = 'ohne'");

        self::assertSame(['dez11', 'ohne', 'dez09'], array_column($repo->listRounds(), 'round_uid'));
    }

    public function testOldEntriesArePurged(): void
    {
        $this->pdo->exec("INSERT INTO order_archive (round_uid, supplier_id, status, body, created_at, updated_at)
            VALUES ('alt', 1, 'sent', 'x', '2020-01-01 10:00:00', '2020-01-01 10:00:00')");
        (new OrderArchiveRepository())->save(self::round('sent'), [self::block(1, 'neu')]);

        self::assertSame(['r1'], $this->pdo->query('SELECT round_uid FROM order_archive')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testNormalizeInputRejectsBadDataAndDropsEmptyBlocks(): void
    {
        self::assertIsString(OrderArchiveRepository::normalizeInput(['round_uid' => '', 'status' => 'sent', 'blocks' => [['body' => 'x']]]));
        self::assertIsString(OrderArchiveRepository::normalizeInput(['round_uid' => 'r1', 'status' => 'weg', 'blocks' => [['body' => 'x']]]));
        self::assertIsString(OrderArchiveRepository::normalizeInput(['round_uid' => 'r1', 'status' => 'sent', 'blocks' => [['body' => '  ']]]));

        $ok = OrderArchiveRepository::normalizeInput([
            'round_uid' => 'a1b2-c3', 'status' => 'draft', 'target_date' => 'morgen',
            'blocks' => [['supplier_id' => -3, 'body' => '1x Milch', 'delivery_date' => '2026-12-04', 'positions' => 1], ['body' => '']],
        ]);
        self::assertIsArray($ok);
        [$round, $blocks] = $ok;
        self::assertNull($round['target_date']);
        self::assertCount(1, $blocks);
        self::assertSame(0, $blocks[0]['supplier_id']);
        self::assertSame('2026-12-04', $blocks[0]['delivery_date']);
    }
}
