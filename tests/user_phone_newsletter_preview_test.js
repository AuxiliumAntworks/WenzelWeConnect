const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(__dirname+'/../public/assets/admin/newsletters.js','utf8');
const fn=source.slice(source.indexOf('    function personalize('),source.indexOf('    function signatureLogos('));
for(const values of [{phone:'+43 316 123',mobile:'+43 664 456'},{phone:'',mobile:'+43 664 456'},{}])for(const signature of [true,false]){
 const context={senderPreview:()=>({signatureValues:values,name:'',email:'',phone:'',signature:''}),selectedValue:()=>'',text:'{user.phone}|{{user.mobile}}',signature,window:{}};
 vm.runInNewContext(fs.readFileSync(__dirname+'/../public/assets/admin/phone-clear-line.js','utf8'),context);
 const actual=vm.runInNewContext(fn+'personalize(text,signature)',context);
 assert.equal(actual,(values.phone||'')+'|'+(values.mobile||''));
 if(signature){context.text='{phone}|{mobile}';assert.equal(vm.runInNewContext(fn+'personalize(text,signature)',context),(values.phone||'')+'|'+(values.mobile||''));}
}
console.log('Newsletter canonical/legacy phone preview: passed');
