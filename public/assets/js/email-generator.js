const DEFAULT_ORDER_SUBJECT = 'Bestellung {{COMPANY}} {{TARGET_DATE}}';

const norm = (v) => String(v ?? '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '');

/**
 * Bestellzeile für die Mail:
 *   - 4x Tagliatelle, frisch (Beutel)
 *     Le Monelle Tagliatelle frisch 1kg fresco uovo · Art.-Nr. 2600037
 * Erste Zeile: eigene Bezeichnung (was gebraucht wird), zweite: Artikel des Lieferanten als Referenz.
 * Ältere Zeilen ohne `own` (nur `label`) bleiben einzeilig wie bisher.
 * @param {{ label: string, quantity: string, unit?: string, own?: string, supplierLabel?: string, sku?: string }} l
 */
export function formatCatalogMailLine(l) {
  const q = String(l.quantity ?? '').trim();
  const unit = String(l.unit ?? '').trim();
  const own = String(l.own ?? '').trim();
  const main = own || String(l.label ?? '').trim();
  if (!main) return '';
  let line = `- ${q}x ${main}${unit ? ` (${unit})` : ''}\n`;
  if (!own) return line;
  const supplierLabel = String(l.supplierLabel ?? '').trim();
  const sku = String(l.sku ?? '').trim();
  const ref = [];
  if (supplierLabel && norm(supplierLabel) !== norm(own)) ref.push(supplierLabel);
  if (sku) ref.push(`Art.-Nr. ${sku}`);
  if (ref.length) line += `   ${ref.join(' · ')}\n`;
  return line;
}

/** Menge als ganze positive Zahl (Text) oder der Grund, warum nicht. Gerundet wird nie. */
function wholeQuantity(raw) {
  const q = String(raw ?? '').trim().replace(',', '.');
  if (q.startsWith('-')) return { reason: 'negative Menge' };
  const m = /^\+?0*([1-9]\d*)(?:\.0*)?$/.exec(q);
  return m ? { quantity: m[1] } : { reason: 'keine ganze Menge' };
}

/**
 * Teilt eine Bestellung für die Schnellbestellung im Webshop auf.
 * `quickLines`: „Artikelnummer,Menge“ ohne Leerzeichen; `manual`: alles, was der Shop so nicht annimmt, mit Grund.
 * @param {object[]} lines
 * @param {string[]} [freeLines]
 * @returns {{ quickLines: string[], manual: { text: string, reason: string }[] }}
 */
export function splitQuickOrder(lines, freeLines) {
  const quickLines = [];
  const manual = [];
  for (const l of lines) {
    const sku = String(l.sku ?? '').trim();
    const { quantity, reason } = wholeQuantity(l.quantity);
    const reasons = [];
    if (!sku) reasons.push('ohne Art.-Nr.');
    else if (/[\s,]/.test(sku)) reasons.push('Art.-Nr. enthält Leerzeichen oder Komma');
    if (reason) reasons.push(reason);
    if (reasons.length) manual.push({ text: formatCatalogMailLine(l), reason: reasons.join(', ') });
    else quickLines.push(`${sku},${quantity}`);
  }
  for (const f of freeLines || []) manual.push({ text: `- ${f}\n`, reason: 'freie Position' });
  return { quickLines, manual };
}

/**
 * @param {{ subjectTemplate?: string, supplierName: string, targetDateFormatted: string, companyName?: string, appName?: string, userName?: string }} p
 */
export function buildMailSubject(p) {
  const tplRaw = p.subjectTemplate != null && String(p.subjectTemplate).trim() !== ''
    ? String(p.subjectTemplate)
    : DEFAULT_ORDER_SUBJECT;
  const company =
    String(p.companyName ?? '').trim() || String(p.appName ?? '').trim() || '';
  const appName = String(p.appName ?? '').trim();
  const supplier = String(p.supplierName ?? '').trim();
  const date = String(p.targetDateFormatted ?? '').trim();
  const user = String(p.userName ?? '').trim();
  let s = tplRaw
    .replaceAll('{{COMPANY}}', company)
    .replaceAll('{{APP_NAME}}', appName)
    .replaceAll('{{SUPPLIER}}', supplier)
    .replaceAll('{{USER}}', user)
    .replaceAll('{{TARGET_DATE}}', date)
    .replaceAll('{{DATE_TODAY}}', date)
    .replaceAll('[DATE_TODAY]', date);
  s = s.replace(/\s+/g, ' ').trim();
  return s;
}

/**
 * Client-side mail body preview (mirrors PHP EmailService placeholders).
 * Mit `quickOrder` stehen Schnellbestellung und Handpositionen vor dem sonst unveränderten Text.
 * @param {object} opts
 * @returns {{ subject: string, body: string, quickLines: string[] }}
 */
export function buildMailPreview(opts) {
  const {
    template,
    supplierName,
    targetDateFormatted,
    lines,
    freeLines,
    supplierNote,
    subjectTemplate,
    companyName,
    appName,
    userName,
    quickOrder = false,
  } = opts;

  const defaultBody = `Bestellung für {{TARGET_DATE}}\n\n{{LINES}}\n\n{{IF ADDONS}}Zusätzlich:\n{{ADDONS}}\n{{ENDIF}}\n{{SUPPLIER_NOTE}}`;
  let tpl = template && String(template).trim() !== '' ? String(template) : defaultBody;

  let linesBlock = '';
  for (const l of lines) {
    linesBlock += formatCatalogMailLine(l);
  }
  if (!linesBlock) linesBlock = '(keine Artikel)\n';

  let freeBlock = '';
  if (freeLines?.length) {
    for (const f of freeLines) {
      freeBlock += `- ${f}\n`;
    }
  }

  const noteBlock = supplierNote ? `Hinweis:\n${supplierNote}\n` : '';

  const user = String(userName ?? '').trim();
  let body = tpl
    .replaceAll('{{TARGET_DATE}}', targetDateFormatted)
    .replaceAll('{{DATE_TODAY}}', targetDateFormatted)
    .replaceAll('[DATE_TODAY]', targetDateFormatted)
    .replaceAll('{{SUPPLIER}}', supplierName)
    .replaceAll('{{USER}}', user)
    .replaceAll('{{LINES}}', linesBlock)
    .replaceAll('{{ADDONS}}', freeBlock)
    .replaceAll('{{SUPPLIER_NOTE}}', noteBlock);

  if (body.includes('{{IF ADDONS}}')) {
    const has = freeLines?.length > 0;
    body = body.replace(/\{\{IF ADDONS\}\}[\s\S]*?\{\{ENDIF\}\}/g, has ? '$&' : '');
    body = body.replaceAll('{{IF ADDONS}}', '').replaceAll('{{ENDIF}}', '');
  }

  const subject = buildMailSubject({
    subjectTemplate,
    supplierName,
    targetDateFormatted,
    companyName,
    appName,
    userName: user,
  });
  body = body.trim();
  if (!quickOrder) return { subject, body, quickLines: [] };

  const { quickLines, manual } = splitQuickOrder(lines, freeLines);
  const sections = [];
  if (quickLines.length) sections.push(`SCHNELLBESTELLUNG\n${quickLines.join('\n')}`);
  if (manual.length) {
    sections.push(`VON HAND BESTELLEN\n${manual.map((m) => `${m.text}   Grund: ${m.reason}`).join('\n')}`);
  }
  sections.push(`ALLE POSITIONEN\n${body}`);
  return { subject, body: sections.join('\n\n'), quickLines };
}

/**
 * @param {string} to
 * @param {string} subject
 * @param {string} body
 * @param {string} [cc]
 * @param {{devMode?: boolean, devEmail?: string}} [devOpts]
 */
export function mailtoLink(to, subject, body, cc, devOpts) {
  let actualTo = to;
  let actualCc = cc;
  let actualSubject = subject;

  if (devOpts?.devMode && devOpts?.devEmail) {
    actualTo = devOpts.devEmail;
    actualCc = '';
    actualSubject = `[TEST an ${to}] ${subject}`;
  }

  let q = `subject=${encodeURIComponent(actualSubject)}&body=${encodeURIComponent(body)}`;
  if (actualCc) {
    q += `&cc=${encodeURIComponent(actualCc)}`;
  }
  return `mailto:${encodeURIComponent(actualTo)}?${q}`;
}
