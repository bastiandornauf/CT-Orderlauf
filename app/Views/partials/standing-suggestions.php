<?php
/** Offene Standardbestellungen – Rundgang und Kontrolle (Alpine: standingMixin in order-pages.js). */
$standingTitle = $standingTitle ?? 'Standardbestellung';
?>
<template x-if="standingOpen.length">
    <div class="card card--pad standing-card">
        <div class="standing-card__head">
            <h2 class="standing-card__title"><?= htmlspecialchars($standingTitle, ENT_QUOTES, 'UTF-8') ?></h2>
            <button type="button" class="button button--primary button--small"
                    x-show="standingOpen.length > 1" :disabled="standingBusy"
                    @click="takeAllStanding()">Alle übernehmen</button>
        </div>
        <ul class="standing-card__list">
            <template x-for="s in standingOpen" :key="s.item_id">
                <li class="standing-card__item">
                    <span class="standing-card__text">
                        <span class="text-muted" x-text="s.supplierName + ' ·'"></span>
                        <strong x-text="s.label"></strong>
                        <span x-text="standingQty(s)"></span>
                        <span class="standing-card__warn" x-show="s.already_ordered"
                              x-text="'· für ' + standingDay(s) + ' schon bestellt'"></span>
                    </span>
                    <span class="standing-card__actions">
                        <button type="button" class="button button--secondary button--small"
                                :disabled="standingBusy" @click="takeStanding(s)">Übernehmen</button>
                        <button type="button" class="button button--ghost button--small"
                                :disabled="standingBusy" @click="skipStanding(s)">Heute nicht</button>
                    </span>
                </li>
            </template>
        </ul>
    </div>
</template>
