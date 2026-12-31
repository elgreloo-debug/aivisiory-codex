'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const root=path.resolve(__dirname,'..');
const copy=JSON.parse(fs.readFileSync(path.join(root,'config/service_page_copy.json'),'utf8'));
const catalog=JSON.parse(fs.readFileSync(path.join(root,'config/services.json'),'utf8')).flatMap(x=>[x,...(x.features||[])]);
const code=fs.readFileSync(path.join(root,'public/assets/js/service-workbench.js'),'utf8');
const begin=code.indexOf(' function pageCopy('),end=code.indexOf(' const analysisLimits=',begin);
assert(begin>=0&&end>begin);
class Element{
 constructor(tag,text='',cls=''){this.tag=tag;this.textContent=text;this.className=cls;this.children=[];this.href='';}
 append(...nodes){this.children.push(...nodes);}
 replaceChildren(){this.children=[];}
 all(){return [this,...this.children.flatMap(n=>n instanceof Element?n.all():[])];}
}
const add=(p,tag,text,cls='')=>{const n=new Element(tag,String(text),cls);p.append(n);return n;};
let tests=0;
for(const lang of ['en','ru','uk']){
 const labels={about:'ABOUT',input:'INPUT',sources:'SOURCES',local:'LOCAL',external:'EXTERNAL',google:'GOOGLE',google_note:'GOOGLE_NOTE',provider_note:'PROVIDER_NOTE',php_mail:'PHP mail()',conclusion:'CONCLUSION',needs:'NEEDS',partial:'COUNT %d',next:'NEXT',related:'RELATED'};
 const c={lang,project:7,service_page_labels:labels,service_page_copy:Object.fromEntries(Object.entries(copy).map(([id,x])=>[id,{...x[lang],sources:x.sources,related:x.related}]))};
 const selected={value:''},intro=new Element('section');
 const env={c,by:id=>id==='service-intro'?intro:id==='service-select'?selected:null,add,serviceTitle:id=>catalog.find(x=>x.id===id)['title_'+lang],document:{createTextNode:s=>String(s)},URLSearchParams,Number};
 vm.createContext(env);
 vm.runInContext(code.slice(begin,end)+'\nthis.renderIntro=renderServiceIntro;this.renderRelated=renderRelated;this.renderConclusion=renderConclusion;this.localize=localizedResult;',env);
 for(const id of Object.keys(copy)){
  selected.value=id;env.renderIntro();
  assert(intro.all().some(n=>n.textContent===copy[id][lang].about));
  const hints=intro.all().filter(n=>n.className==='av-help-note');
  assert.equal(hints.length,1);
  assert(hints[0].open && hints[0].all().some(n=>n.textContent===copy[id][lang].purpose));
  assert(intro.all().some(n=>n.textContent===copy[id][lang].input));
  const google=intro.all().find(n=>n.textContent==='GOOGLE');
  assert.equal(Boolean(google),copy[id].sources.some(x=>['gsc','ga4'].includes(x)));
  if(google){const u=new URL(google.href,'https://example.org');assert.equal(u.searchParams.get('project_id'),'7');assert.equal(u.searchParams.get('lang'),lang);}
  const section=new Element('section');env.renderRelated(section,{service:id},{url_id:11});
  const links=section.all().filter(n=>n.tag==='a');
  assert.equal(links.length,copy[id].related.length);
  for(const [i,link] of links.entries()){const u=new URL(link.href,'https://example.org');assert.equal(u.searchParams.get('focus_service'),copy[id].related[i]);assert.equal(u.searchParams.get('url_id'),'11');assert.equal(u.searchParams.get('lang'),lang);}
  env.renderConclusion(section,{status:'NEEDS_DATA',recommendations:[]});assert(section.all().some(n=>n.textContent==='NEEDS'));
  env.renderConclusion(section,{status:'PARTIAL',recommendations:[{},{}]});assert(section.all().some(n=>n.textContent==='COUNT 2'));
  tests++;
 }
 const saved={result:{recommendations:[{problem:'original',evidence:{code:'X'}}],limits:['original']},presentation:{recommendations:{0:{problem:'localized'}},limits:{0:'localized'}}};
 const localized=env.localize(saved);assert.equal(localized.recommendations[0].problem,'localized');assert.equal(localized.limits[0],'localized');assert.equal(saved.result.recommendations[0].problem,'original');assert.equal(saved.result.limits[0],'original');assert.equal(localized.recommendations[0].evidence.code,'X');
}
assert.equal(tests,117);
console.log('PASS '+tests+' service/locale client brief, connection link, related scope and conclusion cases (isolated DOM helpers)');
