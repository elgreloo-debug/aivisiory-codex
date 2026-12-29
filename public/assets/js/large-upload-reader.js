'use strict';
// Incremental, bounded UTF-8 CSV/NDJSON/JSON-array reader; no whole-file arrayBuffer/text.
(()=>{
 const K=new Uint32Array([0x428a2f98,0x71374491,0xb5c0fbcf,0xe9b5dba5,0x3956c25b,0x59f111f1,0x923f82a4,0xab1c5ed5,0xd807aa98,0x12835b01,0x243185be,0x550c7dc3,0x72be5d74,0x80deb1fe,0x9bdc06a7,0xc19bf174,0xe49b69c1,0xefbe4786,0x0fc19dc6,0x240ca1cc,0x2de92c6f,0x4a7484aa,0x5cb0a9dc,0x76f988da,0x983e5152,0xa831c66d,0xb00327c8,0xbf597fc7,0xc6e00bf3,0xd5a79147,0x06ca6351,0x14292967,0x27b70a85,0x2e1b2138,0x4d2c6dfc,0x53380d13,0x650a7354,0x766a0abb,0x81c2c92e,0x92722c85,0xa2bfe8a1,0xa81a664b,0xc24b8b70,0xc76c51a3,0xd192e819,0xd6990624,0xf40e3585,0x106aa070,0x19a4c116,0x1e376c08,0x2748774c,0x34b0bcb5,0x391c0cb3,0x4ed8aa4a,0x5b9cca4f,0x682e6ff3,0x748f82ee,0x78a5636f,0x84c87814,0x8cc70208,0x90befffa,0xa4506ceb,0xbef9a3f7,0xc67178f2]);
 class SHA256 {
  constructor(){this.h=new Uint32Array([0x6a09e667,0xbb67ae85,0x3c6ef372,0xa54ff53a,0x510e527f,0x9b05688c,0x1f83d9ab,0x5be0cd19]);this.buf=new Uint8Array(64);this.n=0;this.size=0;this.w=new Uint32Array(64);}
  block(b){const w=this.w,R=(v,n)=>(v>>>n)|(v<<(32-n));for(let i=0;i<16;i++)w[i]=(b[i*4]<<24)|(b[i*4+1]<<16)|(b[i*4+2]<<8)|b[i*4+3];for(let i=16;i<64;i++){const x=w[i-15],y=w[i-2];w[i]=(R(x,7)^R(x,18)^(x>>>3))+w[i-16]+(R(y,17)^R(y,19)^(y>>>10))+w[i-7];}let [a,bv,c,d,e,f,g,h]=this.h;for(let i=0;i<64;i++){const t1=(h+(R(e,6)^R(e,11)^R(e,25))+((e&f)^(~e&g))+K[i]+w[i])|0,t2=((R(a,2)^R(a,13)^R(a,22))+((a&bv)^(a&c)^(bv&c)))|0;h=g;g=f;f=e;e=(d+t1)|0;d=c;c=bv;bv=a;a=(t1+t2)|0;}[a,bv,c,d,e,f,g,h].forEach((x,i)=>{this.h[i]=(this.h[i]+x)>>>0;});}
  update(bytes){this.size+=bytes.length;for(let offset=0;offset<bytes.length;){const n=Math.min(64-this.n,bytes.length-offset);this.buf.set(bytes.subarray(offset,offset+n),this.n);this.n+=n;offset+=n;if(this.n===64){this.block(this.buf);this.n=0;}}return this;}
  hex(){const bits=this.size*8,pad=new Uint8Array(this.n<56?64-this.n:128-this.n);pad[0]=128;const v=new DataView(pad.buffer);v.setUint32(pad.length-8,Math.floor(bits/4294967296));v.setUint32(pad.length-4,bits>>>0);this.update(pad);return [...this.h].map(x=>x.toString(16).padStart(8,'0')).join('');}
 }
 const encoder=new TextEncoder(),BUDGET=350000,MAX_FILE=268435456;
 const fail=code=>{throw new Error(code);};
 function format(file){if(!file||file.size<1||file.size>MAX_FILE)fail('size');const ext=file.name.split('.').pop().toLowerCase();if(!['csv','ndjson','jsonl','json'].includes(ext))fail('format');return ext==='csv'?'csv':ext==='json'?'json':'ndjson';}
 async function* records(file,stop=()=>false,onBytes=()=>{}){
  const csv=format(file)==='csv',decoder=new TextDecoder('utf-8',{fatal:true});let row='',quoted=false,skipLF=false;
  for(let offset=0;offset<file.size;offset+=65536){if(stop())fail('paused');const bytes=new Uint8Array(await file.slice(offset,offset+65536).arrayBuffer());onBytes(bytes);let text;try{text=decoder.decode(bytes,{stream:offset+bytes.length<file.size});}catch{fail('encoding');}
   for(const ch of text){if(skipLF){skipLF=false;if(ch==='\n')continue;}if(csv&&ch==='"')quoted=!quoted;if(!quoted&&(ch==='\n'||ch==='\r')){if(row.trim())yield row;row='';skipLF=ch==='\r';}else row+=ch;if(row.length>131072)fail('record');}
  }if(quoted)fail('format');if(row.trim())yield row;
 }
 async function* jsonRecords(file,stop=()=>false,onBytes=()=>{}){
  format(file);const record=new Uint8Array(65536),decoder=new TextDecoder('utf-8',{fatal:true});let state='start',length=0,depth=0,quoted=false,escape=false;
  for(let offset=0;offset<file.size;offset+=65536){
   if(stop())fail('paused');const raw=new Uint8Array(await file.slice(offset,offset+65536).arrayBuffer());onBytes(raw);
   let start=offset===0&&raw[0]===239&&raw[1]===187&&raw[2]===191?3:0;
   for(let i=start;i<raw.length;i++){
    const ch=raw[i];if(state==='row'){
     if(length===record.length)fail('record');record[length++]=ch;
     if(quoted){if(escape)escape=false;else if(ch===92)escape=true;else if(ch===34)quoted=false;continue;}
     if(ch===34){quoted=true;continue;}if(ch===123||ch===91){if(++depth>15)fail('depth');}else if(ch===125||ch===93)depth--;
     if(depth===0){let text,value;try{text=decoder.decode(record.subarray(0,length));}catch{fail('encoding');}try{value=JSON.parse(text);}catch{fail('format');}
      if(!value||Array.isArray(value)||typeof value!=='object'||Object.keys(value).length===0)fail('format');state='after';yield text;
     }continue;
    }
    if(ch===32||ch===9||ch===10||ch===13)continue;
    if(state==='start'&&ch===91){state='first';continue;}
    if((state==='first'||state==='next')&&ch===123){state='row';length=1;record[0]=ch;depth=1;quoted=false;escape=false;continue;}
    if((state==='first'||state==='after')&&ch===93){state='end';continue;}
    if(state==='after'&&ch===44){state='next';continue;}fail('format');
   }
  }if(state!=='end')fail('format');
 }
 async function* jsonChunks(file,stop=()=>false,onBytes){let rows=[],bytes=2,count=0;
  for await(const raw of jsonRecords(file,stop,onBytes)){if(stop())fail('paused');const n=encoder.encode(raw).length+1;if(++count>1000000)fail('limit');
   if(rows.length&&(rows.length===500||bytes+n>200000)){yield {payload:{json_rows:'['+rows.join(',')+']'},rows:rows.length};rows=[];bytes=2;}
   rows.push(raw);bytes+=n;
  }if(rows.length)yield {payload:{json_rows:'['+rows.join(',')+']'},rows:rows.length};if(count===0)fail('empty');
 }
 const nativeError=e=>{const codes={FILE_SIZE:'native_size',CANONICAL_JSON_REQUIRED:'format',IMPORT_RECORD_LIMIT:'record',INVALID_NATIVE_MANIFEST:'record',IMPORT_TOTAL_LIMIT:'limit',IMPORT_EMPTY:'empty',NATIVE_PROVIDER_UNSUPPORTED:'format'};if(e instanceof TypeError)fail('encoding');fail(codes[e.message]||e.message);};
 async function nativeObject(file,stop=()=>false){
  for(let offset=0;offset<file.size;offset+=65536){if(stop())fail('paused');const bytes=new Uint8Array(await file.slice(offset,offset+65536).arrayBuffer());let i=offset===0&&bytes[0]===239&&bytes[1]===187&&bytes[2]===191?3:0;for(;i<bytes.length;i++){if([32,9,10,13].includes(bytes[i]))continue;return bytes[i]===123;}}fail('empty');
 }
 async function* nativeChunks(file,info,stop=()=>false){
  if(file.size>67108864)fail('native_size');const overhead=encoder.encode(info.raw_header).length+100;let rows=[],bytes=overhead,parts=0;
  const part=()=>({payload:{native_json:'{"header":'+info.raw_header+',"rows":['+rows.join(',')+'],"file_rows":'+info.native.rows+'}'},rows:rows.length});
  try{for await(const item of globalThis.BatchImportReader.datasetStream(file,{bounded:true,stop})){
   if(!Object.hasOwn(item,'raw_row'))continue;const n=encoder.encode(item.raw_row).length+1;if(n+overhead>200000)fail('record');
   if(rows.length&&(rows.length===500||bytes+n>200000)){if(++parts>1000)fail('limit');yield part();rows=[];bytes=overhead;}rows.push(item.raw_row);bytes+=n;
  }if(rows.length){if(++parts>1000)fail('limit');yield part();}}catch(e){nativeError(e);}
 }
 async function* chunks(file,stop,onBytes,info=null){if(info?.native){yield* nativeChunks(file,info,stop);return;}if(format(file)==='json'){yield* jsonChunks(file,stop,onBytes);return;}const csv=format(file)==='csv';let header=null,rows=[],base=encoder.encode(JSON.stringify({rows:[]})).length,bytes=base,count=0;
  const part=()=>csv?{csv:header+'\n'+rows.join('\n')+'\n'}:{rows};
  for await(let record of records(file,stop,onBytes)){
   if(header===null){record=record.replace(/^\uFEFF/,'');if(csv){header=record;if(encoder.encode(header).length>8192)fail('record');base=bytes=encoder.encode(JSON.stringify({csv:header+'\n'})).length;continue;}header='';}
   let row=record;if(!csv){try{row=JSON.parse(record);}catch{fail('format');}if(!row||Array.isArray(row)||typeof row!=='object')fail('format');}
   // For CSV, the two JSON quotes account for the escaped line feed.
   const n=encoder.encode(JSON.stringify(row)).length;
   if(base+n>BUDGET)fail('record');if(++count>1000000)fail('limit');
   if(rows.length&&(rows.length===500||bytes+n+(csv?0:1)>BUDGET)){
    yield {payload:part(),rows:rows.length};rows=[];bytes=base;
   }
   bytes+=n+(!csv&&rows.length?1:0);rows.push(row);
  }
  if(rows.length)yield {payload:part(),rows:rows.length};if(count===0)fail('empty');
 }
 async function inspect(file,stop=()=>false,progress=()=>{},rowLimit=1000000){
  if(!Number.isSafeInteger(rowLimit)||rowLimit<1)fail('ROW_LIMIT_CONFIGURATION');
  if(format(file)==='json'&&await nativeObject(file,stop)){
   if(file.size>67108864)fail('native_size');const hash=new SHA256();let info,bytes=0;
   try{for await(const item of globalThis.BatchImportReader.datasetStream(file,{bounded:true,stop,rowLimit,onBytes:b=>{hash.update(b);bytes+=b.length;progress(bytes/file.size);}}))if(item.header)info=item;}catch(e){nativeError(e);}
   if(!info?.native)fail('format');const result={hash:hash.hex(),rows:info.count,chunks:0,format:'native',service:info.header.provider==='google_gsc'?'gsc':'ga4',native:{header:info.header,rows:info.count},raw_header:info.raw_header};
   for await(const chunk of nativeChunks(file,result,stop))result.chunks++;return result;
  }
  const hash=new SHA256();let rows=0,parts=0,bytes=0;for await(const chunk of chunks(file,stop,b=>{hash.update(b);bytes+=b.length;progress(bytes/file.size);})){rows+=chunk.rows;if(rows>rowLimit)fail('ROW_LIMIT');parts++;if(parts>4096)fail('limit');}return {hash:hash.hex(),rows,chunks:parts,format:format(file)};}
 globalThis.LargeUploadReader={SHA256,chunks,inspect,format};
})();
