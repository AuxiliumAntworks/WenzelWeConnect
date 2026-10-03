'use strict';
const assert = require('node:assert/strict');
const {createHash, randomBytes} = require('node:crypto');
const Sha256 = require('../public/assets/public/authenticity-hash.js');
for (const length of [0,1,3,55,56,63,64,65,119,120,127,128,129,1000,2097153,8388673]) {
    const bytes = randomBytes(length), expected = createHash('sha256').update(bytes).digest('hex');
    for (const chunk of [1,63,64,65,8191,2097152].filter(n => length < 10000 || n >= 8191)) {
        const digest = new Sha256();
        for (let offset=0;offset<length;offset+=chunk) digest.update(bytes.subarray(offset,offset+chunk));
        assert.equal(digest.digest(),expected,`length=${length}, chunk=${chunk}`);
    }
}
const known = new Sha256(); known.update(new TextEncoder().encode('abc'));
assert.equal(known.digest(),'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad');
console.log('Incremental SHA-256 matches Node crypto across padding boundaries, binary content and multi-chunk ZIP sizes.');
