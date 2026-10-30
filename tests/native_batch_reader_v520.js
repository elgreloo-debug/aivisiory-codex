'use strict';
const assert=require('node:assert/strict');require('../public/assets/js/batch-import-reader.js');
const file=data=>{const text=JSON.stringify(data);return {name:'supplied-google.json',size:Buffer.byteLength(text),arrayBuffer:async()=>new Blob([text]).arrayBuffer()};};
(async()=>{
 const data={provider:'google_gsc',period:{start:'2026-10-01',end:'2026-10-31'},request_context:{property:'sc-domain:example.org',dimensions:['date','query','page']},response:{rowCount:1201,rows:Array.from({length:1201},(_,i)=>({keys:['2026-10-20','query'+i,'https://example.org/p'+i],clicks:1,impressions:2,position:3}))}};
 const f=file(data),info=await BatchImportReader.nativeInfo(f);assert.equal(info.service,'gsc');assert.equal(info.native.rows,1201);assert.deepEqual(info.native.header.response.rows,[]);assert.equal(data.response.rows.length,1201);
 let chunks=[];for await(const c of BatchImportReader.chunks(f,{_native:{provider:'google_gsc',expected_rows:1201}}))chunks.push(c);assert.deepEqual(chunks.map(c=>c.rows),[500,500,201]);assert.equal(chunks[0].payload.native.header.response.rowCount,1201);assert.equal(chunks[2].payload.native.file_rows,1201);assert.ok(chunks.every(c=>Buffer.byteLength(JSON.stringify(c.payload))<200000));
 await assert.rejects(async()=>{for await(const c of BatchImportReader.chunks(f,{_native:{provider:'google_gsc',expected_rows:1200}})){}},/MANIFEST/);
 await assert.rejects(()=>BatchImportReader.nativeInfo(file({...data,provider:'unknown'})),/PROVIDER/);
 await assert.rejects(()=>BatchImportReader.nativeInfo(file({...data,response:{rows:[]}})),/EMPTY/);
 // Headers consume part of the budget and cannot be hidden by a500-row count limit.
 const long={...data,response:{rows:Array.from({length:800},(_,i)=>({keys:['2026-10-20','q'+i,'https://example.org/'+ '/'.repeat(1500)+i],clicks:1,impressions:2,position:3}))}};chunks=[];for await(const c of BatchImportReader.chunks(file(long),{_native:{provider:'google_gsc',expected_rows:800}}))chunks.push(c);assert.ok(chunks.length>2);assert.equal(chunks.reduce((a,c)=>a+c.rows,0),800);assert.ok(chunks.every(c=>Buffer.byteLength(JSON.stringify(c.payload))<200000));
 const canonical={start:'2026-10-01',end:'2026-10-31',rows:Array.from({length:800},(_,i)=>({date:'2026-10-20',query:'q'+i,url:'https://example.org/'+ 'a'.repeat(1500)+i,clicks:1,impressions:2,position:3}))};const cm={start:canonical.start,end:canonical.end};const old=[],fresh=[];for await(const c of BatchImportReader.chunks(file(canonical),cm))old.push(c.rows);for await(const c of BatchImportReader.chunks(file(canonical),{...cm,_reader:{version:'batch-reader-v520',chunk_bytes:200000}}))fresh.push(c.rows);assert.ok(fresh.length>old.length);assert.equal(old.reduce((a,n)=>a+n,0),800);assert.equal(fresh.reduce((a,n)=>a+n,0),800);
 console.log('PASS native metadata,1201row chunking,global counts,manifest rejection and escaped-URL byte budget');
})().catch(e=>{console.error(e);process.exit(1);});
