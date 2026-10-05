'use strict';
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const vm = require('node:vm');
const path = require('node:path');
const html = execFileSync('php', ['tests/support/intermodal_fixed_page.php', 'block-spot', 'empty'], {cwd:path.resolve(__dirname,'..'), encoding:'utf8'});
const templates = html.match(/const addressHoursTemplates=(.*);/);
assert.ok(templates, 'New LTL addresses must include the shared FTL time fields');
const fn = html.match(/function stopRowHtml\([^]*?(?=  function stopEditorHtml)/);
assert.ok(fn, 'Dynamic stop renderer missing');
const sandbox = {addressHoursTemplates:JSON.parse(templates[1]), countryOpts:'', window:{WenzelSpotOptions:{countryHtml:()=>'<option value="AT">Österreich</option>'}}, escAttr:value=>String(value).replace(/&/g,'&amp;').replace(/"/g,'&quot;')};
vm.createContext(sandbox); vm.runInContext(fn[0], sandbox);
for (const side of ['sender','recipient']) {
    for (const index of [0,1,'__STOP_INDEX__']) {
        const rendered = sandbox.stopRowHtml('spot_ltl_relations',2,side,index,'AT','1010');
        const name = `spot_ltl_relations[2][${side}_stops][${index}][loading_schedule_hint]`;
        assert.ok(rendered.includes(`name="${name}"`), 'Time field must belong to its own stop');
        assert.ok(rendered.includes(side === 'sender' ? 'Ladezeiten (optional)' : 'Entladezeiten (optional)'));
        assert.ok(rendered.includes('data-editorjs="off"'), 'Keep the explicitly requested FTL plain text field');
        assert.equal((rendered.match(/data-spot-address-hours-input/g)||[]).length,1);
        assert.ok(!rendered.includes('__STOP_NAME__'));
    }
}
console.log('new LTL address time fields and additional-stop templates passed');
