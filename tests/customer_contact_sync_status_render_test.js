const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(__dirname + '/../app/Views/customer-contacts/index.php', 'utf8');
const renderer = source.slice(source.indexOf('  function escapeHtml'), source.indexOf("  var input=document.getElementById('customerContactLiveSearch')"));
const context = vm.createContext({});
vm.runInContext(renderer, context);
for (const [label, css] of [['Outlook: Synchronisiert','uk-label-success'], ['Outlook: Ausstehend','uk-label-warning'], ['Outlook: Fehler','uk-label-danger'], ['Outlook: Nicht synchronisiert','']]) {
  const html = context.renderContactRow({id:7, customer_id:9, outlook_sync:{label, class:css}});
  assert.ok(html.includes(label));
  assert.ok(html.includes('uk-label '+css));
}
assert.ok(context.renderContactRow({}).includes('Outlook: Status unbekannt'));
const escaped = context.renderContactRow({outlook_sync:{label:'<img src=x onerror=alert(1)>', class:'" onclick="alert(1)'}});
assert.ok(!escaped.includes('<img'));
assert.ok(!escaped.includes('onclick='));
console.log('customer_contact_sync_status_render_test: ok');
