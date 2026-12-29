'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
require('../public/assets/js/batch-import-reader.js');
require('../public/assets/js/large-upload-reader.js');

async function exportRow(row) {
  let blob;
  const window = {};
  vm.runInNewContext(fs.readFileSync(__dirname+'/../public/assets/js/report-csv.js','utf8'), {
    window, Blob, URL:{createObjectURL(b){blob=b;return 'blob:test';},revokeObjectURL(){}},
    document:{createElement:()=>({click(){},remove(){}}),body:{append(){}}},setTimeout:f=>f()
  });
  window.downloadReportCsv('audit',[row],row.length);
  return blob.text();
}
test('numeric metrics and empty cells',async()=>{
  assert.equal(await exportRow([0,-5,1.5,false,null]),'"0","-5","1.5","false",""');
});
test('formula prefixes and CSV quoting',async()=>{
  const cells=[' =2','\t+3','\u200B@A','＝4','-3'];
  assert.equal(await exportRow([...cells,'a"b,c']),cells.map(x=>'"\''+x+'"').join(',')+',"a""b,c"');
});
const file=text=>Object.assign(new Blob([text]),{name:'metrics.csv'});
for(const [reader,budget] of [[BatchImportReader,200000],[BatchImportReader,400000],[LargeUploadReader,350000]]){
  const parts=f=>reader===BatchImportReader?reader.chunks(f,{_reader:{chunk_bytes:budget}}):reader.chunks(f);
  test('exact limit and one byte over '+budget,async()=>{
    const overhead=Buffer.byteLength(JSON.stringify({csv:'h\n\n'}));
    const size=budget-overhead;
    const row='\x01'.repeat(Math.floor(size/6))+'x'.repeat(size%6);
    const iterator=parts(file('h\n'+row));
    assert.equal(Buffer.byteLength(JSON.stringify((await iterator.next()).value.payload)),budget);
    await iterator.return();
    await assert.rejects(parts(file('h\n'+row+'x')).next(),/record|IMPORT_RECORD_LIMIT/);
  });
  test('serialized payload and replay '+budget,async()=>{
    const header='h'.repeat(8000);
    const row='я'.repeat(490)+'\\'.repeat(10);
    const rows=Array.from({length:501},(_,i)=>row+i);
    const input=file([header,...rows].join('\r\n'));
    let count=0,chunks=0;
    for await(const part of parts(input)){
      assert.ok(Buffer.byteLength(JSON.stringify(part.payload))<=budget);
      assert.equal(part.payload.csv,header+'\n'+rows.slice(count,count+part.rows).join('\n')+'\n');
      count+=part.rows;chunks++;
    }
    assert.equal(count,501);
    if(reader===LargeUploadReader)assert.equal((await reader.inspect(input)).chunks,chunks);
  });
}
