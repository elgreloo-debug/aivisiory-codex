'use strict';
const assert=require('node:assert/strict'),crypto=require('node:crypto');
require('../public/assets/js/batch-import-reader.js');require('../public/assets/js/large-upload-reader.js');const R=globalThis.LargeUploadReader;let n=0;
const check=(actual,expected)=>{assert.deepEqual(actual,expected);n++;};
const file=data=>new File([data],'rows.json');
async function chunks(f,stop){const result=[];for await(const part of R.chunks(f,stop))result.push(part);return result;}
async function reject(data,code){await assert.rejects(()=>R.inspect(file(data)),error=>error.message===code);n++;}
(async()=>{
 const input=Array.from({length:1001},(_,i)=>({query:'запит'+i,text:'braces } [, quote" slash\\',nested:{values:[1,null,true]}}));
 const source=Buffer.from('\ufeff \r\n'+JSON.stringify(input)+'\t\n');const f=file(source);let largest=0;
 f.arrayBuffer=()=>{throw Error('WHOLE_FILE_READ');};f.text=()=>{throw Error('WHOLE_FILE_READ');};const slice=f.slice.bind(f);f.slice=(a,b)=>{largest=Math.max(largest,b-a);return slice(a,b);};
 const info=await R.inspect(f),parts=await chunks(f);check(info.hash,crypto.createHash('sha256').update(source).digest('hex'));check(info.rows,1001);check(info.chunks,3);check(info.format,'json');check(largest,65536);check(parts.map(p=>p.rows),[500,500,1]);check(parts.flatMap(p=>JSON.parse(p.payload.json_rows)),input);
 for(const part of parts){check(Object.keys(part.payload),['json_rows']);assert(Buffer.byteLength(part.payload.json_rows)<=200000);n++;assert(Buffer.byteLength(JSON.stringify(part.payload))<600000);n++;}
 const literal='[{"clicks":1e0,"large":9007199254740993,"fraction":0.125001}]';check((await chunks(file(literal)))[0].payload.json_rows,literal);
 const boundary='['+' '.repeat(65000)+JSON.stringify({p:'a'.repeat(528)+'Ж'})+']';check(JSON.parse((await chunks(file(boundary)))[0].payload.json_rows)[0].p,'a'.repeat(528)+'Ж');
 const row=JSON.stringify({p:'a'.repeat(65536-8)});check(Buffer.byteLength(row),65536);check((await R.inspect(file('['+row+']'))).rows,1);await reject('['+JSON.stringify({p:'a'.repeat(65536-7)})+']','record');
 await reject('[]','empty');for(const bad of ['{}','[1]','[[]]','[{}]','[{"x":1},]','[,{}]','[{"x":1}{"x":2}]','[{"x":1}] garbage','[{"x":1}][]','[{"x":1}','[{"x":"unfinished}]','[{"x":[}]}'])await reject(bad,'format');
 await reject(Buffer.from([91,123,34,120,34,58,34,255,34,125,93]),'encoding');
 check((await R.inspect(file('[{"x":'+'['.repeat(14)+'1'+']'.repeat(14)+'}]'))).rows,1);await reject('[{"x":'+'['.repeat(15)+'1'+']'.repeat(15)+'}]','depth');
 await assert.rejects(()=>R.inspect(f,()=>true),e=>e.message==='paused');n++;
 const many=file(JSON.stringify(Array.from({length:1001},(_,i)=>({i,text:'x'.repeat(1000)}))));let paused=false;const iterator=R.chunks(many,()=>paused);await iterator.next();paused=true;await assert.rejects(()=>iterator.next(),e=>e.message==='paused');n++;
 const texts=require('../config/large_dataset_text_20261106.json');check(Object.keys(texts.en.upload),Object.keys(texts.ru.upload));check(Object.keys(texts.en.upload),Object.keys(texts.uk.upload));for(const lang of ['en','ru','uk'])for(const key of ['upload_help','format','depth']){assert(texts[lang].upload[key].trim());n++;}
 console.log(JSON.stringify({status:'PASS',assertions:n,scope:'Streaming raw JSON chunks,independent SHA,UTF8/escapes/depth/record boundaries,numeric lexeme preservation,pause andEN/RU/UK keys'}));
})().catch(error=>{console.error(error);process.exit(1);});
