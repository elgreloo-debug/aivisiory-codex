'use strict';
const assert=require('node:assert/strict');require('../public/assets/js/batch-import-reader.js');
const meta={start:'2026-10-01',end:'2026-10-31',_reader:{chunk_bytes:200000}};
// Padding makes the actual input exceed 16 MiB without exceeding the server's
// existing normalized-data or row-count limits. Never allow a full-file read.
function file(text,fragment=65536){const blob=new Blob([text]);return {name:'large.json',size:blob.size,arrayBuffer(){throw Error('FULL_READ_FORBIDDEN');},stream(){let offset=0;return new ReadableStream({async pull(c){if(offset>=blob.size){c.close();return;}c.enqueue(new Uint8Array(await blob.slice(offset,offset+fragment).arrayBuffer()));offset+=fragment;}});}};}
const pad=' '.repeat(17*1024*1024);
async function collect(f,m=meta){let rows=[],sizes=[];for await(const c of BatchImportReader.chunks(f,m)){rows.push(...c.payload.rows);sizes.push(Buffer.byteLength(JSON.stringify(c.payload)));}return {rows,sizes};}
(async()=>{
 const rows=Array.from({length:1201},(_,i)=>({date:'2026-10-20',query:`я ${i} \\" [ ] { }`,clicks:i}));
 const text='{'+pad+'"rows":'+JSON.stringify(rows)+',"end":"2026-10-31","start":"2026-10-01"}';
 const f=file(text);assert.equal(await BatchImportReader.nativeInfo(f),null);const result=await collect(f);assert.deepEqual(result.rows,rows);assert.ok(result.sizes.every(n=>n<200000));assert.deepEqual((await collect(f)).rows,rows);
 await assert.rejects(()=>collect(file(text),{...meta,end:'2026-10-30'}),/METADATA/);
 for(const suffix of [',',' garbage',']']){let uploaded=0;await assert.rejects(async()=>{for await(const c of BatchImportReader.chunks(file(text+suffix),meta))uploaded+=c.rows;},/CANONICAL/);assert.equal(uploaded,0);}
 for(const body of ['"rows":[],"rows":[]','"rows":[1,]','"rows":[1],','"rows":[1],"provider":"google_gsc"','"rows":[]'])await assert.rejects(()=>collect(file('{'+pad+body+'}')),/CANONICAL|EMPTY/);
 await assert.rejects(()=>collect(file('{'+pad+'"rows":['+'1,'.repeat(50000)+'1]}')),/TOTAL_LIMIT/);
 await assert.rejects(()=>collect(file('{'+pad+'"rows":["'+'x'.repeat(200001)+'"]}')),/RECORD_LIMIT/);
 const tiny='{'+pad+'"start":"2026-10-01","end":"2026-10-31","rows":[{"query":"я\\\"[]"}]}';assert.deepEqual((await collect(file(tiny,65537))).rows,[{query:'я"[]'}]);
 const realRows=Array.from({length:19000},(_,i)=>({date:'2026-10-20',query:String(i)+'x'.repeat(900),clicks:1,impressions:2,position:3}));
 const realText=JSON.stringify({start:meta.start,end:meta.end,rows:realRows});assert.ok(Buffer.byteLength(realText)>16*1024*1024);
 const real=await collect(file(realText));assert.equal(real.rows.length,19000);assert.deepEqual(real.rows[0],realRows[0]);assert.deepEqual(real.rows.at(-1),realRows.at(-1));assert.ok(real.sizes.every(n=>n<200000));
 await assert.rejects(()=>BatchImportReader.nativeInfo({name:'too-large.json',size:64*1024*1024+1}),/FILE_SIZE/);
 console.log('PASS >16MiB stream, no whole-file read, 1201 exact rows, replay, bounded batches, metadata, malformed tail before upload, duplicates, empty, row/token limits, UTF8');
})().catch(e=>{console.error(e);process.exit(1);});
