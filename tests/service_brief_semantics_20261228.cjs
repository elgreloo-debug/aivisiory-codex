'use strict';
// Execute production DOM helpers with a tiny isolated DOM. Not a browser/HTTP/PHP test.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const rootPath=path.join(__dirname,'..');
const read=p=>fs.readFileSync(path.join(rootPath,p),'utf8');
const registry=JSON.parse(read('config/service_page_copy.json'));
const source=read('public/assets/js/vision.js');
const begin=source.indexOf('function addReportBrief(');
const end=source.indexOf('function reviewServiceReport(');
assert(begin>=0&&end>begin);
const helpers=source.slice(begin,end);
class El{
 constructor(tag,cls='',text=''){this.tagName=tag.toUpperCase();this.className=cls;this.textContent=text;this.children=[];this.dataset={};this.attrs={};this.listeners={};this.id='';}
 append(...items){for(const el of items){el.parent=this;this.children.push(el);}}
 setAttribute(k,v){this.attrs[k]=String(v);}
 addEventListener(name,fn){this.listeners[name]=fn;}
 focus(){this.focused=true;}
 matches(s){return s.split(',').some(x=>x.toUpperCase()===this.tagName);}
 get previousElementSibling(){const i=this.parent?.children.indexOf(this);return i>0?this.parent.children[i-1]:null;}
 querySelectorAll(selector){
  const children=this.children;
  if(selector===':scope > p')return children.filter(x=>x.tagName==='P');
  if(selector===':scope > strong')return children.filter(x=>x.tagName==='STRONG');
  if(selector===':scope > p > strong')return children.filter(x=>x.tagName==='P').flatMap(x=>x.children.filter(y=>y.tagName==='STRONG'));
  if(selector===':scope > dl.metrics')return children.filter(x=>x.tagName==='DL'&&x.className==='metrics');
  const role=selector.match(/^:scope > \[data-brief-role="([a-z]+)"\]$/);
  if(role)return children.filter(x=>x.dataset.briefRole===role[1]);
  if(selector==='.report-brief')return children.filter(x=>x.className==='report-brief');
  if(selector==='a[href="#service-measures"]')return children.filter(x=>x.tagName==='A'&&x.href==='#service-measures');
  throw Error('Unexpected selector '+selector);
 }
 querySelector(s){return this.querySelectorAll(s)[0]||null;}
}
function context(lang){
 const node=(tag,cls='',text='')=>new El(tag,cls,text);
 const link=(label,href)=>{const a=node('a','',label);a.href=href;return a;};
 const values={node,link,t:(ru,uk,en)=>({ru,uk,en})[lang],q:(s,e)=>e.querySelector(s),all:(s,e)=>e.querySelectorAll(s)};
 return vm.runInNewContext(helpers+'\n;({addReportBrief,addServiceMeasuresJump})',values);
}
let cases=0;
for(const lang of ['en','ru','uk']){
 const labels={en:['Action','How to verify'],ru:['Что сделать','Как проверить'],uk:['Що зробити','Як перевірити']}[lang];
 const {addReportBrief,addServiceMeasuresJump}=context(lang);
 for(const [id,row] of Object.entries(registry)){
  const r=row[lang],root=new El('div'),title=new El('h3','',id),heading=new El('h5','','Metrics'),dl=new El('dl','metrics'),card=new El('section','service-next');
  dl.append(new El('div'));
  root.append(new El('p','','Status'),heading,dl,card);
  // SSR and JS now share explicit role markers; the order must not control task meaning.
  const action=new El('p','',r.input),problem=new El('strong','',r.about),verify=new El('p','',r.next);
  action.dataset.briefRole='action';problem.dataset.briefRole='problem';verify.dataset.briefRole='verification';
  card.append(problem,verify,action);
  addServiceMeasuresJump(root,card);addServiceMeasuresJump(root,card);
  assert.equal(dl.id,'service-measures');assert.equal(dl.tabIndex,-1);
  assert.equal(dl.attrs['aria-labelledby'],'service-measures-title');
  const jumps=card.querySelectorAll('a[href="#service-measures"]');
  assert.equal(jumps.length,1);jumps[0].listeners.click({});assert(dl.focused);
  addReportBrief(root,title,card);addReportBrief(root,title,card);
  const briefs=card.querySelectorAll('.report-brief');
  assert.equal(briefs.length,1);
  const field=briefs[0].children.find(x=>x.tagName==='TEXTAREA');
  assert(field.readOnly);
  const lines=field.value.split('\n');
  assert(lines.includes(r.about));
  assert(lines.includes(labels[0]+' — '+r.input),id+' '+lang+' action');
  assert(lines.includes(labels[1]+' — '+r.next),id+' '+lang+' verification');
  // Backward-compatible saved markup: problem wrapped in a paragraph.
  const oldCard=new El('section','service-next'),oldProblem=new El('p','',r.about);
  oldProblem.append(new El('strong','',r.about));
  oldCard.append(oldProblem,new El('p','',r.input),new El('p','',r.next));
  addReportBrief(root,title,oldCard);
  const oldLines=oldCard.querySelector('.report-brief').children.find(x=>x.tagName==='TEXTAREA').value.split('\n');
  assert(oldLines.includes(labels[0]+' — '+r.input));
  assert(oldLines.includes(labels[1]+' — '+r.next));
  cases++;
 }
 const empty=new El('div'),card=new El('section');empty.append(new El('dl','metrics'),card);
 addServiceMeasuresJump(empty,card);assert.equal(card.children.length,0);
}
assert.equal(cases,117);
console.log('PASS 117 localized report briefs (role order + historical markup), metric links, duplicate protection and empty metrics (isolated DOM)');
