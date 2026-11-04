'use strict';
const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const source=fs.readFileSync('public/assets/js/service-workbench.js','utf8');
const renderer=source.split('\n').find(x=>x.includes('function renderComparison('));
const translator=source.split('\n').find(x=>x.includes('function comparisonReasonText('));
const expected=JSON.parse(fs.readFileSync('tests/fixtures/comparison_top_level_reasons.json','utf8'));
let checks=0;
for(const lang of ['en','ru','uk','ua']){
 const ctx={c:{lang},add(parent,tag,text,cls){const n={tag,text,cls,children:[]};parent.children.push(n);return n;}};
 vm.createContext(ctx);vm.runInContext(translator+'\n'+renderer,ctx);
 for(const [reason,message] of Object.entries(expected[lang==='ua'?'uk':lang])){
  const comparison={status:'INCOMPARABLE',reason,changes:[],not_measured:[]},original=JSON.stringify(comparison),root={children:[]};ctx.root=root;ctx.comparison=comparison;
  vm.runInContext('renderComparison(root,comparison)',ctx);
  assert.ok(root.children[0].children.some(n=>n.cls==='comparison-reason'&&n.text===message));assert.equal(JSON.stringify(comparison),original);checks++;
 }
 const root={children:[]};ctx.root=root;ctx.comparison={status:'INCOMPARABLE',reason:'UNKNOWN_REASON',not_measured:[{metric:'x',reason:'PERIOD_SCOPE_MISMATCH'}]};vm.runInContext('renderComparison(root,comparison)',ctx);assert.ok(root.children[0].children.some(n=>n.text==='UNKNOWN_REASON'));checks++;
 ctx.root={children:[]};ctx.comparison={status:'COMPARABLE',reason:null};vm.runInContext('renderComparison(root,comparison)',ctx);assert.ok(!ctx.root.children[0].children.some(n=>n.cls==='comparison-reason'));checks++;
}
console.log(`PASS ${checks} dynamic comparison reason/immutability checks`);
