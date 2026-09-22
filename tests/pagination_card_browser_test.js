'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {chromium} = require('playwright');

(async () => {
  const source = fs.readFileSync(path.join(__dirname, '../app/Views/customer-contacts/index.php'), 'utf8');
  const context = vm.createContext({});
  vm.runInContext(source.slice(source.indexOf('  function paginationHtml(meta){'), source.indexOf('  function renderSearchResult')), context);
  const pager = context.paginationHtml({total:328, page:1, pages:14, from:1, to:25, per_page:25});
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage();
    for (const width of [1280, 768, 390, 320]) {
      await page.setViewportSize({width, height:900});
      await page.setContent('<body class="wc-design-system"><div id="standalone">'+pager+'</div><div class="uk-card uk-card-default uk-card-body w-card"><div id="top">'+pager+'</div><div id="bottom"></div></div><div class="wc-card"><div id="modern">'+pager+'</div></div></body>');
      for (const file of ['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/design-system/wc-design-system.css']) {
        await page.addStyleTag({path:path.join(__dirname, '../public', file)});
      }
      // Live search replaces the inner markup; the card context must still apply.
      await page.locator('#bottom').evaluate((el, html) => {el.innerHTML = html;}, pager);
      for (const id of ['top', 'bottom', 'modern']) {
        const style = await page.locator('#'+id+' .wc-pagination').evaluate(el => {
          const s = getComputedStyle(el);
          return {border:s.borderTopWidth, shadow:s.boxShadow, radius:s.borderTopLeftRadius, background:s.backgroundColor, padding:s.paddingLeft};
        });
        assert.deepEqual(style, {border:'0px', shadow:'none', radius:'0px', background:'rgba(0, 0, 0, 0)', padding:'0px'}, `${id} at ${width}px`);
      }
      assert.equal(await page.locator('#standalone .wc-pagination').evaluate(el => getComputedStyle(el).borderTopWidth), '1px');
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `No overflow at ${width}px`);
      await page.locator('#top select').focus();
      assert.equal(await page.locator('#top select').evaluate(el => el === document.activeElement), true);
      if (width === 1280) await page.screenshot({path:require('node:os').tmpdir()+'/weconnect-pagination-card.png'});
    }
    // Check the actual contact view, not just isolated component markup.
    const html = require('node:child_process').execFileSync('php', [path.join(__dirname, 'support/customer_contact_list_page.php')], {encoding:'utf8'});
    for (const width of [1280, 768, 390, 320]) {
      await page.setViewportSize({width, height:900});
      await page.setContent(html.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '').replace(/<link\b[^>]*>/gi, ''));
      for (const file of ['vendor/uikit/uikit.min.css', 'assets/design-system/wc-design-system.css', 'assets/admin/admin-pro.css']) {
        await page.addStyleTag({path:path.join(__dirname, '../public', file)});
      }
      for (const dynamic of [false, true]) {
        for (const id of ['customerContactPaginationTop', 'customerContactPaginationBottom']) {
          if (dynamic) await page.locator('#'+id).evaluate((el, html) => {el.innerHTML = html;}, pager);
          const metrics = await page.locator('#'+id+' .wc-pagination').evaluate(el => {
            const s = getComputedStyle(el), r = el.getBoundingClientRect();
            const table = document.getElementById('customerContactResults').getBoundingClientRect();
            return {inCard:!!el.closest('.uk-card, .wc-card'), border:s.borderTopWidth, background:s.backgroundColor, left:r.left, right:r.right, top:r.top, bottom:r.bottom, tableLeft:table.left, tableRight:table.right, tableTop:table.top, tableBottom:table.bottom};
          });
          assert.equal(metrics.inCard, false);
          assert.equal(metrics.border, '1px');
          assert.notEqual(metrics.background, 'rgba(0, 0, 0, 0)');
          assert.ok(Math.abs(metrics.left - metrics.tableLeft) <= 1 && Math.abs(metrics.right - metrics.tableRight) <= 1, `Aligned at ${width}px`);
          const gap = id.endsWith('Top') ? metrics.tableTop - metrics.bottom : metrics.top - metrics.tableBottom;
          assert.ok(Math.abs(gap - 16) <= 1, `16px list gap, got ${gap} at ${width}px`);
        }
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `Contact page overflow at ${width}px`);
      }
      if (width === 1280) await page.screenshot({path:require('node:os').tmpdir()+'/weconnect-contact-pagination.png'});
    }
    console.log('Contact pagination is standalone, aligned and responsive before and after live results.');
  } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode = 1;});
