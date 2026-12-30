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
