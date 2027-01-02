'use strict';
const fs=require('node:fs'),assert=require('node:assert/strict'),vm=require('node:vm');
const js=fs.readFileSync(__dirname+'/../public/assets/js/analysis-workspace.js','utf8');
function block(source,from,to){
 const start=source.indexOf(from);
 assert.notEqual(start,-1,'Missing start: '+from);
 const end=source.indexOf(to,start+from.length);
 assert(end>start,'Missing end: '+to);
 return source.slice(start,end);
}
const selection=block(js,' let selectionRevision='," const live=byId('check-published')");
let change;
const selectedId={addEventListener:(name,handler)=>{assert.equal(name,'change');change=handler;}};
const selectedUrl={},result={dataset:{page:'42'}},fields=[{},{},{}];
const controls={'psi-select':{},'psi-target':{},'psi-run':{}};
const document={querySelectorAll:s=>({'#pagespeed-connect .psi-page':fields,'#pagespeed-connect .psi-result':[result]})[s]};
vm.runInNewContext(selection,{selectedId,selectedUrl,document,byId:id=>controls[id]});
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
vm.runInContext(block(google,' function syncSpeedPanel(',' async function updateSpeedPanel('),env);
for(const id of ['42','43','live','0','42']){
 env.targetId=id;env.syncSpeedPanel();
 assert.equal(result.hidden,id!=='42');
 assert.equal(controls['psi-run'].disabled,!(Number(id)>0));
}
console.log('PASS Google connections PageSpeed result binding');

const drafts=['analysis-html','http-evidence','crawl-evidence'];
const ui=Object.fromEntries([...drafts,'analyze-save','report-permalink','copy-saved-plan','report-content'].map(id=>[id,{value:'',hidden:false}]));
ui['report-content'].replaceChildren=()=>{ui.cleared=true;};
const field={value:'1',dataset:{},addEventListener:(_,fn)=>field.change=fn};
const page={textContent:'https://example.org/a'};
const state={selectedId:field,selectedUrl:page,document,byId:id=>ui[id],plan:'A',show(){},
 location:{href:'https://app.example/analysis-workspace?project_id=1&report_id=123&lang=ru'},
 history:{replaceState:(_,__,href)=>{state.location.href=String(href);}},URL};
vm.runInNewContext(selection,state);
function switchPage(id,slug){field.value=id;page.textContent='https://example.org/'+slug;field.change();}
const values=()=>drafts.map(id=>ui[id].value);
drafts.forEach(id=>ui[id].value=id+' A');
switchPage('1','a');
assert.deepEqual(values(),drafts.map(id=>id+' A'));
switchPage('2','b');
assert.deepEqual(values(),['','','']);
assert(ui.cleared&&ui['report-permalink'].hidden&&ui['copy-saved-plan'].hidden&&!state.plan);
assert(!new URL(state.location.href).searchParams.has('report_id'));
assert.equal(new URL(state.location.href).searchParams.get('url_id'),'2');
ui['analysis-html'].value='B';
switchPage('1','a');
assert.deepEqual(values(),drafts.map(id=>id+' A'));
switchPage('2','b');
assert.deepEqual(values(),['B','','']);
assert.equal(field.dataset.restoredDraft,'1');
switchPage('2','renamed');
assert.deepEqual(values(),['','','']);
console.log('PASS page drafts isolated by ID and URL, previous report and copy action cleared');

(async()=>{
 let submit,sent=0,rendered=0,completed=0,abandoned=0;
 ui['saved-analysis-form']={addEventListener:(_,handler)=>submit=handler};
 ui['selected-url-id']=field;
 ui['analysis-html'].value='<p>Draft B</p>';
 let replyId='1';
 const ctx={...state,message:{textContent:'loading'},selectionRevision:1,savingPage:false,c:{project:1},t:{loading:'loading'},AIVPendingRequests:{confirmed:()=>true,deadline:()=>({signal:{aborted:false},clear(){}})},
  retry:{async keyFor(){return 'test';},rejected(){abandoned++;},complete(){completed++;}},
  async fetch(){sent++;return {ok:true,status:201,json:async()=>({saved:{url_id:replyId,url:page.textContent,result:{source:'USER_SUPPLIED_HTML'}}})};},
  renderReport(){rendered++;},async load(){}};
 // Include the adjacent copy handler. Its internal variable name is not a boundary.
 let copy;
 const copied=[];
 ui['copy-saved-plan'].addEventListener=(event,fn)=>{assert.equal(event,'click');copy=fn;};
 ctx.navigator={clipboard:{async writeText(value){copied.push(value);}}};
 vm.runInNewContext(block(js," byId('saved-analysis-form').addEventListener",'\n})();'),ctx);
 assert.equal(ui['copy-saved-plan'].hidden,true);
 await copy();
 assert.deepEqual(copied,[]);
 const save=()=>submit({preventDefault(){}});
 ui['analyze-save'].setAttribute=function(name,value){this[name]=value;};
 const stale=save();assert.equal(ui['analyze-save']['aria-busy'],'true');ui['analysis-html'].value='new';await stale;
 assert.equal(sent,0);assert.equal(abandoned,1);
 assert.equal(ui['analyze-save']['aria-busy'],'false');
 await save();assert.equal(sent,1);assert.equal(completed,0);assert.equal(rendered,0);
 replyId=field.value;await save();assert.equal(completed,1);assert.equal(rendered,1);
 assert.equal(ui['analyze-save'].disabled,false);
 ctx.plan='Plan B';
 await copy();
 ctx.plan='  ';
 await copy();
 assert.deepEqual(copied,['Plan B']);
 console.log('PASS stale draft cancelled before dispatch, mismatched saved identity rejected, valid reply rendered');
})().catch(e=>{console.error(e);process.exitCode=1;});
