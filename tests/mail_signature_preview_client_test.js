'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const fields = {
    _csrf: {value:'csrf'}, context:{value:'signed context'}, signature:{value:'signature'},
    offer_mail_signature_enabled:{type:'checkbox',checked:true},
    offer_mail_signature_text:{value:'old textarea',_wenzelEditorJS:{isReady:Promise.resolve(),save:async()=>({blocks:[{type:'paragraph',data:{text:'Current editor {company.logo_url:120}'}}]})}},
    offer_mail_signature_logo_url:{value:'https://example.test/logo.png'},
    offer_mail_signature_logo_height:{value:'80'}, offer_mail_font_size_pt:{value:'11'},
    offer_mail_m365_client_secret:{value:'DO NOT SEND'}, offer_mail_test_to:{value:'DO NOT SEND'}
};
for(const key of Object.keys(fields).filter(k=>k.startsWith('offer_mail_')&&!k.includes('m365')&&!k.includes('test_to'))) {
    fields['sources['+key+']']={name:'sources['+key+']',value:'own',disabled:false};
}
let init,click,requests=[],response={html:'<p>Updated</p>'},fail=false,error;
const preview={innerHTML:'<p>Stored preview</p>',dataset:{previewUrl:'/system/settings/mail/signature-preview?tenant=22'},setAttribute(name,value){this[name]=value;},after(node){error=node;}};
const button={disabled:false,addEventListener(name,fn){assert.equal(name,'click');click=fn;}};
const form={elements:{namedItem:name=>fields[name]||null}};
const document={addEventListener(name,fn){assert.equal(name,'DOMContentLoaded');init=fn;},getElementById:id=>({'mail-signature-preview':preview,'mail-settings-form':form,'mail-signature-refresh':button}[id]),createElement:()=>({setAttribute(){}})};
const fetch=async(url,options)=>{requests.push({url,options});if(fail)throw new Error('Offline');return {ok:true,json:async()=>response};};
vm.runInNewContext(fs.readFileSync(__dirname+'/../public/assets/admin/mail-signature-preview.js','utf8'),{document,fetch,URLSearchParams});
const settle=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
 init();await settle();assert.equal(requests.length,0,'Opening/typing must not request an automatic preview');
 click();assert.equal(button.disabled,true);await settle();
 assert.equal(preview.innerHTML,'<p>Updated</p>');assert.equal(button.disabled,false);
 const body=requests[0].options.body;
 assert.equal(requests[0].url,'/system/settings/mail/signature-preview?tenant=22');
 assert.equal(requests[0].options.method,'POST');assert.equal(body.get('_csrf'),'csrf');
 assert.match(body.get('offer_mail_signature_text'),/Current editor/);
 assert.equal(body.has('offer_mail_m365_client_secret'),false);assert.equal(body.has('offer_mail_test_to'),false);
 assert.equal(fields.offer_mail_signature_text.value,'old textarea','Preview does not alter the form submission value');
 fields['sources[offer_mail_signature_text]'].value='base';fields.offer_mail_signature_text._wenzelEditorJS.save=async()=>{throw new Error('Inherited editor must not be saved');};
 response={html:'<p>Inherited</p>'};click();await settle();assert.equal(preview.innerHTML,'<p>Inherited</p>');
 fail=true;click();await settle();assert.equal(preview.innerHTML,'<p>Inherited</p>');assert.equal(error.hidden,false);assert.equal(button.disabled,false);
 fail=false;response={html:''};fields.offer_mail_signature_enabled.checked=false;click();await settle();assert.equal(preview.innerHTML,'');assert.equal(error.hidden,true);assert.equal(requests.at(-1).options.body.get('offer_mail_signature_enabled'),'0');
 response={html:'Fresh server values'};click();await settle();assert.equal(preview.innerHTML,'Fresh server values','Repeated button click fetches current base values');
 console.log('Signature button: manual-only, editor snapshot, allowlist, inheritance, disabled state, failure/retry and no form write passed.');
})().catch(error=>{console.error(error);process.exitCode=1;});
