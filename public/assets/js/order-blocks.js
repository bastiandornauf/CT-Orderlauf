/**
 * Bestelltexte je Lieferant aus der lokalen Runde (IndexedDB).
 * Genutzt vom Versand und vom Bestellverlauf (Sichern vor dem Verwerfen einer Runde).
 */
import * as storage from './storage.js';
import * as orch from './order-round.js';
import { groupLinksByItem, pickSupplierForItem } from './supplier-logic.js';
import { buildMailPreview } from './email-generator.js';
import { displayName, supplierOrderLine } from './item-display.js';

export function formatDeDate(iso) {
  if (!iso) return '';
  const [y, m, day] = iso.split('-');
  return `${day}.${m}.${y}`;
}

function freeLineText(e) {
  const freeUnit = String(e.free_unit ?? '').trim();
  const freeLabel = String(e.free_label ?? '').trim();
  return `${String(e.quantity ?? '').trim()}x ${freeUnit ? `${freeUnit} ` : ''}${freeLabel}`;
}

/**
 * @param {{ meta: object|null, targetDate: string, userName?: string }} p
 * @returns {Promise<{ blocks: object[], unresolvedLines: string[] }>}
 *   blocks: { supplier, lines, freeLines, note, deliveryDate, subject, body, quickOrderLines }
 *   unresolvedLines: Positionen ohne wählbaren Lieferanten (als Text)
 */
export async function buildOrderBlocks({ meta, targetDate, userName = '' }) {
  const entries = (await storage.getOrderEntries()).filter((e) =>
    e.is_free_item ? String(e.quantity ?? '').trim() !== '' : orch.parseQuantity(e.quantity) != null
  );
  const items = await storage.getAllItems();
  const itemMap = new Map(items.map((i) => [i.id, i]));
  const suppliers = await storage.getAllSuppliers();
  const links = await storage.getItemSupplierLinks();
  const byItem = groupLinksByItem(links);
  const delivering = meta?.suppliers_delivering_ids || [];

  const targets = meta?.supplier_delivery_targets || [];
  const deliveryMap = new Map(targets.map((t) => [Number(t.supplier_id), t.delivery_date]));

  const bySup = new Map();     // supplierId -> regular lines[]
  const freesBySup = new Map(); // supplierId -> free line strings[]
  const unresolvedLines = [];
  for (const e of entries) {
    if (e.is_free_item) {
      const sid = e.free_supplier_id || e.selected_supplier_id;
      if (!sid) {
        unresolvedLines.push(freeLineText(e));
        continue;
      }
      if (!bySup.has(sid)) bySup.set(sid, []);
      if (!freesBySup.has(sid)) freesBySup.set(sid, []);
      freesBySup.get(sid).push(freeLineText(e));
      continue;
    }
    const item = itemMap.get(e.item_id);
    if (!item) continue;
    const itemLinks = byItem.get(e.item_id) || [];
    const pick = pickSupplierForItem(e.item_id, itemLinks, delivering, e.selected_supplier_id);
    const sid = pick.supplierId;
    if (sid == null) {
      const unit = String(item.unit ?? '').trim();
      unresolvedLines.push(`${String(e.quantity ?? '').trim()}x ${unit ? `${unit} ` : ''}${displayName(item)}`);
      continue;
    }
    if (!bySup.has(sid)) bySup.set(sid, []);
    const link = itemLinks.find((l) => Number(l.supplier_id) === Number(sid));
    bySup.get(sid).push({
      ...supplierOrderLine(item, link),
      quantity: e.quantity,
      sortOrder: Number(item.sort_order) || 0,
    });
  }

  for (const arr of bySup.values()) {
    arr.sort((a, b) => {
      const ao = a.sortOrder ?? 0;
      const bo = b.sortOrder ?? 0;
      if (ao !== bo) return ao - bo;
      return String(a.label).localeCompare(String(b.label), 'de');
    });
  }

  const allSupIds = [...new Set([...bySup.keys(), ...freesBySup.keys()])].sort((a, b) => {
    const na = suppliers.find((s) => s.id === a)?.name ?? '';
    const nb = suppliers.find((s) => s.id === b)?.name ?? '';
    return String(na).localeCompare(String(nb), 'de');
  });

  const blocks = [];
  const ms = meta?.settings || {};
  for (const supplierId of allSupIds) {
    const supplier = suppliers.find((s) => s.id === supplierId);
    if (!supplier) continue;
    const lines = bySup.get(supplierId) || [];
    const freeLines = freesBySup.get(supplierId) || [];
    // Liefertag des Lieferanten, sonst Zieltag der Runde
    const deliveryDate = deliveryMap.get(Number(supplierId)) || targetDate;
    const note = await storage.getSupplierNote(supplierId);
    const ownSubject =
      supplier.email_subject_template && String(supplier.email_subject_template).trim() !== ''
        ? String(supplier.email_subject_template)
        : '';
    const prev = buildMailPreview({
      template: supplier.email_template,
      supplierName: supplier.name,
      targetDateFormatted: formatDeDate(deliveryDate),
      lines,
      freeLines,
      supplierNote: note,
      subjectTemplate: ownSubject || (ms.order_email_subject_template || ''),
      companyName: ms.company_name || '',
      appName: ms.app_name || '',
      userName,
      quickOrder: supplier.order_type === 'webshop' && !!supplier.quick_order,
    });
    blocks.push({
      supplier,
      lines,
      freeLines,
      note,
      deliveryDate,
      subject: prev.subject,
      body: prev.body,
      quickOrderLines: prev.quickLines,
    });
  }
  return { blocks, unresolvedLines };
}
