'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {parse} = require('../public/assets/admin/offer-fuel-import.js');
const expected = require('./support/offer_fuel_import_rows.json');
const headers = ['Dieselpreise von', 'bis', 'Aufschlag'];
const tsv = expected.map(row => row.join('\t')).join('\r\n');
const cases = [
  ['Excel', tsv, false],
  ['Excel headings', headers.join('\t')+'\n'+tsv, true],
  ['Text', expected.map(row=>row.filter(Boolean).join(' ')).join('\n'), false],
  ['Markdown', expected.map((row,i)=>'| '+row.join(' | ')+' |'+(i===0?'\n| --- | --- | --- |':'')).join('\n'), false],
  ['Stored pipes', expected.map(row=>row.join(' | ')).join('\n'), false],
  ['Empty lines', '\n\t\t\n'+tsv+'\n\t\t\n', false],
  ['Short note', expected.slice(0,-1).map(row=>row.join('\t')).join('\n')+'\n'+expected.at(-1)[0], false],
  ['Quoted', expected.map(row=>row.map(v=>'"'+v+'"').join('\t')).join('\n'), false]
].map(([name,input,hasHeaders])=> {
  const converted = parse(input,hasHeaders,headers);
  assert.deepEqual(converted.rows,expected,name);
  assert.deepEqual(converted.headers,headers,name);
  assert.equal(converted.columns,3);
  return {name,converted,expectedRows:expected};
});
assert.deepEqual(parse(tsv,false,['Dieselpreis-Bereich','Zuschlag','Hinweis']).headers,headers);
assert.deepEqual(parse(tsv,false,['Von EUR','Bis EUR','Zuschlag %']).headers,['Von EUR','Bis EUR','Zuschlag %']);
assert.deepEqual(parse('€ 1,925\tEUR 1,965\t0 %',false,headers).rows,[['€ 1,925','EUR 1,965','0 %']]);
for (const value of ['', '1,925\t1,965', '1,925\t1,965\t0%\textra',
  '1,925\t1,965\t', '1,925\t1,965\t0%\nkaputt', 'je weitere 0,04 €',
  'je weitere 0,04 €\n1,925\t1,965\t0%', '1,925\t1,965\t0%\nje weitere 0,04 €\tx\t',
  '<img onerror=alert(1)>\t1,965\t0%', '1,925\t"offen\t0%', '1,925\t1,965\t0%\n'.repeat(2001),
  'x'.repeat(1000001)]) assert.throws(()=>parse(value,false,headers),Error,value.slice(0,100));
assert.throws(()=>parse(tsv,false,['A|B','C','D']),/reservierte/);
assert.throws(()=>parse('Von\tBis\t\n'+tsv,true,headers),/Überschrift/);
assert.throws(()=>parse('1,925\t1,965\t0%\nje weitere '+'x'.repeat(20001),false,headers),/zu lang/);
if (process.argv[2]) fs.writeFileSync(process.argv[2],JSON.stringify(cases));
console.log('PASS: 14 exact prices + note, TSV/text/Markdown, headings, empty lines, quotes, malformed input and limits.');
