function csrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

export async function fetchInventoryPayload(stichtag, label = '') {
  const u = new URL('/api/inventory/payload', window.location.origin);
  if (stichtag) {
    u.searchParams.set('stichtag', stichtag);
  }
  const res = await fetch(u.toString(), {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
  const raw = await res.text();
  let data;
  try {
    data = raw ? JSON.parse(raw) : {};
  } catch {
    if (res.redirected || raw.includes('login') || raw.includes('Anmelden')) {
      throw new Error('Sitzung abgelaufen – bitte erneut anmelden.');
    }
    throw new Error(
      `Server-Antwort ungültig (HTTP ${res.status}). ` +
        'Datenbank-Migration oder Server-Logs prüfen.',
    );
  }
  if (!res.ok || !data.ok) {
    throw new Error(data.error || `Inventur laden fehlgeschlagen (HTTP ${res.status})`);
  }
  return { ...data, label: String(label || '').trim() };
}

export async function fetchDeliveryPreview(targetDate) {
  const u = new URL('/api/order/delivery-preview', window.location.origin);
  u.searchParams.set('target_date', targetDate);
  const res = await fetch(u.toString(), {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Liefer-Vorschau fehlgeschlagen');
  }
  return data;
}

export async function fetchPayload(targetDate) {
  const u = new URL('/api/order/payload', window.location.origin);
  u.searchParams.set('target_date', targetDate);
  const res = await fetch(u.toString(), {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Laden fehlgeschlagen');
  }
  return data;
}

/**
 * @param {{ to: string, subject: string, body: string, cc?: string }} params
 * @returns {Promise<{ ok: boolean, error?: string }>}
 */
/**
 * Artikel-Stammdaten speichern (JSON-API, nur Update bestehender Artikel).
 * @param {object} body id, name, unit, location_id, sort_order, min_stock, max_stock, active, supplier_links
 */
export async function saveItem(body) {
  const res = await fetch('/api/items/save', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({ ...body, _csrf: csrfToken() }),
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Speichern fehlgeschlagen');
  }
  return data;
}

/**
 * Sammelbearbeitung mehrerer Artikel (nur Editor).
 * @param {{ action: string, ids: number[], value?: string, priority?: number }} body
 */
export async function bulkItems(body) {
  const res = await fetch('/api/items/bulk', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ ...body, _csrf: csrfToken() }),
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Aktion fehlgeschlagen');
  }
  return data;
}

/**
 * Neuen Artikel-Stammdatensatz anlegen (JSON-API, nur Editor).
 * @param {{ name: string, unit?: string, location_id: number, valuation_price?: string|number|null, supplier_links?: {supplier_id:number,priority?:number}[] }} body
 */
export async function createItem(body) {
  const res = await fetch('/api/items/create', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({ ...body, _csrf: csrfToken() }),
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Anlegen fehlgeschlagen');
  }
  return data;
}

/**
 * Freitext-Artikel in die gemeinsame Sammlung einzahlen.
 * Steht allen Rollen offen – auch „Nur Bestellen“ muss beitragen können.
 * @param {object[]} items
 */
export async function syncPendingItems(items) {
  const res = await fetch('/api/pending-items/sync', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({ items, _csrf: csrfToken() }),
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Abgleich der Sammelliste fehlgeschlagen');
  }
  return data;
}

/** Gemeinsame Sammlung lesen (nur Stammdaten-Recht). */
export async function fetchPendingItems() {
  const res = await fetch('/api/pending-items', {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Sammelliste laden fehlgeschlagen');
  }
  return data;
}

/**
 * @param {number} id
 * @param {'transferred'|'dismiss'} action
 */
export async function resolvePendingItem(id, action) {
  const res = await fetch('/api/pending-items/resolve', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({ id, action, _csrf: csrfToken() }),
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Aktion fehlgeschlagen');
  }
  return data;
}

export async function sendMail(params) {
  const res = await fetch('/api/order/send-mail', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({ ...params, _csrf: csrfToken() }),
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Versand fehlgeschlagen');
  }
  return data;
}

/**
 * @param {object} body
 * @returns {Promise<Blob>}
 */
export async function downloadSupplierPdf(body) {
  const res = await fetch('/api/pdf/supplier', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/pdf',
    },
    body: JSON.stringify({ ...body, _csrf: csrfToken() }),
  });
  if (!res.ok) {
    const t = await res.text();
    throw new Error(t || 'PDF fehlgeschlagen');
  }
  return res.blob();
}

/**
 * Datierten Preis anlegen (Editor). Doppelte Einträge erkennt der Server.
 * @param {{ item_id:number, supplier_id:number, price_type:string, amount:string, per_qty?:string, per_unit?:string,
 *           source?:string, price_date:string, document_ref?:string|null, note?:string|null, is_net?:boolean }} body
 */
export async function addPrice(body) {
  const res = await fetch('/api/prices/add', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ ...body, _csrf: csrfToken() }),
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok || !data.ok) {
    throw new Error(data.error || 'Preis speichern fehlgeschlagen');
  }
  return data;
}

/**
 * Bestelltexte in den Bestellverlauf sichern.
 * Wirft bei Fehlern; `err.permanent` = Daten ungültig (nicht erneut versuchen).
 * @param {{ round_uid: string, target_date?: string, status: 'draft'|'mailto'|'sent', blocks: object[] }} body
 */
export async function saveOrderArchive(body) {
  const json = JSON.stringify({ ...body, _csrf: csrfToken() });
  const res = await fetch('/api/order/archive', {
    method: 'POST',
    credentials: 'same-origin',
    // übersteht einen Seitenwechsel direkt danach; Browser erlauben das nur bis ~64 KB
    keepalive: json.length < 60000,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: json,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok || !data.ok) {
    const err = new Error(data.error || `Sichern fehlgeschlagen (HTTP ${res.status})`);
    err.permanent = res.status === 400 || res.status === 422;
    throw err;
  }
  return data;
}
