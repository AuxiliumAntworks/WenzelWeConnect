'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const script = fs.readFileSync(__dirname + '/../public/assets/admin/tender-status.js', 'utf8');
for (const current of ['draft', 'submitted', 'not_offered', 'won', 'lost']) {
    const listeners = {};
    const inputListeners = {};
    const reason = {value:'', required:false, setCustomValidity(message){this.message=message;},setAttribute(){},addEventListener(event, fn){inputListeners[event]=fn;}};
    const resume = current === 'not_offered' ? {querySelector:()=>reason} : null;
    const label = {};
    const area = current !== 'not_offered' ? {querySelector:selector=>selector === '[name="reason"]' ? reason : label} : null;
    const select = {value:current,addEventListener(event,fn){listeners[event]=fn;}};
    const stop = {};
    const form = {dataset:{currentStatus:current},querySelector(selector){return {'[name="status_code"]':select,'[data-status-resume]':resume,'[data-status-reason]':area,'[data-status-stop]':stop}[selector];}};
    vm.runInNewContext(script,{document:{querySelectorAll:()=>[form]}});
    if(area){
        assert.equal(area.hidden,true);
        for (const target of current === 'submitted' ? ['lost','not_offered'] : ['not_offered']) {
            select.value=target;listeners.change();assert.equal(area.hidden,false);assert.equal(reason.required,true);
            assert.equal(label.textContent,'Grund für „'+(target==='lost'?'Verloren':'Nicht angeboten')+'“');
            reason.value=' \t\n\u00a0 ';inputListeners.input();assert.ok(reason.message);
            reason.value='Keine passende Kapazität.';inputListeners.input();assert.equal(reason.message,'');
            select.value=current;listeners.change();assert.equal(area.hidden,true);assert.equal(reason.required,false);assert.equal(reason.message,'');
            select.value=target;listeners.change();assert.equal(reason.value,'Keine passende Kapazität.');assert.equal(reason.message,'');
            assert.equal(stop.hidden,target!=='not_offered');
        }
    }
    if(resume){select.value='draft';listeners.change();assert.equal(resume.hidden,false);assert.equal(reason.required,true);select.value='not_offered';listeners.change();assert.equal(reason.required,false);}
}
console.log('Status reason script: lost/not-offered from draft/submitted/won/lost, whitespace rejection, dynamic label, preserved input, no-op and resume passed.');
