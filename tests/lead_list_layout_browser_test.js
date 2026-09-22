'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true, channel:process.env.PLAYWRIGHT_CHANNEL || undefined});
 try {
  const page = await browser.newPage();
  for (const mode of ['rows', 'empty']) {
   const html = execFileSync('php', [path.join(__dirname, 'support/lead_list_layout_page.php'), mode], {encoding:'utf8'});
   for (const width of [1920, 1440, 1024, 780, 390, 320]) {
    await page.setViewportSize({width, height:900});
    await page.setContent(html);
    for (const file of ['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/design-system/wc-design-system.css', 'assets/admin/leads.css']) {
     await page.addStyleTag({path:path.join(__dirname, '../public', file)});
    }
    assert.equal(await page.getByText('Leadübersicht', {exact:true}).count(), 0);
    assert.equal(await page.locator('.wc-card__subtitle').count(), 0);
    assert.equal(await page.locator('.w-lead-period-jumps').count(), mode === 'empty' ? 0 : 1);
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
    assert.equal(corners[0], mode === 'rows' ? '0px' : corners[2], `Top left corner: ${width} ${mode}`);
    assert.equal(corners[1], mode === 'rows' ? '0px' : corners[2], `Top right corner: ${width} ${mode}`);
    assert.notEqual(corners[2], '0px', 'Bottom corners retain their radius');
    const border = await page.locator('.wc-table-wrap').evaluate(element => {
     const top = getComputedStyle(element);
     const divider = element.querySelector('.w-lead-period-divider td');
     return {width: top.borderTopWidth, line: top.borderTop,
      bottom: divider ? getComputedStyle(divider).borderBottom : null};
    });
    assert.equal(border.width, mode === 'rows' ? '1px' : '0px', `Conditional top border: ${width} ${mode}`);
    if (mode === 'rows') assert.equal(border.line, border.bottom, 'Top line matches the lower header divider');
    if (width === 1440 && mode === 'rows') await page.screenshot({path:'/tmp/lead-list-layout.png'});
   }
  }
  console.log('Lead list surface: aligned, full width, no redundant heading; populated and empty at six widths.');
 } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode=1;});
