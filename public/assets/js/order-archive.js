/**
 * Bestellverlauf: Bestelltexte beim Versand und vor dem Verwerfen einer Runde auf den Server sichern.
 * Offline oder bei Fehlern landen sie in einer Warteschlange (localStorage) und werden später nachgereicht.
 * Fehler hier dürfen den Bestellablauf nie aufhalten.
 */
import * as api from './api.js';
import * as storage from './storage.js';
import { buildOrderBlocks } from './order-blocks.js';

const OUTBOX_KEY = 'ctol_order_archive_outbox';
const OUTBOX_MAX = 50;

function readOutbox() {
  try {
    const list = JSON.parse(localStorage.getItem(OUTBOX_KEY) || '[]');
    return Array.isArray(list) ? list : [];
  } catch {
    return [];
  }
}

function writeOutbox(list) {
  try {
    if (list.length === 0) localStorage.removeItem(OUTBOX_KEY);
    else localStorage.setItem(OUTBOX_KEY, JSON.stringify(list.slice(-OUTBOX_MAX)));
  } catch {
    /* Speicher voll oder gesperrt – dann eben nicht */
  }
}

/** @param {object} block Block aus buildOrderBlocks */
function blockPayload(block) {
  return {
    supplier_id: block.supplier.id,
    supplier_name: block.supplier.name,
    delivery_date: block.deliveryDate || '',
    subject: block.subject,
    body: block.body,
    positions: (block.lines?.length || 0) + (block.freeLines?.length || 0),
  };
}

async function send(payload) {
  if (!navigator.onLine) {
    writeOutbox([...readOutbox(), payload]);
    return;
  }
  try {
    await api.saveOrderArchive(payload);
  } catch (e) {
    if (!e.permanent) writeOutbox([...readOutbox(), payload]);
    console.warn('Bestellverlauf:', e);
  }
}

/**
 * Einzelne Blöcke sichern (Versand).
 * @param {'mailto'|'sent'} status
 * @param {object[]} blocks
 */
export async function archiveBlocks(status, blocks) {
  try {
    const round = await storage.getOrderRound();
    const uid = await storage.ensureOrderRoundUid();
    if (!uid || blocks.length === 0) return;
    await send({
      round_uid: uid,
      target_date: round?.target_date || '',
      status,
      blocks: blocks.map(blockPayload),
    });
  } catch (e) {
    console.warn('Bestellverlauf:', e);
  }
}

/**
 * Ganze Runde als „Nicht gesendet“ sichern, bevor sie gelöscht wird.
 * Bereits gesendete Lieferanten überschreibt der Server dabei nicht.
 * Runden ohne Kennung stammen aus der Zeit vor dem Bestellverlauf: Ob sie gesendet wurden, weiß niemand –
 * als „Nicht gesendet“ würden sie nur erschrecken. Neue Runden bekommen ihre Kennung schon beim Beginnen.
 */
export async function archiveRoundBeforeDiscard() {
  try {
    const round = await storage.getOrderRound();
    if (!round?.uid) return;
    const meta = await storage.getMetaSnapshot();
    const { blocks, unresolvedLines } = await buildOrderBlocks({ meta, targetDate: round.target_date });
    const payloadBlocks = blocks.map(blockPayload);
    if (unresolvedLines.length > 0) {
      payloadBlocks.push({
        supplier_id: 0,
        supplier_name: '',
        delivery_date: round.target_date || '',
        subject: '',
        body: unresolvedLines.join('\n'),
        positions: unresolvedLines.length,
      });
    }
    if (payloadBlocks.length === 0) return;
    const uid = round.uid;
    await send({ round_uid: uid, target_date: round.target_date || '', status: 'draft', blocks: payloadBlocks });
  } catch (e) {
    console.warn('Bestellverlauf:', e);
  }
}

/** Warteschlange nachreichen (bei Seitenaufruf und wenn die Verbindung zurückkommt). */
export async function flushOutbox() {
  if (!navigator.onLine) return;
  const pending = readOutbox();
  if (pending.length === 0) return;
  writeOutbox([]);
  const failed = [];
  for (const payload of pending) {
    try {
      await api.saveOrderArchive(payload);
    } catch (e) {
      if (!e.permanent) failed.push(payload);
    }
  }
  // Was zwischenzeitlich neu dazukam, nicht verlieren
  writeOutbox([...failed, ...readOutbox()]);
}
