// Check the actual history formatter on both sides without a remote service.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/assets/js/service-workbench.js','utf8');
const title = source.split('\n').find(line=>line.trimStart().startsWith('function serviceTitle('));
assert.ok(title);
const rows = JSON.parse(execFileSync('php',['-r',String.raw`
require 'src/ServiceWorkbench/Catalog.php';
require 'src/ServiceWorkbench/View.php';
use AIVisiory\ServiceWorkbench\{Catalog,View};
$catalog=Catalog::all();
$items=[];
foreach($catalog as $id=>$def)$items[]=['service_id'=>$id,'id'=>count($items)+1,'created_at'=>'2026-12-16','state'=>'READY'];
foreach(['en','ru','uk','ua'] as $lang)$views[$lang]=View::rows($items,17,$lang);
echo json_encode([$catalog,$views],JSON_THROW_ON_ERROR);
`]));
const [catalog,views]=rows;
assert.equal(Object.keys(catalog).length,39);
let checks=0;
for(const [lang,html] of Object.entries(views)){
  const format=vm.runInNewContext('('+title+')',{c:{service_catalog:catalog,lang}});
  for(const [id,item] of Object.entries(catalog)){
    const expected=item['title_'+(lang==='ua'?'uk':lang)];
    assert.ok(expected?.trim(),lang+' '+id);
    assert.equal(format(id),expected);
    const escaped=expected.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'",'&#039;');
    assert.ok(html.includes('data-service="'+id+'"><strong>'+escaped+' #'),lang+' '+id);
    checks++;
  }
  assert.equal(format('unregistered'),'unregistered');
}
console.log('PASS',checks,'catalog labels across server history and client formatter');
