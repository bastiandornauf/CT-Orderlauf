/**
 * Standardbestellung: Vorschläge der laufenden Runde (kommen beim Laden vom Server mit).
 * Offen = noch nicht entschieden, Lieferant nicht ausgeblendet, Artikel noch ohne Menge.
 * Rundgang und Kontrolle zeigen dieselben offenen Vorschläge.
 */
import * as storage from './storage.js';
import * as orch from './order-round.js';
import { displayName } from './item-display.js';

/**
 * @returns {Promise<{ item_id: number, supplier_id: number, quantity: string, delivery_date: string,
 *   already_ordered: boolean, label: string, unit: string, supplierName: string }[]>}
 */
export async function getOpenSuggestions() {
  const meta = await storage.getMetaSnapshot();
  const list = meta?.standing_suggestions || [];
  if (list.length === 0) return [];
  const decisions = meta?.standing_decisions || {};
  const hidden = new Set((meta?.hidden_supplier_ids || []).map(Number));
  const withQty = new Set(
    (await storage.getOrderEntries())
      .filter((e) => !e.is_free_item && orch.parseQuantity(e.quantity) != null)
      .map((e) => Number(e.item_id)),
  );
  const items = new Map((await storage.getAllItems()).map((i) => [Number(i.id), i]));
  const suppliers = new Map((await storage.getAllSuppliers()).map((s) => [Number(s.id), s]));

  const open = [];
  for (const s of list) {
    const itemId = Number(s.item_id);
    const supplierId = Number(s.supplier_id);
    const item = items.get(itemId);
    if (!item || Number(item.active) === 0) continue;
    if (decisions[String(itemId)]) continue;
    if (hidden.has(supplierId) || withQty.has(itemId)) continue;
    open.push({
      item_id: itemId,
      supplier_id: supplierId,
      quantity: String(s.quantity),
      delivery_date: s.delivery_date || '',
      already_ordered: !!s.already_ordered,
      label: displayName(item),
      unit: String(item.unit ?? ''),
      supplierName: suppliers.get(supplierId)?.name || '',
    });
  }
  open.sort(
    (a, b) =>
      a.supplierName.localeCompare(b.supplierName, 'de') || a.label.localeCompare(b.label, 'de'),
  );
  return open;
}

/** Menge mit dem Lieferanten der Regel eintragen (auch wenn ein anderer höhere Priorität hat). */
export async function takeSuggestion(s) {
  const existing = await storage.findCatalogEntryByItemId(s.item_id);
  const row = {
    item_id: s.item_id,
    quantity: s.quantity,
    note: existing?.note || '',
    selected_supplier_id: s.supplier_id,
    is_free_item: false,
    free_label: '',
    free_supplier_id: null,
    location_id: null,
    standing: true,
  };
  if (existing?.id != null) row.id = existing.id;
  await storage.saveOrderEntry(row);
  await storage.setStandingDecision(s.item_id, 'taken');
}

export async function skipSuggestion(s) {
  await storage.setStandingDecision(s.item_id, 'skipped');
}

/** Anzeige: „2 Kiste“ – Komma statt Punkt */
export function suggestionQtyLabel(s) {
  const qty = String(s.quantity).replace('.', ',');
  return s.unit ? `${qty} ${s.unit}` : qty;
}
