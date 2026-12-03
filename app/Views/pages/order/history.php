<?php
$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$weekdays = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
$fmtDay = static function (?string $d) use ($weekdays): string {
    if ($d === null || $d === '') {
        return '';
    }
    $ts = strtotime($d);
    return $weekdays[(int) date('N', $ts)] . ' ' . date('d.m.', $ts);
};
$fmtStamp = static fn (string $d): string => $d !== '' ? date('d.m. H:i', strtotime($d)) : '';
$statusLabel = ['sent' => 'Gesendet', 'mailto' => 'Ans Mailprogramm', 'draft' => 'Nicht gesendet'];
$statusBadge = ['sent' => 'status-badge--ok', 'mailto' => 'status-badge--ok', 'draft' => 'status-badge--warn'];
?>
<section class="page-section order-history">
    <div class="page-toolbar">
        <h1 class="page-title">Bestellverlauf</h1>
    </div>
    <p class="text-muted order-history__meta">Letzte <?= (int) $keep_days ?> Tage · nur zum Nachlesen und Kopieren</p>

    <?php if ($rounds === []): ?>
        <p class="round-search__empty">Noch nichts gesichert. Bestellungen landen hier beim Versand und wenn eine Runde verworfen wird.</p>
    <?php endif; ?>

    <?php foreach ($rounds as $i => $round): ?>
        <article class="card order-history__round">
            <header class="order-history__round-head">
                <strong>Liefertag <?= $h($fmtDay($round['target_date'])) ?: '–' ?></strong>
                <span class="text-muted">bearbeitet <?= $h($fmtStamp($round['updated_at'])) ?><?= $round['user_name'] !== '' ? ' · ' . $h($round['user_name']) : '' ?></span>
            </header>
            <ul class="order-history__blocks">
                <?php foreach ($round['blocks'] as $b):
                    $status = (string) $b['status'];
                    $name = (int) $b['supplier_id'] === 0 ? 'Ohne Lieferant' : ((string) $b['supplier_name'] ?: 'Lieferant #' . (int) $b['supplier_id']);
                    $text = trim((string) $b['subject']) !== '' ? $b['subject'] . "\n\n" . $b['body'] : (string) $b['body'];
                    ?>
                    <li>
                        <details class="order-history__block" <?= $i === 0 && count($round['blocks']) === 1 ? 'open' : '' ?>>
                            <summary class="order-history__summary">
                                <span class="status-badge <?= $statusBadge[$status] ?? 'status-badge--neutral' ?>"><?= $h($statusLabel[$status] ?? $status) ?></span>
                                <strong class="order-history__supplier"><?= $h($name) ?></strong>
                                <span class="text-muted order-history__count"><?= (int) $b['positions'] ?> Pos.<?php if ($b['delivery_date'] && $b['delivery_date'] !== $round['target_date']): ?> · Lieferung <?= $h($fmtDay($b['delivery_date'])) ?><?php endif; ?></span>
                            </summary>
                            <div class="order-history__body" x-data="{ copied: false }">
                                <pre class="order-history__text" x-ref="text"><?= $h($text) ?></pre>
                                <button type="button" class="button button--secondary button--small"
                                        @click="navigator.clipboard.writeText($refs.text.textContent).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                                        x-text="copied ? 'Kopiert' : 'Kopieren'">Kopieren</button>
                            </div>
                        </details>
                    </li>
                <?php endforeach; ?>
            </ul>
        </article>
    <?php endforeach; ?>
</section>
