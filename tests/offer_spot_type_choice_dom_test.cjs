'use strict';
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const fs=require('node:fs');
const path=require('node:path');
const {JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..');
function render(state) {
 const html=execFileSync('php',['tests/support/intermodal_fixed_page.php','block-spot',state],{cwd:root,encoding:'utf8'});
 const dom=new JSDOM(html,{url:'https://fixture.test/',runScripts:'outside-only'});
 const w=dom.window;
 for(const script of w.document.querySelectorAll('script')) {
  if(script.src) {
   const filename=new URL(script.src).pathname;
   if(filename.startsWith('/assets/admin/') && !script.defer) w.eval(fs.readFileSync(path.join(root,'public',filename),'utf8'));
  } else w.eval(script.textContent);
 }
 return dom;
}
const dom=render('empty'), d=dom.window.document;
const choices=()=>[...d.querySelectorAll('select[name^="spot_ltl_relations"][name$="[spot_type]"]')];
assert.equal(choices().length,0);
d.getElementById('addSpotLtlRelation').click();
let select=choices()[0];
assert.equal(select.value,'');assert.equal(select.options[0].text,'Bitte wählen');
assert.equal(select.required,true);assert.equal(select.checkValidity(),false);
select.value='piecegut';assert.equal(select.checkValidity(),true);
d.querySelector('.js-duplicate-ltl-relation').click();
assert.deepEqual(choices().map(x=>x.value),['piecegut','piecegut']);
d.getElementById('addSpotLtlRelation').click();
assert.deepEqual(choices().map(x=>x.value),['piecegut','piecegut','']);
assert.equal(choices()[2].checkValidity(),false);
choices()[2].value='ltl';assert.equal(choices()[2].checkValidity(),true);
choices()[2].value='';d.querySelectorAll('.js-remove-ltl-relation')[2].click();
assert.equal(choices().length,2);
assert.equal(d.querySelectorAll('[data-offer-overview-back]').length,1);
assert.ok(d.querySelector('.wc-page-header [data-offer-overview-back]'));
dom.window.close();
const existing=render('mixed');
const savedChoices=[...existing.window.document.querySelectorAll('select[name^="spot_ltl_relations"][name$="[spot_type]"]')];
assert.equal(savedChoices.length,2);
for(const field of savedChoices) {
 assert.ok(['ltl','piecegut'].includes(field.value));assert.equal(field.checkValidity(),true);
}
existing.window.close();
console.log('Spot type DOM: empty, choose, add, duplicate, remove, saved values, header back passed');
