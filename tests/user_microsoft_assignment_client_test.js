'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
    constructor() { this.events = {}; this.attributes = {}; this.hidden = false; this.disabled = false; }
    addEventListener(name, fn) { this.events[name] = fn; }
    setAttribute(name, value) { this.attributes[name] = value; }
    trigger(name) { return this.events[name]?.(); }
}
class Option {
    constructor(value = '', textContent = '') { this.value = value; this.textContent = textContent; }
    cloneNode() { return new Option(this.value, this.textContent); }
}
class Select extends Element {
    constructor(kind, selected = '') {
        super(); this.dataset = {microsoftSource: kind, needsLoad: '0'};
        this.options = [new Option()]; if (selected) this.options.push(new Option(selected, selected));
        this.value = selected;
    }
    replaceChildren(...options) { this.options = options; this.value = options[0]?.value || ''; }
    append(option) { this.options.push(option); }
    setCustomValidity(value) { this.validation = value; }
}
function fixture(withToast = true) {
    const account = new Select('account', '7');
    const sources = [new Select('mailbox', '13'), new Select('appointments', 'a'), new Select('leads', 'l')];
    const refresh = new Element(), error = new Element(), group = new Element();
    group.dataset = {microsoftTenant: '2', hasBinding: '0'};
    group.querySelector = selector => ({'[data-microsoft-connection]':account, '[data-microsoft-refresh]':refresh, '[data-microsoft-error]':error}[selector]);
    group.querySelectorAll = () => sources;
    const form = {querySelector: selector => selector === '[name="_csrf"]' ? {value:'csrf-test'} : selector === '[name="microsoft_assignment_expected"]' ? {value:'signed-version'} : ({dataset:{sysadmin:'1'}}), querySelectorAll: () => []};
    const root = {dataset:{catalogUrl:'/system/users/microsoft-assignment-catalog',userId:'1'},closest:()=>form,querySelectorAll:()=>[group]};
    const document = {querySelectorAll:()=>[root],createElement:()=>new Option()};
    const requests = [], toasts = [];
    const window = {location:{origin:'https://weconnect.example.test'}};
    if (withToast) window.WenzelToast = {show: message => toasts.push(message)};
    const fetch = (url, options) => new Promise((resolve, reject) => requests.push({url,options,resolve,reject}));
    vm.runInNewContext(fs.readFileSync(__dirname+'/../public/assets/admin/user-microsoft-assignment.js','utf8'), {document,window,fetch,URL,URLSearchParams,AbortController});
    return {account,sources,refresh,error,requests,toasts,window};
}
const catalog = {calendars:[{id:'a',name:'Wenzel WeConnect'},{id:'l',name:'Wenzel WeLead'},{id:'c',name:'Calendar'}],mailboxes:[{id:13,mailbox_address:'user@example.test'},{id:220,mailbox_address:'sales@example.test'}]};
const answer = (request, data = catalog, ok = true) => request.resolve({ok,json:async()=>data});
(async () => {
    const f = fixture();
    assert.equal(f.requests.length,0,'Opening a saved form does not load or save');
    const loading = f.refresh.trigger('click');
    assert.equal(f.refresh.disabled,true);
    assert.equal(f.refresh.attributes['aria-busy'],'true');
    f.sources[1].trigger('change');
    assert.equal(f.refresh.disabled,true,'Changing a source must not unlock an in-flight refresh');
    assert.equal(f.requests[0].url.searchParams.get('user_id'),'1');
    assert.equal(f.requests[0].url.searchParams.get('connection_id'),'7');
    assert.equal(f.requests[0].options.credentials,'same-origin');
    assert.equal(f.requests[0].options.method,'POST');
    assert.equal(f.requests[0].options.body.get('_csrf'),'csrf-test');
    assert.equal(f.requests[0].options.body.get('tenant_id'),'2');
    assert.equal(f.requests[0].options.body.get('mailbox_id'),'13');
    assert.equal(f.requests[0].options.body.get('expected'),'signed-version');
    answer(f.requests[0]); await loading;
    assert.equal(f.refresh.disabled,false); assert.equal(f.refresh.attributes['aria-busy'],'false');
    assert.deepEqual(f.sources.map(s=>s.value),['13','a','l'],'Successful reload preserves existing selections');
    assert.equal(f.toasts.length,1,'An unchanged successful list must still confirm the click');
    assert.match(f.toasts[0].message,/3 Kalender und 2 Postfächer/);
    assert.match(f.toasts[0].message,/erst mit „Speichern“/);
    assert.equal(f.toasts[0].title,'Microsoft-Auswahl geladen','Loading must not claim a saved assignment');

    const failure = f.refresh.trigger('click');
    answer(f.requests[1],{error:'Kontoverbindung prüfen'},false); await failure;
    assert.equal(f.error.hidden,false); assert.equal(f.error.textContent,'Kontoverbindung prüfen');
    assert.equal(f.toasts.length,1); assert.equal(f.refresh.disabled,false);
    assert.deepEqual(f.sources.map(s=>s.value),['13','a','l'],'A failed refresh must retain selections');
    const retry=f.refresh.trigger('click'); answer(f.requests[2]); await retry;
    assert.equal(f.error.hidden,true); assert.equal(f.toasts.length,2);

    const stale=f.refresh.trigger('click');
    f.account.value='8'; const newer=f.account.trigger('change');
    assert.equal(f.requests[3].options.signal.aborted,true);
    answer(f.requests[3]); await stale;
    assert.equal(f.refresh.disabled,true); assert.equal(f.toasts.length,2,'Stale response must not report success');
    answer(f.requests[4],{calendars:[],mailboxes:[]}); await newer;
    assert.equal(f.toasts.length,2,'Account-change loading is silent');
    assert.deepEqual(f.sources.map(s=>s.value),['','',''],'Old account selections must not cross to a new account');
    assert.equal(f.requests[4].options.method,undefined,'Account changes only read metadata');
    const missing=f.refresh.trigger('click'); await missing;
    assert.equal(f.requests.length,5,'No provisioning without an explicitly selected mailbox');
    assert.match(f.error.textContent,/Postfach/);
    f.sources[0].options.push(new Option('13')); f.sources[0].value='13';
    const cancelled=f.refresh.trigger('click'); f.account.value='0'; await f.account.trigger('change');
    assert.equal(f.requests[5].options.signal.aborted,true);
    answer(f.requests[5]); await cancelled;
    assert.equal(f.refresh.disabled,true); assert.equal(f.refresh.attributes['aria-busy'],'false');
    assert.equal(f.toasts.length,2);
    const fresh=fixture(); fresh.sources[1].value=''; fresh.sources[2].value='';
    const suggested=fresh.refresh.trigger('click');
    answer(fresh.requests[0],{...catalog,selection:{appointments:'a',leads:'l'},created:['Global WeConnect']}); await suggested;
    assert.deepEqual(fresh.sources.map(s=>s.value),['13','a','l']);
    assert.match(fresh.toasts[0].message,/1 fehlende Kalender/);
    const empty=fixture(); const emptyLoad=empty.refresh.trigger('click');
    answer(empty.requests[0],{calendars:[],mailboxes:[]}); await emptyLoad;
    assert.match(empty.toasts[0].message,/0 Kalender und 0 Postfächer/);

    const fallback=fixture(false); const queued=fallback.refresh.trigger('click'); answer(fallback.requests[0]); await queued;
    assert.equal(fallback.window.WenzelToastQueue.length,1,'Global toast initialization may happen later');
    const malformed=fallback.refresh.trigger('click'); answer(fallback.requests[1],{calendars:[]}); await malformed;
    assert.equal(fallback.error.hidden,false); assert.equal(fallback.window.WenzelToastQueue.length,1);
    assert.deepEqual(fallback.sources.map(s=>s.value),['13','a','l']);
    console.log('Microsoft refresh: unchanged/empty lists, success feedback, preserved selections, failure/retry, account races, busy state and shared toast queue passed.');
})().catch(error=>{console.error(error);process.exitCode=1;});
