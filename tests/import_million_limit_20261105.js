'use strict';
// Lazy million-row input: verify admission bounds, cancellation and replay without allocating the file.
const assert=require('node:assert/strict');require('../public/assets/js/batch-import-reader.js');
const line='2026-10-20,q,https://example.org/,1,2,3\n',header='Date,Query,Page,Clicks,Impressions,Position\n';
function input(total){let emitted=0,cancelled=0,opens=0;return {name:'million.csv',size:Buffer.byteLength(header)+total*Buffer.byteLength(line),get emitted(){return emitted;},get cancelled(){return cancelled;},get opens(){return opens;},arrayBuffer(){throw Error('FULL_READ_FORBIDDEN');},stream(){opens++;let sent=0,first=true;return new ReadableStream({pull(c){if(first){first=false;c.enqueue(new TextEncoder().encode(header));return;}if(sent===total){c.close();return;}const n=Math.min(1000,total-sent);sent+=n;emitted+=n;c.enqueue(new TextEncoder().encode(line.repeat(n)));},cancel(){cancelled++;}});}};}
(async()=>{const metadata={start:'2026-10-01',end:'2026-10-31'};
 const exact=input(50000);let rows=0,chunks=0;for await(const c of BatchImportReader.chunks(exact,metadata)){assert.ok(c.rows<=500);rows+=c.rows;chunks++;}assert.equal(rows,50000);assert.equal(chunks,100);
 const million=input(1000000);assert.ok(million.size<64*1024*1024);let accepted=0;await assert.rejects(async()=>{for await(const c of BatchImportReader.chunks(million,metadata))accepted+=c.rows;},/IMPORT_TOTAL_LIMIT/);assert.ok(accepted<=50000);assert.ok(million.emitted<60000);assert.ok(million.cancelled>0);
 const paused=input(1000000);for await(const c of BatchImportReader.chunks(paused,metadata)){assert.equal(c.rows,500);break;}assert.ok(paused.cancelled>0);assert.ok(paused.emitted<10000);
 let replay=0;for await(const c of BatchImportReader.chunks(exact,metadata))replay+=c.rows;assert.equal(replay,50000);assert.equal(exact.opens,2);
 console.log(JSON.stringify({status:'PASS',declared_rows:1000000,max_supported_rows:50000,streamed_before_rejection:million.emitted,accepted_before_rejection:accepted,reader_cancelled:true,scope:'Million-row input is safely rejected at current quota. Successful million-row import is NOT implemented or accepted.'}));
})().catch(e=>{console.error(e);process.exit(1);});
