'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const {execFileSync} = require('node:child_process');
const view = fs.readFileSync('app/Views/customers/show.php', 'utf8');
for (const [id, rowClass, countId, attributes, expected] of [
  ['w-customer-lead-filter-js-v1232', '.w-customer-lead-row', 'customerLeadFilterCount', {'data-total':'101'}, '101 gesamt'],
  ['w-customer-offer-filter-js-v1337', '.w-customer-offer-row', 'customerOfferFilterCount', {'data-total':'106','data-offer-total':'81'}, '81 gesamt'],
]) {
  const script = view.split('<script id="'+id+'">')[1].split('</script>')[0];
  const count = {textContent:''};
  const rows = Array.from({length:3}, () => ({hidden:false, getAttribute:()=>''}));
  const root = {getAttribute:key=>attributes[key] ?? null, querySelectorAll:key=>key===rowClass ? rows : []};
  const document = {getElementById:key=>key===countId ? count : (key==='customer-leads-activities' || key==='customer-tab-panel-offers' ? root : null)};
  vm.runInNewContext(script, {document});
  assert.ok(count.textContent.includes(expected), count.textContent);
}
const html=execFileSync('php',['tests/support/offer_list_filters_page.php','layout_rows=1'],{encoding:'utf8'});
assert.ok((html.match(/21\.09\.2026/g)||[]).length>=2,'Offer date differs between mobile and desktop');
assert.ok((html.match(/05\.10\.2026/g)||[]).length>=2,'Expiry differs between mobile and desktop');
assert.ok(!/\b(?:21\.09\.26|05\.10\.26)\b/.test(html),'Two-digit year remains');
console.log('Customer lead/offer counts with partial results and consistent offer dates passed.');
