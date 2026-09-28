'use strict';
const assert = require('node:assert/strict');
const {parse} = require('../public/assets/admin/offer-loading-import.js');
const example = [
  '1x 120 x 80 x 190 cm, 230 kg',
  '2x 120 x 80 x 125 cm, 144 kg',
  '1x 200 x 120 x 90 cm, 190 kg',
  '1x 115 x 103 x 206 cm, 185 kg',
  '1x 140 x 123 x 210 cm, 408 kg'
].join('\\\r\n');
const result = parse(example);
assert.deepEqual(result.errors, []);
assert.equal(result.rows.length, 5);
assert.deepEqual(result.rows[1], {quantity:'2', dimensions:'120 x 80 cm', height_cm:'125', weight_kg:'144'});
assert.equal(result.rows.reduce((sum, row) => sum + Number(row.quantity), 0), 6);
assert.equal(result.rows.reduce((sum, row) => sum + Number(row.weight_kg), 0), 1157);
assert.equal(parse(example, 'unit').rows[1].weight_kg, '288');
assert.deepEqual(parse(' 2 × 120,5 X 80.25 * 190,5 CM; 1.234,50 KG ').rows[0], {
  quantity:'2', dimensions:'120.5 x 80.25 cm', height_cm:'190.5', weight_kg:'1234.5'
});
for (const text of ['', '0x 120 x 80 x 190 cm, 230 kg', '1x 0 x 80 x 190 cm, 230 kg',
  '1x 120 x 80 x 190 mm, 230 kg', '1x 120 x 80 x 190 cm, -230 kg',
  '1x 120 x 80 x 190 cm, 230 kg EXTRA', '1x 120 x 80 cm, 230 kg',
  '1.5x 120 x 80 x 190 cm, 230 kg', '1x 120 x 80 x 190 cm, 1,234.50 kg',
  '1x 120 x 80 x 190 cm, 230 kg\n'.repeat(101), 'x'.repeat(20001)]) {
  assert.ok(parse(text).errors.length, text);
}
assert.match(parse('1x 120 x 80 x 190 cm, 230 kg\\\ninvalid').errors[0], /^Zeile 2:/);
console.log('Loading import parser tests passed.');
