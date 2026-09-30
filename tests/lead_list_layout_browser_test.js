'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true, channel:process.env.PLAYWRIGHT_CHANNEL || undefined});
 try {
  const page = await browser.newPage();
  for (const mode of ['rows', 'deleted', 'long-status', 'empty']) {
   const html = execFileSync('php', [path.join(__dirname, 'support/lead_list_layout_page.php'), mode], {encoding:'utf8'});
   for (const width of [1920, 1440, 1024, 780, 390, 320]) {
    await page.setViewportSize({width, height:900});
    await page.setContent(html);
    for (const file of ['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/design-system/wc-design-system.css', 'assets/admin/leads.css']) {
     await page.addStyleTag({path:path.join(__dirname, '../public', file)});
    }
    await page.addScriptTag({path:path.join(__dirname, '../public/assets/admin/row-link.js')});
    assert.equal(await page.getByText('Leadübersicht', {exact:true}).count(), 0);
    assert.equal(await page.locator('.wc-card__subtitle').count(), 0);
    assert.equal(await page.locator('thead th').nth(4).textContent(), 'Verant.');
    assert.equal(await page.locator('.w-lead-period-jumps').count(), mode === 'empty' ? 0 : 1);
    assert.equal(await page.locator('a[href*="/leads/edit"], form[action*="/leads/delete"]').count(), 0);
    if (mode !== 'empty') {
     const statusCell = page.locator('.js-lead-row td').nth(5);
     assert.equal(await statusCell.evaluate(element => getComputedStyle(element).whiteSpace), 'nowrap');
     assert.ok(await statusCell.evaluate(element => element.scrollWidth <= element.clientWidth));
     const responsible = page.getByRole('button', {name:'Muster, Maria', exact:true});
     assert.equal(await responsible.textContent(), 'MM');
     assert.equal(await responsible.getAttribute('title'), 'Muster, Maria');
     assert.equal(JSON.parse(await responsible.getAttribute('uk-tooltip')).title, 'Muster, Maria');
     const responsibleBox = await responsible.boundingBox();
     assert.ok(responsibleBox.width >= 44 && responsibleBox.height >= 44);
     const details = page.getByRole('link', {name:'Details', exact:true});
     assert.equal(await details.count(), 1);
     assert.equal(await details.getAttribute('href'), '/system/leads/show?id=1');
     assert.equal(await details.getAttribute('title'), 'Details');
     assert.equal((await details.textContent()).trim(), '');
     assert.equal(await details.locator('[uk-icon="search"][aria-hidden="true"]').count(), 1);
     const box = await details.boundingBox();
     assert.ok(box.width >= 44 && box.height >= 44, `Details click target: ${width} ${mode}`);
     await details.focus();
     assert.ok(await details.evaluate(element => element.matches(':focus-visible')));
     assert.equal(await page.locator('.js-lead-row').getAttribute('data-row-link'), await details.getAttribute('href'));
    }
    const boxes = await page.evaluate(() => {
     const header = document.querySelector('header').getBoundingClientRect();
     const card = document.querySelector('section').getBoundingClientRect();
     const wrap = document.querySelector('.wc-table-wrap').getBoundingClientRect();
     return {aligned: Math.abs(header.left-card.left)<1 && Math.abs(header.right-card.right)<1,
      inset: wrap.left-card.left, overflow: document.documentElement.scrollWidth>innerWidth};
    });
    assert.ok(boxes.aligned, `Aligned surface: ${width} ${mode}`);
    assert.ok(boxes.inset <= 1, 'Table uses full card width');
    assert.equal(boxes.overflow, false, `Page overflow: ${width} ${mode}`);
    const corners = await page.locator('.wc-table-wrap').evaluate(element => {
     const style = getComputedStyle(element);
     return [style.borderTopLeftRadius, style.borderTopRightRadius, style.borderBottomLeftRadius];
    });
    assert.equal(corners[0], mode !== 'empty' ? '0px' : corners[2], `Top left corner: ${width} ${mode}`);
    assert.equal(corners[1], mode !== 'empty' ? '0px' : corners[2], `Top right corner: ${width} ${mode}`);
    assert.notEqual(corners[2], '0px', 'Bottom corners retain their radius');
    const border = await page.locator('.wc-table-wrap').evaluate(element => {
     const top = getComputedStyle(element);
     const divider = element.querySelector('.w-lead-period-divider td');
     return {width: top.borderTopWidth, line: top.borderTop,
      bottom: divider ? getComputedStyle(divider).borderBottom : null};
    });
    assert.equal(border.width, mode !== 'empty' ? '1px' : '0px', `Conditional top border: ${width} ${mode}`);
    if (mode !== 'empty') assert.equal(border.line, border.bottom, 'Top line matches the lower header divider');
    if (width === 1440 && mode === 'rows') await page.screenshot({path:'/tmp/lead-list-layout.png'});
   }
  }
  console.log('Lead list surface and accessible details-only actions: active, deleted and empty at six widths.');
 } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode=1;});
