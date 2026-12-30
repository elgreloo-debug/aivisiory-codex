'use strict';
const fs=require('node:fs'),assert=require('node:assert/strict'),vm=require('node:vm');
const js=fs.readFileSync(__dirname+'/../public/assets/js/analysis-workspace.js','utf8');
const start=js.indexOf(' let selectionRevision='),end=js.indexOf(" const live=byId('check-published')",start);
assert(start>=0&&end>start);
let change;
const selectedId={addEventListener:(name,handler)=>{assert.equal(name,'change');change=handler;}};
const selectedUrl={},result={dataset:{page:'42'}},fields=[{},{},{}];
const controls={'psi-select':{},'psi-target':{},'psi-run':{}};
const document={querySelectorAll:s=>({'#pagespeed-connect .psi-page':fields,'#pagespeed-connect .psi-result':[result]})[s]};
vm.runInNewContext(js.slice(start,end),{selectedId,selectedUrl,document,byId:id=>controls[id]});
for(const id of ['43','','42','45']){
 selectedId.value=id;selectedUrl.textContent=id?'https://large.example/'+id:'';change();
 assert.equal(result.hidden,id!=='42');
 assert.equal(controls['psi-target'].textContent,selectedUrl.textContent);
 assert.equal(controls['psi-select'].hidden,Boolean(id));
 assert.equal(controls['psi-run'].disabled,!id);
 assert(fields.every(f=>f.value===id));
}
console.log('PASS PageSpeed selected URL and stale results');
const google=fs.readFileSync(__dirname+'/../public/assets/js/google-reports.js','utf8');
const env={speedRoot:{querySelectorAll:s=>s==='.psi-page'?fields:[result]},el:id=>controls[id],speedBusy:false,url:'https://large.example/42',targetId:'42'};
vm.createContext(env);
vm.runInContext(google.slice(google.indexOf(' function syncSpeedPanel('),google.indexOf(' async function updateSpeedPanel(')),env);
for(const id of ['42','43','live','0','42']){
 env.targetId=id;env.syncSpeedPanel();
 assert.equal(result.hidden,id!=='42');
 assert.equal(controls['psi-run'].disabled,!(Number(id)>0));
}
console.log('PASS Google connections PageSpeed result binding');
