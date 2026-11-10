'use strict';
const assert=require('node:assert/strict'),crypto=require('node:crypto');
require('../public/assets/js/batch-import-reader.js');require('../public/assets/js/large-upload-reader.js');
const R=globalThis.LargeUploadReader;let n=0,maxSlice=0;
const check=(a,b)=>{assert.deepEqual(a,b);n++;};
const data={provider:'google_gsc',period:{start:'2026-10-01',end:'2026-10-31'},request_context:{property:'sc-domain:example.org',timezone:'UTC',dimensions:['date','query','page'],complete:true},response:{rowCount:1001,rows:Array.from({length:1001},(_,i)=>({keys:['2026-10-20','запит'+i,'https://example.org/'+i],clicks:1,impressions:2,position:3.5}))}};
function file(text){const f=new File([text],'native.json');f.text=f.arrayBuffer=()=>{throw Error('WHOLE_FILE_READ');};f.stream=()=>{throw Error('UNBOUNDED_STREAM');};const slice=f.slice.bind(f);f.slice=(a,b)=>{maxSlice=Math.max(maxSlice,b-a);assert(b-a<=65536);return slice(a,b);};return f;}
async function parts(f,info,stop){const result=[];for await(const c of R.chunks(f,stop,undefined,info))result.push(c);return result;}
async function reject(text,code){await assert.rejects(()=>R.inspect(file(text)),e=>e.message===code);n++;}
(async()=>{
 const source='\ufeff'+JSON.stringify(data),f=file(source),info=await R.inspect(f),chunks=await parts(f,info);
 check(info.hash,crypto.createHash('sha256').update(source).digest('hex'));check(info.rows,1001);check(info.chunks,3);check(info.service,'gsc');check(info.native.header.response.rows,[]);check(maxSlice,65536);check(chunks.map(c=>c.rows),[500,500,1]);check(chunks.flatMap(c=>JSON.parse(c.payload.native_json).rows),data.response.rows);
 for(const c of chunks){check(Object.keys(c.payload),['native_json']);check(Buffer.byteLength(c.payload.native_json)<=200000,true);check(Buffer.byteLength(JSON.stringify(c.payload))<600000,true);check(JSON.parse(c.payload.native_json).file_rows,1001);}
 const literal=JSON.stringify({...data,response:{rows:[{clicks:'MARK',impressions:9007199254740991,position:0.125001}]}}).replace('"MARK"','1e0').replace('9007199254740991','9007199254740993');const lf=file(literal),li=await R.inspect(lf),raw=(await parts(lf,li))[0].payload.native_json;check(raw.includes('"clicks":1e0'),true);check(raw.includes('9007199254740993'),true);check(raw.includes('0.125001'),true);
 // Metadata after rows and arbitrary whitespace are supported without retaining rows.
 const reversed={response:data.response,request_context:data.request_context,period:data.period,provider:data.provider};check((await R.inspect(file(JSON.stringify(reversed)))).rows,1001);
 for(const bad of ['{}',JSON.stringify({...data,provider:'unknown'}),JSON.stringify({...data,response:{rows:[]}}),JSON.stringify(data)+'x',JSON.stringify({...data,unknown:1})])await reject(bad,bad.includes('"rows":[]')?'empty':'format');
 await reject(JSON.stringify({...data,response:{rows:Array(50001).fill({x:1})}}),'limit');
 await reject(JSON.stringify({...data,request_context:{x:'a'.repeat(65537)}}),'record');
 await assert.rejects(()=>R.inspect(f,()=>true),e=>e.message==='paused');n++;
 let scanStopped=false;await assert.rejects(()=>R.inspect(f,()=>scanStopped,()=>{scanStopped=true;}),e=>e.message==='paused');n++;
 let paused=false;const it=R.chunks(f,()=>paused,undefined,info);await it.next();paused=true;await assert.rejects(()=>it.next(),e=>e.message==='paused');n++;
 await reject(Buffer.from([123,34,120,34,58,34,255,34,125]),'encoding');
 const huge={name:'native.json',size:67108865,slice:()=>new Blob(['{'])};await assert.rejects(()=>R.inspect(huge),e=>e.message==='native_size');n++;
 const texts=require('../config/large_dataset_text_20261106.json');for(const lang of ['en','ru','uk']){check(Object.keys(texts[lang].upload),Object.keys(texts.en.upload));check(texts[lang].upload.native_size.length>10,true);}
 console.log(JSON.stringify({status:'PASS',assertions:n,scope:'Bounded native scanner, hash, raw lexemes, chunks, pause, malformed and row/header/file limits'}));
})().catch(e=>{console.error(e);process.exit(1);});
