'use strict';
// Unit-level request binding only; no browser or network is used.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/../public/assets/admin/newsletters.js', 'utf8');
const start = source.indexOf('  function newsletterFetch(');
const end = source.indexOf('\n  function esc(', start);
assert.ok(start >= 0 && end > start);
const values = {_lead_tenant: '2', _lead_context: 'signed original tenant', _lead_signature: 'signature', newsletter_context: 'signed newsletter tenant', newsletter_signature: 'newsletter signature'};
let enabled = true;
let received;
const sandbox = {
  URL, URLSearchParams,
  document: {querySelector: selector => {
    if (!enabled) return null;
    const field = selector => {
      const key = selector.match(/name="([^"]+)"/)[1];
      return Object.hasOwn(values, key) ? {value: values[key]} : null;
    };
    return selector === '[data-newsletter-context]' ? {querySelector: field} : field(selector);
  }},
  window: {location: {href: 'https://local.example.test/system/newsletters?tenant=1'}, fetch: (url, options) => {received = {url, options}; return Promise.resolve(received);}}
};
vm.createContext(sandbox);
vm.runInContext(source.slice(start, end), sandbox);
(async () => {
  await sandbox.newsletterFetch('/system/leads/contact-search?q=synthetic&tenant=1#results');
  assert.equal(received.url, '/system/leads/contact-search?q=synthetic&tenant=2#results');
  for (const body of ['_csrf=fixture&campaign_id=31', new URLSearchParams({_csrf: 'fixture', campaign_id: '31'})]) {
    await sandbox.newsletterFetch('/system/newsletters/process', {method: 'POST', body});
    const data = new URLSearchParams(received.options.body);
    assert.equal(received.url, '/system/newsletters/process?tenant=2');
    for (const [key, value] of Object.entries(values)) assert.equal(data.get(key), value);
    assert.equal(data.get('_csrf'), 'fixture');
    assert.equal(data.get('campaign_id'), '31');
  }
  enabled = false;
  await sandbox.newsletterFetch('/system/newsletters/process', {method: 'POST', body: '_csrf=legacy'});
  assert.equal(received.url, '/system/newsletters/process');
  assert.equal(received.options.body, '_csrf=legacy');
  console.log('Newsletter requests retain original tenant and signed fields; legacy requests remain compatible.');
})().catch(error => {console.error(error); process.exitCode = 1;});
