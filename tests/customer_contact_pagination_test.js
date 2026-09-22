const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/../app/Views/customer-contacts/index.php', 'utf8');
const start = source.indexOf('  function paginationHtml(meta){');
const end = source.indexOf('  function renderSearchResult', start);
const context = vm.createContext({});
vm.runInContext(source.slice(start, end), context);
const render = context.paginationHtml;
const middle = render({total:300,page:6,pages:12,from:126,to:150,per_page:25});
assert.match(middle, /126–150 von 300/);
assert.match(middle, /class="wc-pagination__link is-active" aria-current="page" aria-label="Seite 6"/);
assert.match(middle, /data-contact-search-page="5"/);
assert.match(middle, /data-contact-search-page="7"/);
assert.match(middle, /data-contact-search-page="1"/);
assert.match(middle, /data-contact-search-page="12"/);
assert.equal((middle.match(/wc-pagination__ellipsis/g)||[]).length, 2);
assert.doesNotMatch(middle, /uk-button-primary/);
assert.match(middle, /<label>Einträge pro Seite <select/);
for (const size of [25,50,100]) {
  assert.match(render({per_page:size}), new RegExp('value="'+size+'" selected'));
}
const empty = render({total:0,page:1,pages:1,from:0,to:0});
assert.match(empty, /0–0 von 0/);
assert.equal((empty.match(/disabled aria-disabled="true"/g)||[]).length, 2);
const last = render({total:300,page:12,pages:12,from:276,to:300});
assert.match(last, /data-contact-search-page="13" disabled aria-disabled="true"/);
console.log('customer contact pagination tests passed');
