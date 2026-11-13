'use strict';
const assert=require('node:assert/strict'),{validate}=require('../public/assets/js/source-file-preflight.js');let checks=0;
for(const limit of [16,64,256].map(n=>n*1024*1024)){
 for(const size of [1,limit-1,limit]){const file={size};assert.equal(validate(file,limit),file);checks++;}
 for(const size of [0,-1,limit+1,NaN,Infinity,1.5]){assert.throws(()=>validate({size},limit),/FILE_SIZE/);checks++;}
}
for(const limit of [0,-1,null,undefined,NaN,Infinity,'16777216',1.5]){assert.throws(()=>validate({size:1},limit),/SOURCE_LIMIT_CONFIGURATION/);checks++;}
assert.throws(()=>validate(null,16777216),/FILE_SIZE/);checks++;
console.log(JSON.stringify({status:'PASS',checks,scope:'Independent exact byte boundaries, malformed limits, empty/missing file; browser preflight only'}));
