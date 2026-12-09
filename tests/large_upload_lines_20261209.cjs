'use strict';
const assert=require('node:assert/strict');
require('../public/assets/js/large-upload-reader.js');

(async()=>{
 let checks=0;
 for(const name of ['rows.ndjson','rows.jsonl']){
  for(const invalid of ['{"broken":','[]','{}']){
   for(const separator of ['\n','\r\n']){
    const file=new File(['{"query":"valid"}'+separator+separator+invalid],name);
    await assert.rejects(()=>LargeUploadReader.inspect(file),error=>error.message==='format'&&error.sourceLine===3);
    checks++;
   }
  }
  const valid=await LargeUploadReader.inspect(new File(['{"query":"first"}\r\n\r\n{"query":"second"}'],name));
  assert.equal(valid.rows,2);checks++;
 }
 console.log(JSON.stringify({status:'PASS',checks,scope:'NDJSON and JSONL physical lines with LF/CRLF and blank lines; valid row counts'}));
})().catch(error=>{console.error(error);process.exitCode=1;});
