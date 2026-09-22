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
    console.log('Pagination stays flat inside cards, including live results, at 1280/768/390/320px.');
  } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode = 1;});
