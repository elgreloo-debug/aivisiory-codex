'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const js=fs.readFileSync(process.argv[2]||'public/assets/js/service-workbench.js','utf8');
function section(a,b){const i=js.indexOf(a),j=js.indexOf(b,i+1);assert(i>=0&&j>i);return js.slice(i,j);}
const guards=section(' function preflightDeclineBranch',' function profileValue');
const handler=section(" by('service-data-file').addEventListener('change'",' const csvTemplates');
const context={page_url:'https://example.org/article',metric:'clicks',unit:'count',period:'day',complete:true,source:'USER_DECLARED',timezone:'Europe/Kyiv'};
let passed=0,failed=0;
async function check(name,mutate,expected,daily=true){
 const data={history:[{date:'2024-02-28',value:100},{date:'2024-02-29',value:0}]};
 if(daily)data.content_context={...context};
 mutate(data);
 const file=new File([JSON.stringify(data)],'input.json');
 let change,code;
 const fields={'service-html':{dataset:{}},'service-data-file':{files:[file],setCustomValidity(){},addEventListener(_,fn){change=fn;}},'service-data':{value:'previous draft'},'service-select':{value:'decline_detection'},'service-run':{}};
 const history={minItems:2,maxItems:365,items:{properties:{value:{type:daily?'integer':'number'}}}};
 const scope={URL,TextDecoder,by:id=>fields[id],profileSchema:()=>({properties:daily?{content_context:{},history}:{history}}),fileGeneration:0,fileLoading:false,busy:false,inputOrigin:null,normalizeProviderJson:(_,value)=>value,clearFieldError(){},syncProfileFields(){},syncQueryField(){},show(){},fail:c=>{code=c;},fieldErrorText:c=>c,errorMessage:c=>c};
 scope.c={project:7};vm.runInNewContext(guards+section(' function storeFile(',' function invalidateFileRead(')+handler,scope);await change();
 try{
  assert.equal(code,expected);assert.equal(fields['service-run'].disabled,false);
  if(expected){assert.equal(fields['service-data'].value,'previous draft');assert.equal(scope.inputOrigin,null);}
  else{assert.deepEqual(JSON.parse(fields['service-data'].value),data);assert.equal(scope.inputOrigin,'USER_IMPORTED');}
  passed++;
 }catch(e){failed++;console.error(name,e.message);}
}
(async()=>{
 for(const url of ['https://example.org/a%2Fb','HTTP://Example.org:8080/?q=a@b','https://example.org/'+'x'.repeat(2028)])await check('valid URL',d=>d.content_context.page_url=url);
 for(const url of ['https://example.org/#','https://example.org/%A','https://example.org/a b','https://user@example.org','https://@example.org','https:///example.org','ftp://example.org','https://example.org/'+'x'.repeat(2029),'https://example.org/\\a'])await check('invalid URL',d=>d.content_context.page_url=url,'INVALID_CONTENT_CONTEXT');
 for(const timezone of [null,123,' Europe/Kyiv ','UTC'])await check('source zone',d=>d._source_context={timezone},'INVALID_SOURCE_TIMEZONE');
 await check('matching zone',d=>d._source_context={timezone:'Europe/Kyiv'});
 for(const daily of [false,true]){
  for(const value of [-1,'0',null,true,9007199254740992])await check('bad metric',d=>d.history[1].value=value,'INVALID_HISTORY',daily);
  await check('extra key',d=>d.history[1].unused=true,'INVALID_HISTORY',daily);
  await check('no value',d=>delete d.history[1].value,'INVALID_HISTORY',daily);
  await check('zero',()=>{},undefined,daily);
  await check('fraction',d=>d.history[0].value=1.5,daily?'INVALID_HISTORY':undefined,daily);
  await check('date gap',d=>d.history[1].date='2024-03-01',daily?'INVALID_HISTORY':undefined,daily);
 }
 console.log({passed,failed});if(failed)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1;});
