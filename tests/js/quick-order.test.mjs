// Aufruf: node --test tests/js/*.test.mjs   (nur Node nötig, keine Pakete)
import test from 'node:test';
import assert from 'node:assert/strict';
import { buildMailPreview, splitQuickOrder } from '../../public/assets/js/email-generator.js';

const line = (over = {}) => ({
  label: 'Tagliatelle frisch – Art.-Nr. 2600037',
  own: 'Tagliatelle',
  supplierLabel: 'Le Monelle Tagliatelle',
  sku: '2600037',
  unit: 'Beutel',
  quantity: '4',
  ...over,
});

const preview = (over = {}) => buildMailPreview({
  supplierName: 'Transgourmet',
  targetDateFormatted: '30.12.2026',
  lines: [],
  freeLines: [],
  supplierNote: '',
  ...over,
});

const reasons = (over) => splitQuickOrder([line(over)], []).manual.map((m) => m.reason);

test('ganze Menge wird Artikelnummer,Menge ohne Leerzeichen', () => {
  assert.deepEqual(splitQuickOrder([line()], []), { quickLines: ['2600037,4'], manual: [] });
});

test('2.0 ist eine ganze Menge', () => {
  assert.deepEqual(splitQuickOrder([line({ quantity: '2.0' })], []).quickLines, ['2600037,2']);
});

test('1,5 wird nicht gerundet, sondern von Hand bestellt', () => {
  for (const quantity of ['1.5', '1,5']) {
    assert.deepEqual(splitQuickOrder([line({ quantity })], []).quickLines, []);
    assert.deepEqual(reasons({ quantity }), ['keine ganze Menge']);
  }
});

test('auch winzige Nachkommastellen werden nicht weggerundet', () => {
  assert.deepEqual(reasons({ quantity: '1.00000000000000000001' }), ['keine ganze Menge']);
});

test('negative Menge wird von Hand bestellt', () => {
  assert.deepEqual(reasons({ quantity: '-2' }), ['negative Menge']);
});

test('fehlende Art.-Nr. wird von Hand bestellt', () => {
  assert.deepEqual(reasons({ sku: '' }), ['ohne Art.-Nr.']);
});

test('mehrere Gründe stehen zusammen', () => {
  assert.deepEqual(reasons({ sku: '', quantity: '1.5' }), ['ohne Art.-Nr., keine ganze Menge']);
});

test('Art.-Nr. mit Leerzeichen oder Komma würde das Format brechen', () => {
  for (const sku of ['26 00037', '2600037,1']) {
    assert.deepEqual(splitQuickOrder([line({ sku })], []).quickLines, []);
    assert.deepEqual(reasons({ sku }), ['Art.-Nr. enthält Leerzeichen oder Komma']);
  }
});

test('freie Position wird von Hand bestellt', () => {
  const r = splitQuickOrder([], ['2x Karton Servietten']);
  assert.deepEqual(r.quickLines, []);
  assert.deepEqual(r.manual, [{ text: '- 2x Karton Servietten\n', reason: 'freie Position' }]);
});

test('Mailtext: alle drei Abschnitte, bisheriger Text unverändert am Ende', () => {
  const opts = {
    template: 'Hallo {{SUPPLIER}},\n{{LINES}}{{IF ADDONS}}Zusätzlich:\n{{ADDONS}}{{ENDIF}}\nGruß',
    lines: [line(), line({ own: 'Sahne', supplierLabel: '', sku: '11', quantity: '1.5', unit: 'Karton' })],
    freeLines: ['2x Servietten'],
  };
  const old = preview(opts);
  const neu = preview({ ...opts, quickOrder: true });
  assert.equal(
    neu.body,
    'SCHNELLBESTELLUNG\n2600037,4\n\n' +
      'VON HAND BESTELLEN\n' +
      '- 1.5x Sahne (Karton)\n   Art.-Nr. 11\n   Grund: keine ganze Menge\n' +
      '- 2x Servietten\n   Grund: freie Position\n\n' +
      `ALLE POSITIONEN\n${old.body}`,
  );
  assert.equal(neu.subject, old.subject);
  assert.deepEqual(neu.quickLines, ['2600037,4']);
});

test('leere Abschnitte fehlen', () => {
  const nurSchnell = preview({ lines: [line()], quickOrder: true });
  assert.ok(!nurSchnell.body.includes('VON HAND BESTELLEN'));
  const nurHand = preview({ lines: [line({ sku: '' })], quickOrder: true });
  assert.ok(!nurHand.body.includes('SCHNELLBESTELLUNG'));
  assert.ok(nurHand.body.startsWith('VON HAND BESTELLEN\n'));
  assert.deepEqual(nurHand.quickLines, []);
});

test('ohne Schalter bleibt der Text wie bisher', () => {
  const r = preview({ lines: [line()], freeLines: ['2x Servietten'] });
  assert.equal(
    r.body,
    'Bestellung für 30.12.2026\n\n- 4x Tagliatelle (Beutel)\n   Le Monelle Tagliatelle · Art.-Nr. 2600037\n\n\nZusätzlich:\n- 2x Servietten',
  );
  assert.deepEqual(r.quickLines, []);
});
