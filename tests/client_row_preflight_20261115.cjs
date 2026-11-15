'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs');require('../public/assets/js/source-file-preflight.js');require('../public/assets/js/batch-import-reader.js');require('../public/assets/js/large-upload-reader.js');
let checks=0;const ok=value=>{assert.ok(value);checks++;},bad=async fn=>{await assert.rejects(fn,e=>e.message==='ROW_LIMIT');checks++;};
const meta={start:'2026-10-01',end:'2026-10-31'},row={date:'2026-10-20',query:'q',url:'https://example.org/a',clicks:1,impressions:2,position:3};
(async()=>{
 for(const count of [1,10000,10001]){
  const csv=new File(['Date,Query,Page,Clicks,Impressions,Position\r\n'+('2026-10-20,"q\nwith newline",https://example.org/a,1,2,3\r\n').repeat(count)],'rows.csv');
  const json=new File([JSON.stringify({...meta,rows:Array(count).fill(row)})],'rows.json');
  for(const file of [csv,json]){const fn=()=>SourceFilePreflight.countChunks(BatchImportReader.chunks(file,meta),10000);if(count<=10000)ok(await fn()===count);else await bad(fn);}
  const canonical=new File([JSON.stringify(Array(count).fill(row))],'rows.json');for(const file of [csv,canonical,new File([Array(count).fill(JSON.stringify(row)).join('\n')],'rows.ndjson')]){const fn=()=>LargeUploadReader.inspect(file,()=>false,()=>{},10000);if(count<=10000)ok((await fn()).rows===count);else await bad(fn);}
 }
 const fixture=JSON.parse(fs.readFileSync('tests/fixtures/p1_input_modes_20261106/extra.json','utf8')).cases;
 for(const service of ['gsc','ga4'])for(const count of [10000,10001]){
  const data=structuredClone(fixture[service+'/native_envelope'].input);data.response.rows=Array(count).fill(data.response.rows[0]);data.response.rowCount=count;const file=new File([JSON.stringify(data)],'native.json'),info=await BatchImportReader.nativeInfo(file);const metadata={...data.period,...(service==='ga4'?{currency:'KWD'}:{}),_native:{provider:data.provider,expected_rows:count}};
  const batch=()=>SourceFilePreflight.countChunks(BatchImportReader.chunks(file,metadata),10000),large=()=>LargeUploadReader.inspect(file,()=>false,()=>{},10000);
  if(count===10000){ok(await batch()===count);ok((await large()).rows===count);}else{await bad(batch);await bad(large);}
 }
 let closed=false;async function* source(){try{yield {rows:500};yield {rows:500};yield {rows:1};}finally{closed=true;}}await bad(()=>SourceFilePreflight.countChunks(source(),1000));ok(closed);
 await assert.rejects(()=>SourceFilePreflight.countChunks(source(),1000,()=>true),e=>e.message==='paused');checks++;
 for(const limit of [0,-1,1.5,NaN]){assert.throws(()=>SourceFilePreflight.rowCount(0,limit),/ROW_LIMIT_CONFIGURATION/);checks++;}
 const defaultFile=new File([JSON.stringify(Array(10001).fill(row))],'rows.json');ok((await LargeUploadReader.inspect(defaultFile)).rows===10001);
 console.log(JSON.stringify({status:'PASS',checks,scope:'CSV logical records with embedded LF,canonical JSON,NDJSON,GSC+GA4 native10000/10001,iterator cleanup,pause,invalid policy and default larger input'}));
})().catch(e=>{console.error(e);process.exit(1);});
