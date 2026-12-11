<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Helpers\Database;
use PDO;

/**
 * Bestellverlauf: ein Eintrag je Runde und Lieferant, immer mit dem letzten Text.
 * „Gesendet“/„Mailprogramm“ überschreiben alles, „Nicht gesendet“ nie einen schon versendeten Eintrag.
 */
final class OrderArchiveRepository
{
    public const STATUSES = ['draft', 'mailto', 'sent'];
    public const KEEP_DAYS = 90;

    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::pdo();
    }

    /**
     * @param array{round_uid: string, target_date: ?string, status: string, user_id: ?int, user_name: string} $round
     * @param list<array{supplier_id: int, supplier_name: string, delivery_date: ?string, subject: string, body: string, positions: int}> $blocks
     * @return int gespeicherte Blöcke
     */
    public function save(array $round, array $blocks): int
    {
        $find = $this->pdo->prepare('SELECT id, status FROM order_archive WHERE round_uid = ? AND supplier_id = ?');
        $insert = $this->pdo->prepare(
            'INSERT INTO order_archive (round_uid, supplier_id, supplier_name, target_date, delivery_date, status,
                subject, body, positions, user_id, user_name, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $update = $this->pdo->prepare(
            'UPDATE order_archive SET supplier_name = ?, target_date = ?, delivery_date = ?, status = ?, subject = ?,
                body = ?, positions = ?, user_id = ?, user_name = ?, updated_at = ? WHERE id = ?'
        );

        $now = self::now();
        $saved = 0;
        foreach ($blocks as $b) {
            $find->execute([$round['round_uid'], $b['supplier_id']]);
            $existing = $find->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($existing !== null && $round['status'] === 'draft' && $existing['status'] !== 'draft') {
                continue;
            }
            $values = [
                $b['supplier_name'], $round['target_date'], $b['delivery_date'], $round['status'], $b['subject'],
                $b['body'], $b['positions'], $round['user_id'], $round['user_name'],
            ];
            if ($existing === null) {
                $insert->execute([$round['round_uid'], $b['supplier_id'], ...$values, $now, $now]);
            } else {
                $update->execute([...$values, $now, (int) $existing['id']]);
            }
            $saved++;
        }
        $this->purgeOld($now);

        return $saved;
    }

    /**
     * Runden der letzten Tage, neuester Liefertag zuerst; Lieferanten je Runde alphabetisch, „Ohne Lieferant“ am Ende.
     * @return list<array{round_uid: string, target_date: ?string, created_at: string, updated_at: string, user_name: string, blocks: list<array<string, mixed>>}>
     */
    public function listRounds(): array
    {
        $rows = $this->pdo->query(
            'SELECT * FROM order_archive ORDER BY round_uid, supplier_id = 0, supplier_name'
        )->fetchAll(PDO::FETCH_ASSOC);

        $rounds = [];
        foreach ($rows as $r) {
            $uid = (string) $r['round_uid'];
            $rounds[$uid] ??= [
                'round_uid' => $uid,
                'target_date' => $r['target_date'],
                'created_at' => (string) $r['created_at'],
                'updated_at' => (string) $r['updated_at'],
                'user_name' => (string) $r['user_name'],
                'blocks' => [],
            ];
            $round = &$rounds[$uid];
            if ($r['created_at'] < $round['created_at']) {
                $round['created_at'] = (string) $r['created_at'];
            }
            if ($r['updated_at'] > $round['updated_at']) {
                $round['updated_at'] = (string) $r['updated_at'];
            }
            $round['blocks'][] = $r;
            unset($round);
        }
        $list = array_values($rounds);
        // Nach Liefertag, nicht nach letzter Sicherung: eine alte Runde, die erst später gesichert wird, rutscht sonst nach oben.
        $day = static fn (array $r): string => (string) ($r['target_date'] ?: substr($r['created_at'], 0, 10));
        usort($list, static fn (array $a, array $b): int => [$day($b), $b['updated_at']] <=> [$day($a), $a['updated_at']]);

        return $list;
    }

    /**
     * Request-Body des Frontends prüfen und kürzen.
     * @param array<string, mixed> $data
     * @return array{0: array{round_uid: string, target_date: ?string, status: string}, 1: list<array{supplier_id: int, supplier_name: string, delivery_date: ?string, subject: string, body: string, positions: int}>}|string
     */
    public static function normalizeInput(array $data): array|string
    {
        $uid = trim((string) ($data['round_uid'] ?? ''));
        if ($uid === '' || strlen($uid) > 64 || !preg_match('/^[A-Za-z0-9_-]+$/', $uid)) {
            return 'Runden-Kennung fehlt.';
        }
        $status = (string) ($data['status'] ?? '');
        if (!in_array($status, self::STATUSES, true)) {
            return 'Status ungültig.';
        }
        $rawBlocks = $data['blocks'] ?? null;
        if (!is_array($rawBlocks) || $rawBlocks === [] || count($rawBlocks) > 100) {
            return 'Keine Bestelltexte.';
        }
        $date = static function (mixed $v): ?string {
            $s = trim((string) $v);
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
        };
        $blocks = [];
        foreach ($rawBlocks as $b) {
            if (!is_array($b)) {
                continue;
            }
            $body = (string) ($b['body'] ?? '');
            if (trim($body) === '') {
                continue;
            }
            $blocks[] = [
                'supplier_id' => max(0, (int) ($b['supplier_id'] ?? 0)),
                'supplier_name' => mb_substr(trim((string) ($b['supplier_name'] ?? '')), 0, 255),
                'delivery_date' => $date($b['delivery_date'] ?? ''),
                'subject' => mb_substr(trim((string) ($b['subject'] ?? '')), 0, 512),
                'body' => mb_substr($body, 0, 200000),
                'positions' => min(65535, max(0, (int) ($b['positions'] ?? 0))),
            ];
        }
        if ($blocks === []) {
            return 'Keine Bestelltexte.';
        }

        return [['round_uid' => $uid, 'target_date' => $date($data['target_date'] ?? ''), 'status' => $status], $blocks];
    }

    private function purgeOld(string $now): void
    {
        $cutoff = (new \DateTimeImmutable($now))->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d H:i:s');
        $this->pdo->prepare('DELETE FROM order_archive WHERE updated_at < ?')->execute([$cutoff]);
    }

    /** Ortszeit wie im Posteingang – die DB-Uhr des Webspace läuft ggf. in UTC. */
    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('Y-m-d H:i:s');
    }
}
