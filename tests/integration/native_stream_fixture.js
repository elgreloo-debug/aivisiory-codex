'use strict';
// Developer-only bridge: a real >16MiB file -> production reader -> NDJSON
// batches for the PHP/MySQL integration test. Input creation is streamed too.
const fs=require('node:fs'),path=require('node:path'),{Readable}=require('node:stream');require('../../public/assets/js/batch-import-reader.js');
(async()=>{
 const dir=path.resolve('work/native-stream');fs.mkdirSync(dir,{recursive:true});const input=path.join(dir,'gsc-19000.json'),output=path.join(dir,'gsc-batches.ndjson'),fd=fs.openSync(input,'w');
 const header={provider:'google_gsc',period:{start:'2026-10-01',end:'2026-10-31'},request_context:{property:'sc-domain:example.org',dimensions:['date','query','page'],timezone:'UTC',sampled:false,complete:true}};
 fs.writeSync(fd,'{"response":{"rows":[');for(let i=0;i<19000;i++){const row={keys:['2026-10-20','я'.repeat(220)+i,'https://example.org/'+'a'.repeat(480)+i],clicks:1,impressions:2,position:3};fs.writeSync(fd,(i?',':'')+JSON.stringify(row));}fs.writeSync(fd,'],"rowCount":19000},'+JSON.stringify(header).slice(1));fs.closeSync(fd);
 const file={name:'gsc.json',size:fs.statSync(input).size,stream:()=>Readable.toWeb(fs.createReadStream(input,{highWaterMark:65537})),arrayBuffer(){throw Error('FULL_READ_FORBIDDEN');}};
 if(file.size<=16*1024*1024)throw Error('NOT_LARGE');const info=await BatchImportReader.nativeInfo(file),out=fs.openSync(output,'w');fs.writeSync(out,JSON.stringify({info,bytes:file.size})+'\n');let chunks=0;
 for await(const c of BatchImportReader.chunks(file,{_native:{provider:'google_gsc',expected_rows:19000}})){fs.writeSync(out,JSON.stringify(c.payload)+'\n');chunks++;}fs.closeSync(out);const result={file_bytes:file.size,rows:19000,chunks,output,heap_used_bytes:process.memoryUsage().heapUsed,max_rss_kib:process.resourceUsage().maxRSS};fs.mkdirSync('verification/native-stream-factors-2026-11-03',{recursive:true});fs.writeFileSync('verification/native-stream-factors-2026-11-03/reader-file.json',JSON.stringify(result,null,2)+'\n');console.log(JSON.stringify(result));
})().catch(e=>{console.error(e);process.exit(1);});
