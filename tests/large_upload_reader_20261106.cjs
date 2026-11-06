'use strict';
const assert=require('node:assert/strict'),crypto=require('node:crypto');require('../public/assets/js/large-upload-reader.js');const R=globalThis.LargeUploadReader;let n=0;
const check=(a,b)=>{assert.deepEqual(a,b);n++;};
const file=(s,name='data.ndjson')=>new File([s],name);
async function reject(fn,code){await assert.rejects(fn,e=>e.message===code);n++;}
(async()=>{
 for(const bytes of [Buffer.alloc(0),Buffer.from('abc'),Buffer.from('Україна 🌻'),crypto.randomBytes(55),crypto.randomBytes(56),crypto.randomBytes(63),crypto.randomBytes(64),crypto.randomBytes(65),crypto.randomBytes(1000000)]){const h=new R.SHA256();for(let i=0;i<bytes.length;i+=37)h.update(bytes.subarray(i,i+37));check(h.hex(),crypto.createHash('sha256').update(bytes).digest('hex'));}
 const rows=Array.from({length:1001},(_,i)=>({date:'2026-10-20',query:`слово ${i}`,url:`https://example.org/${i}`,clicks:1,impressions:2,position:3}));const text=rows.map(r=>JSON.stringify(r)).join('\r\n');const source=file(text);let parts=[];for await(const c of R.chunks(source))parts.push(c);check(parts.map(c=>c.rows),[500,500,1]);check(parts.flatMap(c=>c.payload.rows),rows);const info=await R.inspect(source);check(info,{hash:crypto.createHash('sha256').update(text).digest('hex'),rows:1001,chunks:3,format:'ndjson'});
 const csv='\uFEFFdate,query,url,clicks,impressions,position\r\n2026-10-20,"a,""b\nв""",https://example.org,1,2,3\r\n';parts=[];for await(const c of R.chunks(file(csv,'data.csv')))parts.push(c);check(parts.length,1);check(parts[0].rows,1);check(parts[0].payload.csv.includes('"a,""b\nв"""'),true);check((await R.inspect(file(csv,'data.csv'))).hash,crypto.createHash('sha256').update(csv).digest('hex'));
 await reject(()=>R.inspect(file('bad')),'format');await reject(()=>R.inspect(file('[]')),'format');await reject(()=>R.inspect(file('')),'size');await reject(()=>R.inspect(file('x','data.json')),'format');await reject(()=>R.inspect(file('{"x":"'+'x'.repeat(131073)+'"}')),'record');await reject(()=>R.inspect(file('date,query\n"unterminated','data.csv')),'format');await reject(()=>R.inspect(file('\n  \n')),'empty');await reject(()=>R.inspect(new File([new Uint8Array([255])],'bad.jsonl')),'encoding');await reject(()=>R.inspect(source,()=>true),'paused');
 // Fixed byte slices must not split Unicode or quoted CSV records incorrectly.
 const bigCsv='query\n"'+'я'.repeat(32765)+'\nпривет"\n';parts=[];for await(const c of R.chunks(file(bigCsv,'unicode.csv')))parts.push(c);check(parts[0].rows,1);
 console.log(JSON.stringify({status:'PASS',assertions:n,scope:'Independent SHA-256 oracle; deterministic chunking; UTF-8 and quoted CSV; invalid input and pause.'}));
})().catch(e=>{console.error(e);process.exitCode=1;});
