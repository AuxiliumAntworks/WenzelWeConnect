const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const scope={window:{},document:{getElementById:()=>({textContent:JSON.stringify({names:{AT:'Österreich'},aliases:{at:'AT','österreich':'AT'}})})}};
vm.runInNewContext(fs.readFileSync('public/assets/admin/shippingnet-normalize.js','utf8'),scope);
for(const [field,left,right,equal] of JSON.parse(fs.readFileSync('tests/shippingnet_text_normalizer_cases.json','utf8'))) assert.equal(scope.window.ShippingnetFormat.key(left,field)===scope.window.ShippingnetFormat.key(right,field),equal,left+' / '+right);
assert.equal(scope.window.ShippingnetFormat.country('AT'),'Österreich');
console.log('shippingnet browser spelling tests passed');
