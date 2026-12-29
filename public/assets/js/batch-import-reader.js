'use strict';
(()=>{
 const stable=v=>Array.isArray(v)?v.map(stable):v&&typeof v==='object'?Object.fromEntries(Object.keys(v).sort().map(k=>[k,k==='dimensions'&&Array.isArray(v[k])?[...v[k]].sort():stable(v[k])])):v;
 // Leave room for PHP's JSON slash escaping as well as wrapper/header bytes.
 const encoder=new TextEncoder(),MAX_FILE=64*1024*1024,SMALL_JSON=16*1024*1024,MAX_ROWS=50000,MAX_BATCH=200000,jsonCache=new WeakMap(),manifestCache=new WeakMap();
 function check(file){if(!file||file.size<1||file.size>MAX_FILE)throw Error('FILE_SIZE');}
 async function json(file){check(file);if(!jsonCache.has(file))jsonCache.set(file,(async()=>JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(await file.arrayBuffer())))());return jsonCache.get(file);}
 // Large datasets are scanned twice: validate the whole document before
 // uploading, then replay rows with bounded token and batch memory.
 async function* datasetStream(file,options={}){
  const rowLimit=options.rowLimit??MAX_ROWS;if(!Number.isSafeInteger(rowLimit)||rowLimit<1)throw Error('ROW_LIMIT_CONFIGURATION');
  let byteOffset=0,lastRaw='';const rawHeaders=new WeakMap(),stop=options.stop||(()=>false);
  const reader=options.bounded?{async read(){if(stop())throw Error('paused');if(byteOffset>=file.size)return {done:true};const bytes=new Uint8Array(await file.slice(byteOffset,byteOffset+65536).arrayBuffer());byteOffset+=bytes.length;options.onBytes?.(bytes);return {value:bytes,done:false};},async cancel(){},releaseLock(){}}:file.stream().getReader(),decoder=new TextDecoder('utf-8',{fatal:true});
  let text='',offset=0,ended=false;
  async function peek(){while(offset===text.length&&!ended){const next=await reader.read();text=decoder.decode(next.value||new Uint8Array(),{stream:!next.done});offset=0;ended=next.done;}return text[offset];}
  async function take(){const ch=await peek();if(ch!==undefined)offset++;return ch;}
  async function space(){for(;;){const ch=await peek();if(ch===undefined)return;const match=/^[ \t\r\n]+/.exec(text.slice(offset));if(!match)return;offset+=match[0].length;}}
  async function expect(ch){await space();if(await take()!==ch)throw Error('CANONICAL_JSON_REQUIRED');}
  async function value(){
   await space();let token='',quoted=false,escaped=false,depth=0;
   for(;;){const ch=await peek();if(ch===undefined){if(!token||quoted||depth)throw Error('CANONICAL_JSON_REQUIRED');break;}
    if(!quoted&&depth===0&&token&&/[ \t\r\n,}\]]/.test(ch))break;
    await take();token+=ch;if(token.length>200000)throw Error('IMPORT_RECORD_LIMIT');
    if(quoted){if(escaped)escaped=false;else if(ch==='\\')escaped=true;else if(ch==='"')quoted=false;}
    else if(ch==='"')quoted=true;else if(ch==='{'||ch==='['){if(++depth>64)throw Error('IMPORT_RECORD_LIMIT');}else if(ch==='}'||ch===']'){if(--depth<0)throw Error('CANONICAL_JSON_REQUIRED');}
    if(!quoted&&depth===0&&(ch==='"'||ch==='}'||ch===']'))break;
   }
   try{lastRaw=token;return JSON.parse(token);}catch{throw Error('CANONICAL_JSON_REQUIRED');}
  }
  let count=0,rowLocation=null;
  const canonicalKeys=['start','end','currency','rows','_source_context'],nativeKeys=['provider','period','request_context','response'];
  async function* object(kind){
   await expect('{');const keys=new Set(),header={},rawFields=[];await space();
   if(await peek()==='}'){await take();rawHeaders.set(header,'{}');return header;}
   for(;;){const key=await value();if(typeof key!=='string'||keys.has(key)||(kind==='root'&&![...canonicalKeys,...nativeKeys].includes(key)))throw Error('CANONICAL_JSON_REQUIRED');keys.add(key);await expect(':');let field,rawField;
    if(key==='rows'){
     if(rowLocation!==null)throw Error('CANONICAL_JSON_REQUIRED');rowLocation=kind;await expect('[');await space();
     if(await peek()!==']')for(;;){if(stop())throw Error('paused');const row=await value(),raw_row=lastRaw;if(++count>MAX_ROWS)throw Error('IMPORT_TOTAL_LIMIT');if(count>rowLimit)throw Error('ROW_LIMIT');yield {row,raw_row};await space();const sep=await take();if(sep===']')break;if(sep!==',')throw Error('CANONICAL_JSON_REQUIRED');}else await take();
     field=[];rawField='[]';
    }else if(kind==='root'&&key==='response'){field=yield* object('response');rawField=rawHeaders.get(field);}else{field=await value();rawField=lastRaw;}
    rawFields.push(JSON.stringify(key)+':'+rawField);
    Object.defineProperty(header,key,{value:field,enumerable:true,writable:true,configurable:true});
    if(encoder.encode(JSON.stringify(header)).length>65536||encoder.encode(rawFields.join(',')).length+2>65536)throw Error('INVALID_NATIVE_MANIFEST');
    await space();const sep=await take();if(sep==='}')break;if(sep!==',')throw Error('CANONICAL_JSON_REQUIRED');
   }
   rawHeaders.set(header,'{'+rawFields.join(',')+'}');return header;
  }
  try{
   const header=yield* object('root');await space();if(await peek()!==undefined)throw Error('CANONICAL_JSON_REQUIRED');
   const native=Object.hasOwn(header,'provider');
   if(Object.keys(header).some(k=>!(native?nativeKeys:canonicalKeys).includes(k))||rowLocation!==(native?'response':'root'))throw Error('CANONICAL_JSON_REQUIRED');
   if(native&&!['google_gsc','google_ga4'].includes(header.provider))throw Error('NATIVE_PROVIDER_UNSUPPORTED');
   if(!count)throw Error('IMPORT_EMPTY');yield {header,count,native,raw_header:rawHeaders.get(header)};
  }finally{await reader.cancel().catch(()=>{});reader.releaseLock();}
 }
 async function largeManifest(file){
  if(!manifestCache.has(file))manifestCache.set(file,(async()=>{let result;for await(const item of datasetStream(file))if(item.header)result=item;return result;})());
  return manifestCache.get(file);
 }
 async function nativeInfo(file){check(file);if(!file.name.toLowerCase().endsWith('.json'))return null;if(file.size>SMALL_JSON){const info=await largeManifest(file);return info.native?{service:info.header.provider==='google_gsc'?'gsc':'ga4',native:{header:info.header,rows:info.count}}:null;}const data=await json(file);if(!data||Array.isArray(data)||typeof data!=='object')throw Error('CANONICAL_JSON_REQUIRED');if(!Object.hasOwn(data,'provider'))return null;if(!['google_gsc','google_ga4'].includes(data.provider))throw Error('NATIVE_PROVIDER_UNSUPPORTED');if(!data.response||!Array.isArray(data.response.rows))throw Error('INVALID_NATIVE_MANIFEST');const rows=data.response.rows.length;if(rows<1)throw Error('IMPORT_EMPTY');if(rows>MAX_ROWS)throw Error('IMPORT_TOTAL_LIMIT');const header={...data,response:{...data.response,rows:[]}};return {service:data.provider==='google_gsc'?'gsc':'ga4',native:{header,rows}};}
 async function* records(file){const decoder=new TextDecoder('utf-8',{fatal:true}),reader=file.stream().getReader();let row='',quoted=false,skipLf=false;try{for(;;){const {done,value}=await reader.read();const text=decoder.decode(value||new Uint8Array(),{stream:!done});for(const char of text){if(skipLf){skipLf=false;if(char==='\n')continue;}if(char==='"')quoted=!quoted;if(!quoted&&(char==='\r'||char==='\n')){if(row.trim())yield row;row='';skipLf=char==='\r';}else row+=char;if(row.length>131072)throw Error('IMPORT_RECORD_LIMIT');}if(done)break;}if(quoted)throw Error('CSV_QUOTE');if(row.trim())yield row;}finally{await reader.cancel().catch(()=>{});reader.releaseLock();}}
 async function* chunks(file,metadata){check(file);const budget=metadata._reader?.chunk_bytes===200000||metadata._native?MAX_BATCH:400000;let count=0;
  if(file.name.toLowerCase().endsWith('.csv')){
   if(metadata._native)throw Error('NATIVE_CHUNK_REQUIRED');
   let header=null,headerBytes=0,rows=[],bytes=0;
   const payload=()=>({csv:header+'\n'+rows.join('\n')+'\n'});
   for await(const record of records(file)){
    if(header===null){
     header=record.replace(/^\uFEFF/,'');
     if(encoder.encode(header).length>8192)throw Error('CSV_HEADER');
     headerBytes=encoder.encode(JSON.stringify({csv:header+'\n'})).length;
     continue;
    }
    // A JSON string's two quotes cost the same as the escaped line feed.
    const n=encoder.encode(JSON.stringify(record)).length;
    if(n+headerBytes>budget)throw Error('IMPORT_RECORD_LIMIT');
    if(++count>MAX_ROWS)throw Error('IMPORT_TOTAL_LIMIT');
    if(rows.length&&(rows.length>=500||bytes+n+headerBytes>budget)){
     yield {payload:payload(),rows:rows.length};rows=[];bytes=0;
    }
    rows.push(record);bytes+=n;
   }
   if(rows.length)yield {payload:payload(),rows:rows.length};
  }
  else if(file.name.toLowerCase().endsWith('.json')){
   if(file.size>SMALL_JSON){
    const {header,count:total,native}=await largeManifest(file);let overhead=2;
    if(native){if(!metadata._native||metadata._native.provider!==header.provider||metadata._native.expected_rows!==total)throw Error('NATIVE_MANIFEST_MISMATCH');overhead=encoder.encode(JSON.stringify(header)).length+100;}
    else{
     if(metadata._native)throw Error('NATIVE_CHUNK_REQUIRED');
     if(header.start!==metadata.start||header.end!==metadata.end||(metadata.currency&&header.currency!==metadata.currency)||(header._source_context&&JSON.stringify(stable(header._source_context))!==JSON.stringify(stable(metadata._source_context))))throw Error('IMPORT_METADATA_MISMATCH');
    }
    const payload=rows=>native?{native:{header,rows,file_rows:total}}:{rows};let rows=[],bytes=overhead;
    for await(const item of datasetStream(file)){if(!Object.hasOwn(item,'row'))continue;const n=encoder.encode(JSON.stringify(item.row)).length+1;if(n+overhead>budget)throw Error('IMPORT_RECORD_LIMIT');if(rows.length&&(rows.length>=500||bytes+n>budget)){yield {payload:payload(rows),rows:rows.length};rows=[];bytes=overhead;}rows.push(item.row);bytes+=n;count++;}
    if(rows.length)yield {payload:payload(rows),rows:rows.length};return;
   }

   const data=await json(file),native=await nativeInfo(file);let source,overhead=2;
   if(native){if(!metadata._native||metadata._native.provider!==data.provider||metadata._native.expected_rows!==native.native.rows)throw Error('NATIVE_MANIFEST_MISMATCH');source=data.response.rows;overhead=encoder.encode(JSON.stringify(native.native.header)).length+100;if(overhead>65536+100)throw Error('INVALID_NATIVE_MANIFEST');}
   else{if(metadata._native)throw Error('NATIVE_CHUNK_REQUIRED');if(!data||Array.isArray(data)||!Array.isArray(data.rows)||Object.keys(data).some(k=>!['start','end','currency','rows','_source_context'].includes(k)))throw Error('CANONICAL_JSON_REQUIRED');if(data.start!==metadata.start||data.end!==metadata.end||(metadata.currency&&data.currency!==metadata.currency))throw Error('IMPORT_METADATA_MISMATCH');if(data._source_context&&JSON.stringify(stable(data._source_context))!==JSON.stringify(stable(metadata._source_context)))throw Error('IMPORT_METADATA_MISMATCH');source=data.rows;}
   if(source.length>MAX_ROWS)throw Error('IMPORT_TOTAL_LIMIT');let rows=[],bytes=overhead;
   const payload=items=>native?{native:{header:native.native.header,rows:items,file_rows:native.native.rows}}:{rows:items};
   for(const row of source){const n=encoder.encode(JSON.stringify(row)).length+1;if(n+overhead>budget)throw Error('IMPORT_RECORD_LIMIT');if(rows.length&&(rows.length>=500||bytes+n>budget)){yield {payload:payload(rows),rows:rows.length};rows=[];bytes=overhead;}rows.push(row);bytes+=n;count++;}if(rows.length)yield {payload:payload(rows),rows:rows.length};
  }else throw Error('FILE_FORMAT');if(count===0)throw Error('IMPORT_EMPTY');
 }
 globalThis.BatchImportReader={records,chunks,nativeInfo,datasetStream};
})();
