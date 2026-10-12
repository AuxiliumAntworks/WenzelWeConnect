'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { parse } = require('../public/assets/admin/offer-insurance-import.js');
const cases = [
  {name:'two_columns', input:'€ 2.500,00\t€ 4,60\r\n€ 3.750,00\t€ 7,00\r\n', headers:false,
   expectedHeaders:['Versicherungssumme','Prämie SP'], expectedRows:[['€ 2.500,00','€ 4,60'],['€ 3.750,00','€ 7,00']]},
  {name:'three_columns', input:'Versicherungssumme bis EUR\tPrämie SP in EUR\tPrämie LP in EUR\r\n€ 2.500,00\t€ 2,84\t€ 5,69\r\n€ 3.750,00\t€ 4,33\t€ 8,64\r\n', headers:true,
   expectedHeaders:['Versicherungssumme bis EUR','Prämie SP in EUR','Prämie LP in EUR'], expectedRows:[['€ 2.500,00','€ 2,84','€ 5,69'],['€ 3.750,00','€ 4,33','€ 8,64']]},
  {name:'empty_cells', input:'\t€ 2,84\t\n€ 3.750,00\t\tauf Anfrage\n\t\t\n', headers:false,
   expectedHeaders:['Versicherungssumme','Prämie SP','Prämie LP'], expectedRows:[['','€ 2,84',''],['€ 3.750,00','','auf Anfrage']]},
  {name:'quoted', input:'\uFEFF"Versicherungssumme\nbis EUR"\t"Prämie \"\"SP\"\""\n"€ 2.500,00"\t"€ 2,84\npro Sendung"\n', headers:true,
   expectedHeaders:['Versicherungssumme bis EUR','Prämie "SP"'], expectedRows:[['€ 2.500,00','€ 2,84 pro Sendung']]},
  {name:'text_values', input:'über € 300.000,00\tauf Anfrage\t—\n0\t0,00\t0,00', headers:false,
   expectedHeaders:['Versicherungssumme','Prämie SP','Prämie LP'], expectedRows:[['über € 300.000,00','auf Anfrage','—'],['0','0,00','0,00']]},
  {name:'html_as_text', input:'<img src=x onerror=alert(1)>\t<script>alert(1)</script>', headers:false,
   expectedHeaders:['Versicherungssumme','Prämie SP'], expectedRows:[['<img src=x onerror=alert(1)>','<script>alert(1)</script>']]}
];
for (const item of cases) {
  const result = parse(item.input,item.headers,['Versicherungssumme','Prämie SP','Prämie LP']);
  assert.deepEqual(result.rows,item.expectedRows,item.name);
  assert.deepEqual(result.headers,item.expectedHeaders,item.name);
  assert.equal(result.columns,item.expectedHeaders.length,item.name);
  item.converted = result;
}
for (const input of ['', 'nur eine Spalte', '1\t2\t3\t4', '1\t2\n3\t4\t5', '1\t"offen', '1\t"a"b', '1\tA | B']) {
  assert.throws(()=>parse(input,false,[]),Error,input);
}
assert.throws(()=>parse('Kopf\tPrämie',true,[]),/fehlen/);
assert.throws(()=>parse('Kopf\t\n1\t2',true,[]),/Überschrift/);
assert.throws(()=>parse('1\t2\n'.repeat(2001),false,[]),/2.000/);
assert.throws(()=>parse('x'.repeat(1000001),false,[]),/zu groß/);
assert.deepEqual(parse('1\t2\t3',false,['Wert','Prämie']).headers,['Wert','Prämie','Spalte 3']);
assert.throws(()=>parse('1\t' + 'x'.repeat(20001),false,[]),/zu lang/);
assert.throws(()=>parse('1\t' + '€'.repeat(7000),false,[]),/zu lang/);
const output = process.argv[2];
if (output) fs.writeFileSync(output, JSON.stringify(cases,null,2)+'\n');
console.log('PASS: Excel TSV, 2/3 columns, headers, Euro/comma, empty cells, quoted multiline cells, text, limits and invalid input.');
