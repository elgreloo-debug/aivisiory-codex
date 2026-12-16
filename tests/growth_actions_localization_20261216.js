/* Execute the real client script in a minimal DOM double; no network/provider calls. */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const script = fs.readFileSync(process.argv[2] || path.join(__dirname,'../public/assets/js/growth-actions.js'),'utf8');
class Element {
  constructor(tag) { this.tagName=tag; this.nodes=[]; this.events={}; this.attributes={}; this._text=''; this.disabled=false; this.hidden=false; }
  set textContent(value) { this._text=String(value); this.nodes=[]; }
  get textContent() { return this._text+this.nodes.map(node=>node.textContent).join(' '); }
  append(...children) { for(const child of children){child.parent=this;this.nodes.push(child);} }
  prepend(...children) { for(const child of children)child.parent=this;this.nodes.unshift(...children); }
  replaceChildren(...children) { this.nodes=[];this._text='';this.append(...children); }
  replaceWith(node) { const nodes=this.parent.nodes;nodes[nodes.indexOf(this)]=node;node.parent=this.parent; }
  querySelector(tag) { return this.findAll(tag)[0]||null; }
  findAll(tag) { return this.nodes.flatMap(node=>[...(node.tagName===tag?[node]:[]),...node.findAll(tag)]); }
  get options() { return this.nodes.filter(node=>node.tagName==='option'); }
  get value() { return this._value??this.options[0]?._value??''; }
  set value(value) { this._value=value; }
  setAttribute(key,value) { this.attributes[key]=String(value); }
  getAttribute(key) { return this.attributes[key]??null; }
  focus() { this.owner.activeElement=this; }
  addEventListener(event,fn) { this.events[event]=fn; }
  fire(event) { return this.events[event]({preventDefault(){}}); }
}
class FakeFormData { constructor() { this.fields={}; } set(key,value){this.fields[key]=String(value);} }
const tick=()=>new Promise(resolve=>setImmediate(resolve));
const translations={
 en:{page:'Page',kind:'Search snippet review',state:'Suggested',change:'Change',next:'Planned',review:'Review GSC results',insufficient:'There is insufficient GSC data for one of the periods.',empty:'There are no saved recommendations yet.',session:'Your session has ended. Sign in again.',invalid:'Invalid recommendation selection.',generic:'Request failed. Try again.'},
 ru:{page:'Страница',kind:'Проверка поискового сниппета',state:'Предложена',change:'Изменить',next:'Запланирована',review:'Проверить результат GSC',insufficient:'Недостаточно данных GSC за один из периодов.',empty:'Сохранённых рекомендаций пока нет.',session:'Сеанс завершён. Войдите снова.',invalid:'Некорректный выбор рекомендации.',generic:'Не удалось выполнить запрос. Повторите попытку.'},
 uk:{page:'Сторінка',kind:'Перевірка пошукового сніпета',state:'Запропоновано',change:'Змінити',next:'Заплановано',review:'Перевірити результат GSC',insufficient:'Недостатньо даних GSC за один із періодів.',empty:'Збережених рекомендацій поки немає.',session:'Сеанс завершено. Увійдіть знову.',invalid:'Некоректний вибір рекомендації.',generic:'Не вдалося виконати запит. Спробуйте ще раз.'}
};
function fixture(lang) {
 const form=new Element('form'),out=new Element('div'),more=new Element('button'),calls=[],responses=[];
 form.action='/aivisiory/api/growth/actions';
 const window={}; const body=new Element('body'); const document={documentElement:{lang},body,activeElement:body,createElement:tag=>{const element=new Element(tag);element.owner=document;return element;},getElementById:id=>({'growth-actions-form':form,'growth-actions-results':out,'growth-actions-more':more}[id]||null)};
 const fetch=async(url,init)=>{calls.push({url,fields:{...init.body.fields},credentials:init.credentials});const next=responses.shift();assert.ok(next,'unexpected fetch');if(next instanceof Error)throw next;return {ok:next.status<400,status:next.status,json:async()=>structuredClone(next.body)};};
 vm.runInNewContext(script,{document,window,fetch,FormData:FakeFormData,prompt:()=> '2026-12-01',String,Number,JSON,Error,Object});
 return {form,out,more,calls,responses,window,document};
}
const item=(status='SUGGESTED')=>({id:1,url:'https://example.invalid/',kind:'CTR_REVIEW',status,updated_at:'2026-12-16'});
(async()=>{
 let profiles=0;
 for(const [locale,expected] of [['en',translations.en],['ru',translations.ru],['uk',translations.uk],['ua',translations.uk],['en-US',translations.en]]) {
  const f=fixture(locale);
  f.responses.push({status:200,body:{status:'OK',actions:[item()],next_before_id:null}});
  f.form.fire('submit');await tick();
  assert.equal(f.out.findAll('th')[0].textContent,expected.page);assert.ok(f.out.findAll('th').every(heading=>heading.getAttribute('scope')==='col'));
  assert.equal(f.out.findAll('td')[1].textContent,expected.kind);
  assert.equal(f.out.findAll('td')[2].textContent,expected.state);
  const select=f.out.findAll('select')[0];assert.equal(select.options[0].value,'PLANNED');assert.equal(select.options[0].textContent,expected.next);
  const change=f.out.findAll('button')[0];assert.equal(change.textContent,expected.change);assert.ok(select.getAttribute('aria-label').includes(item().url));assert.ok(change.getAttribute('aria-label').includes(item().url));change.focus();
  f.responses.push({status:200,body:{status:'OK',changed:true}});const pending=change.fire('click');assert.equal(select.disabled,true);select.value='DISMISSED';await pending;assert.equal(f.document.activeElement,f.out.findAll('select')[0]);
  assert.equal(f.calls[1].fields.expected,'SUGGESTED');assert.equal(f.calls[1].fields.next,'PLANNED');assert.equal(f.out.findAll('td')[2].textContent,expected.next);
  const nav=f.out.findAll('button')[0];nav.focus();f.responses.push({status:200,body:{status:'OK',changed:true}});const leaving=nav.fire('click');const other=f.document.createElement('button');other.focus();await leaving;assert.equal(f.document.activeElement,other);
  const conflict=f.out.findAll('button')[0];conflict.focus();f.responses.push({status:200,body:{status:'OK',changed:false}});const failed=conflict.fire('click');f.document.activeElement=f.document.body;await failed;assert.equal(f.document.activeElement,conflict);assert.equal(f.out.findAll('p')[0].getAttribute('role'),'alert');assert.equal(conflict.disabled,false);
  f.responses.push({status:200,body:{status:'OK',actions:[item('IMPLEMENTED')],next_before_id:null}});f.form.fire('submit');await tick();
  const review=f.out.findAll('button').find(button=>button.textContent===expected.review);assert.ok(review);assert.ok(review.getAttribute('aria-label').includes(item().url));
  f.responses.push({status:200,body:{status:'INSUFFICIENT_DATA'}});await review.fire('click');assert.ok(f.out.textContent.includes(expected.insufficient));assert.ok(f.out.findAll('button').includes(review));assert.equal(f.calls.at(-1).fields.days,'14');
  f.responses.push({status:200,body:{status:'OK',actions:[],next_before_id:null}});f.form.fire('submit');await tick();assert.ok(f.out.textContent.includes(expected.empty));
  f.responses.push({status:401,body:{status:'ERROR',error:'RAW_MACHINE_CODE'}});f.form.fire('submit');await tick();assert.equal(f.out.textContent,expected.session);assert.ok(!f.out.textContent.includes('RAW_MACHINE_CODE'));
  f.responses.push(new Error('English transport debug details'));f.form.fire('submit');await tick();assert.equal(f.out.textContent,expected.generic);
  await assert.rejects(f.window.AIVisioryGrowthSave('bad',7),error=>error.message===expected.invalid);assert.equal(f.responses.length,0);
  assert.ok(f.calls.every(call=>call.credentials==='same-origin'));profiles++;
 }
 console.log(`PASS ${profiles}/5 locale profiles: list/status/transition/focus/race/impact/empty/session/transport/invalid selection; DOM double only.`);
})().catch(error=>{console.error(error);process.exitCode=1;});
