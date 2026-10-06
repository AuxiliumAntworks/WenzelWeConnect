'use strict';
// Browser geometry is checked with the isolated tenant_toolbar_router.php fixture.
// These fast client regressions cover action dispatch without any HTTP requests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../public/assets/admin/tenant-toolbar.js'), 'utf8');
function element(classes = []) {
  const listeners = {};
  const attributes = {};
  return {
    classList: {contains: value => classes.includes(value), add: (...values) => classes.push(...values), remove: value => classes.splice(classes.indexOf(value), 1)},
    style: {setProperty() {}}, disabled: false, hidden: false, children: [], form: null,
    setAttribute(name, value) { attributes[name] = value; }, getAttribute(name) { return attributes[name] ?? null; },
    append(child) { this.children.push(child); child.parentElement = this; }, before() {}, closest() { return null; },
    getClientRects() { return this.hidden ? [] : [{}]; }, getBoundingClientRect() { return {height: 72}; },
    matches() { return this.disabled || this.fieldsetDisabled; },
    addEventListener(type, handler) { listeners[type] = handler; },
    click() { if (!this.disabled) listeners.click?.(); },
    listeners
  };
}
function fixture(buttons, hasSwitcher = true, nested = false) {
  const shell = element(['w-tabs-shell']), switcher = element(), navbar = element(), main = element();
  shell.append(switcher);
  const header = element(), asset = element(), workspace = element(), fixed = element(), wrapper = nested ? element() : shell;
  header.parentElement = main;
  asset.hidden = true; asset.getBoundingClientRect = () => ({height: 0}); asset.previousElementSibling = header;
  workspace.getBoundingClientRect = () => ({height: 0}); workspace.previousElementSibling = asset;
  fixed.position = 'fixed'; fixed.previousElementSibling = workspace;
  wrapper.previousElementSibling = fixed; wrapper.parentElement = main;
  if (nested) wrapper.append(shell);
  shell.closest = selector => selector === 'main' ? main : null;
  const document = {
    readyState: 'complete', documentElement: element(), body: element(),
    querySelector: selector => ({'.wc-tenant-switcher': hasSwitcher ? switcher : null, 'body > .w-top': navbar, 'main': main, '[data-tenant-save]': buttons[0] || null}[selector]),
    querySelectorAll: () => buttons, createElement: () => element()
  };
  let refresh;
  vm.runInNewContext(source, {
    document, window: {addEventListener() {}}, getComputedStyle: element => ({visibility: 'visible', position: element.position || 'static', display: element.hidden ? 'none' : 'block'}),
    ResizeObserver: class {observe() {}}, MutationObserver: class {constructor(callback) {refresh = callback;} observe() {}}
  });
  return {save: shell.children.find(child => child.type === 'button'), refresh, shell, header, workspace, fixed, wrapper};
}
function submit(form = {}) {
  const button = element(); button.form = form; button.calls = 0;
  button.click = () => { button.calls++; button.onclick?.(); };
  return button;
}
for (const nested of [false, true]) {
  const joined = fixture([], true, nested);
  assert.equal(joined.header.classList.contains('wc-tenant-toolbar-previous'), true, 'join the previous surface through asset/workspace siblings');
  assert.equal(joined.shell.classList.contains('wc-tenant-toolbar-join'), true);
  assert.equal(joined.wrapper.classList.contains('wc-tenant-toolbar-join'), true, 'neutral first-child wrappers also lose top margin');
  assert.equal(joined.workspace.classList.contains('wc-tenant-toolbar-previous'), false);
  assert.equal(joined.fixed.classList.contains('wc-tenant-toolbar-previous'), false);
  const notice = element(); notice.previousElementSibling = joined.header;
  joined.wrapper.previousElementSibling = notice; joined.refresh();
  assert.equal(notice.classList.contains('wc-tenant-toolbar-previous'), true);
  assert.equal(joined.header.classList.contains('wc-tenant-toolbar-previous'), false);
  joined.wrapper.previousElementSibling = joined.header; joined.refresh();
  assert.equal(joined.header.classList.contains('wc-tenant-toolbar-previous'), true, 'reconnect after a notice is dismissed');
  assert.equal(notice.classList.contains('wc-tenant-toolbar-previous'), false);
}
assert.equal(fixture([], false).header.classList.contains('wc-tenant-toolbar-previous'), false, 'unrelated headers keep their corners and spacing');
const direct = submit();
let action = 'send_test_mail'; direct.onclick = () => { action = 'save_mail_settings'; };
let test = fixture([direct]);
assert.equal(test.save.getAttribute('aria-label'), 'Speichern');
assert.equal(test.save.title, 'Speichern');
assert.equal(test.save.type, 'button');
assert.equal(test.save.innerHTML.includes('aria-hidden="true"'), true);
test.save.click(); assert.equal(direct.calls, 1); assert.equal(action, 'save_mail_settings', 'original onclick must reset any previous test-mail action');
direct.fieldsetDisabled = true; test.refresh(); assert.equal(test.save.disabled, true);
test.save.click(); assert.equal(direct.calls, 1, 'disabled fieldsets are respected');
direct.fieldsetDisabled = false; direct.disabled = true; test.refresh(); assert.equal(test.save.disabled, true);
direct.disabled = false; direct.setAttribute('aria-disabled', 'true'); test.refresh(); assert.equal(test.save.disabled, true);
direct.setAttribute('aria-disabled', 'false'); test.refresh(); assert.equal(test.save.disabled, false);
direct.hidden = true; test.refresh(); assert.equal(test.save.disabled, true, 'hidden action cannot be invoked');
direct.hidden = false; direct.form = null; test.refresh(); assert.equal(test.save.disabled, true, 'detached form cannot be invoked');
const first = submit(), second = submit(); test = fixture([first, second]);
assert.equal(test.save.disabled, true, 'never choose arbitrarily between independent forms');
second.hidden = true; test.refresh(); test.save.click(); assert.equal(first.calls, 1); assert.equal(second.calls, 0);
second.hidden = false; second.form = first.form; test.refresh(); assert.equal(test.save.disabled, false, 'duplicate controls for the same form are allowed');
assert.equal(fixture([]).save, undefined, 'no icon on preview-only or read-only pages without direct save');
assert.equal(fixture([submit()], false).save, undefined, 'no toolbar on pages without tenant tabs');
console.log('Tenant toolbar: direct save/onclick, hidden/disabled/fieldset locks, ambiguous scopes, preview-only and non-tenant pages passed.');
