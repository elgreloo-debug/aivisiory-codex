'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/assets/js/raw-source-upload.js','utf8');
const file=new Blob(['Пример,1\n']);
const header={service:'gsc',sha256:'b'.repeat(64),request_key:'c'.repeat(32),format:'csv',lang:'ru'};
const id='a'.repeat(32);
for(const kind of ['batch','large']){
 const path='/aivisiory/api/'+(kind==='batch'?'batch-imports':'large-datasets');
 async function send(mutate,ok=true,lang="ru",truncated=false){
  const request={...header,lang};
  const receipt={sha256:header.sha256,bytes:file.size,request_key:header.request_key,format:header.format};
  const result={id,state:'COMPLETED',service:header.service,rows:1,...(kind==='batch'?
    {report_id:42,metadata:{_source_file:{...receipt}}}:
    {source_file:{...receipt},source_sha256:receipt.sha256})};
  const body={result,source_file:receipt};
  mutate(body);
  const context={URL,Blob,location:{href:'https://example.test/'},fetch:async(url,opts)=>{
    assert.equal(url.pathname,path);
    assert.equal(url.searchParams.get('lang'),lang);
    assert.equal(opts.credentials,'same-origin');
    assert.equal(await opts.body.text(),JSON.stringify(request)+'\n'+await file.text());
    return {ok,json:async()=>{if(truncated)throw SyntaxError('EOF');return body;}};
  }};
  vm.runInNewContext(source,context);
  return context.RawSourceUpload.send(path,request,file,{kind,id,rows:1});
 }
 for(const [locale,pattern] of Object.entries({en:/Check history/,ru:/Проверьте историю/,uk:/Перевірте історію/,ua:/Перевірте історію/})){
  test(kind+' truncated '+locale,()=>assert.rejects(send(()=>{},true,locale,true),
   e=>e.message==='IMPORT_RECEIPT_MISMATCH'&&pattern.test(e.userMessage)));
 }
 test(kind+' confirmed replay',async()=>assert.equal((await send(b=>b.result.replayed=true)).result.id,id));
 test(kind+' preserves HTTP error',async()=>await assert.rejects(send(b=>b.error='IMPORT_RATE_LIMIT',false),/IMPORT_RATE_LIMIT/));
 for(const [name,change] of Object.entries({
  missing:b=>delete b.source_file,partial:b=>delete b.result,
  open:b=>b.result.state='OPEN',wrongId:b=>b.result.id='d'.repeat(32),
  wrongService:b=>b.result.service='ga4',rows:b=>b.result.rows=2,
  digest:b=>b.source_file.sha256='d'.repeat(64),bytes:b=>b.source_file.bytes++,
  key:b=>b.source_file.request_key='e'.repeat(32),format:b=>b.source_file.format='json',
  nested:b=>{(b.result.source_file||b.result.metadata._source_file).bytes++;},
  output:b=>{if(kind==='batch')b.result.report_id=null;else b.result.source_sha256='';}
 }))test(kind+' rejects '+name,()=>assert.rejects(send(change),/IMPORT_RECEIPT_MISMATCH/));
}
