const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const dir = process.argv[2];
(async () => {
  const browser = await chromium.launch({headless: true, executablePath: '/Users/wernermoritz/Library/Caches/ms-playwright/chromium_headless_shell-1243/chrome-headless-shell-mac-arm64/chrome-headless-shell'});
  const results = [];
  try {
    for (const variant of ['existing', 'new', 'double', 'sysadmin']) {
      for (const width of [1440, 390]) {
        const page = await browser.newPage({viewport: {width, height: 900}});
        const errors = []; page.on('pageerror', e => errors.push(e.message));
        await page.goto('file://' + dir + '/' + variant + '.html');
        await page.waitForTimeout(300);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), variant + width + ' horizontal scroll');
        const tenant = page.locator('#user-tenant'), role = page.locator('#user-tenant-role');
        if (variant !== 'sysadmin') {
          const tb = await tenant.boundingBox(), rb = await role.boundingBox();
          const lt = await page.locator('label[for="user-tenant"]').boundingBox(), lr = await page.locator('label[for="user-tenant-role"]').boundingBox();
          if (width === 1440) { assert.ok(Math.abs(tb.y - rb.y) < 1 && Math.abs(lt.y - lr.y) < 1 && Math.abs(tb.height - rb.height) < 1, variant + ' fields not aligned'); assert.ok(rb.x > tb.x + 100, variant + ' not two columns'); }
          else assert.ok(rb.y > tb.y + tb.height, variant + ' mobile not stacked');
          const visibleGroups = await role.evaluate(s => [...s.querySelectorAll('optgroup')].filter(g => !g.disabled).map(g => g.label));
          const tenantName = await tenant.evaluate(s => s.selectedOptions[0].value ? s.selectedOptions[0].text : '');
          assert.deepEqual(visibleGroups, tenantName ? [tenantName] : [], variant + ' role groups ' + JSON.stringify(visibleGroups));
        } else assert.equal(await role.count(), 0, 'sysadmin role field');
        await page.screenshot({path: `${dir}/shots/${variant}-${width}.png`, fullPage: true});
        if (variant === 'new' && width === 1440) {
          // Required errors: submit empty -> tenant marked, focus, message; then pick tenant -> role required.
          await page.locator('button[type=submit]').click();
          assert.equal(await tenant.getAttribute('aria-invalid'), 'true', 'tenant not marked');
          assert.ok(await page.locator('#user-tenant-error').isVisible(), 'tenant error hidden');
          assert.equal(await page.evaluate(() => document.activeElement.id), 'user-tenant', 'focus not on tenant');
          await page.waitForTimeout(600); assert.equal(await page.evaluate(id => getComputedStyle(document.getElementById(id)).borderTopColor, 'user-tenant'), 'rgb(180, 35, 24)', 'tenant border not red');
          await page.screenshot({path: `${dir}/shots/new-fehler-mandant-1440.png`, fullPage: true});
          await tenant.selectOption('3');
          assert.equal(await tenant.getAttribute('aria-invalid'), null, 'tenant error not cleared');
          assert.equal(await role.isDisabled(), false, 'role stays disabled');
          await page.locator('button[type=submit]').click();
          assert.equal(await role.getAttribute('aria-invalid'), 'true', 'role not marked');
          assert.ok((await page.locator('#user-tenant-role-error').innerText()).includes('Rolle'), 'role message');
          await page.waitForTimeout(600); assert.equal(await page.evaluate(id => getComputedStyle(document.getElementById(id)).borderTopColor, 'user-tenant-role'), 'rgb(180, 35, 24)', 'role border not red');
          await page.screenshot({path: `${dir}/shots/new-fehler-rolle-1440.png`, fullPage: true});
          await role.selectOption('18');
          assert.equal(await role.getAttribute('aria-invalid'), null, 'role error not cleared');
          // Switching tenant resets a role of the former tenant.
          await tenant.selectOption('1');
          assert.equal(await role.inputValue(), '', 'foreign role kept after tenant switch');
          await role.selectOption('8');
          assert.equal(await role.inputValue(), '8', 'role id of new tenant');
          let foreign = false; try { await role.selectOption('18', {timeout: 1000}); } catch { foreign = true; }
          assert.ok(foreign && await role.inputValue() === '8', 'role of another tenant selectable');
          await page.locator('button[type=submit]').click();
          assert.equal(await page.evaluate(() => document.body.dataset.submitted), '1', 'valid form not submitted');
        }
        assert.deepEqual(errors, [], 'JS errors ' + errors.join('|'));
        results.push(variant + '@' + width + ' ok');
        await page.close();
      }
    }
  } finally { await browser.close(); }
  console.log(results.join('\n'));
})().catch(e => { console.error(e); process.exit(1); });
