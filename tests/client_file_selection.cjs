'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const js=fs.readFileSync(__dirname+'/../public/assets/js/service-workbench.js','utf8');
const pending=[];
const input={addEventListener:(name,fn)=>{input.change=fn;},getAttribute:()=>null,setCustomValidity:()=>{},
 files:[{size:12,name:'page.json',arrayBuffer:()=>new Promise(resolve=>pending.push(resolve))}]};
const page={addEventListener:(name,fn)=>{page.change=fn;}};
const button={},draft={value:'keep draft'};
const ui={'selected-url-id':page,'service-data-file':input,'service-run':button,'service-data':draft,'service-select':{value:'schema'}};
const ctx={by:id=>ui[id],fileGeneration:0,fileLoading:false,busy:false,inputOrigin:null,clearFieldError(){},renderPageOptions(){}};
vm.createContext(ctx);
const fragment=(a,b)=>{
 const i=js.indexOf(a),j=js.indexOf(b,i+1);
 assert(i>=0&&j>i);
 vm.runInContext(js.slice(i,j),ctx);
};
fragment(' function invalidateFileRead()', ' // A manual edit');
fragment(' // An in-flight file',' const csvTemplates=');
(async()=>{
 const first=input.change();
 assert(button.disabled&&ctx.fileLoading);
 page.change();
 assert(!button.disabled&&!ctx.fileLoading);
 const second=input.change();
 pending[0](new ArrayBuffer(0));await first;
 assert(button.disabled&&ctx.fileLoading);
 page.change();
 pending[1](new ArrayBuffer(0));await second;
 assert.equal(draft.value,'keep draft');
 assert(!button.disabled&&!ctx.fileLoading);
 console.log('PASS pending imports cannot overwrite a new page draft or unlock a newer import');
})().catch(err=>{console.error(err);process.exitCode=1;});

const html={value:'<h1>A</h1>',addEventListener:(_,fn)=>html.edit=fn};
ui['service-html']=html;
ui['selected-url']={textContent:'https://example.org/a'};
page.value='1';
fragment(' function selectedPageUrl()', ' // An in-flight file');
const htmlAllowed=new Set(['html']);
const data={};
ctx.collectServiceHtml(data,htmlAllowed);
assert.equal(data.html,html.value);
page.value='2';
assert.throws(()=>ctx.collectServiceHtml({},htmlAllowed),/STALE_PAGE_HTML/);
page.value='1';ui['selected-url'].textContent+='?new';
assert.throws(()=>ctx.collectServiceHtml({},htmlAllowed),/STALE_PAGE_HTML/);
html.value='<h1>New</h1>';html.edit();
ctx.collectServiceHtml(data,htmlAllowed);
assert.equal(data.html,html.value);
html.value='';html.edit();ctx.collectServiceHtml(data,htmlAllowed);
assert(!Object.hasOwn(data,'html'));
const record={url_id:1,page_url:ui['selected-url'].textContent,result:{service:'metadata',project_id:7}};
assert(ctx.matchesService(record,'metadata',7,1,record.page_url));
for(const wrong of [{page_url:'https://example.org/a'},{url_id:2},{url_id:[1]},{result:{service:'metadata',project_id:8}},{result:{service:'schema',project_id:7}}])
 assert(!ctx.matchesService({...record,...wrong},'metadata',7,1,record.page_url));
assert(ctx.matchesService({...record,url_id:null,page_url:null},'metadata',7,0,''));
console.log('PASS service HTML ownership and saved report project, service and page binding');
