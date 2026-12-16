/* Real client script, DOM and transport doubles only. No live Google requests. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const source=fs.readFileSync(process.argv[2]||path.join(__dirname,'../public/assets/js/growth-opportunities.js'),'utf8');
class E {
 constructor(tag){this.tag=tag;this.nodes=[];this.events={};this.attributes={};this.text='';this.value='';}
 set textContent(value){this.text=String(value);this.nodes=[];}
 get textContent(){return this.text+this.nodes.map(n=>n.textContent).join(' ');}
 append(...items){this.nodes.push(...items);}
 replaceChildren(...items){this.text='';this.nodes=items;}
 all(tag){return this.nodes.flatMap(n=>[...(n.tag===tag?[n]:[]),...n.all(tag)]);}
 setAttribute(key,value){this.attributes[key]=String(value);}
 getAttribute(key){return this.attributes[key]??null;}
 addEventListener(type,fn){this.events[type]=fn;}
 fire(type){return this.events[type]({preventDefault(){}});}
}
const words={
 en:{page:'Page',type:'Search snippet review',rec:'Review title, description and search intent; verify impact using later GSC data.',plan:'Action plan · recommendations',title:'Review organic search snippet',step:'Review the queries and search intent in GSC',save:'Save task',saved:'Saved',empty:'No opportunities were found in this sample.',denied:'Access to this project is denied.'},
 ru:{page:'Страница',type:'Проверка поискового сниппета',rec:'Проверьте заголовок, описание и поисковое намерение; оцените эффект по последующим данным GSC.',plan:'План действий · рекомендации',title:'Проверить органический поисковый сниппет',step:'Проверьте запросы и поисковое намерение в GSC',save:'Сохранить задачу',saved:'Сохранено',empty:'По полученной выборке возможностей не найдено.',denied:'Доступ к этому проекту запрещён.'},
 uk:{page:'Сторінка',type:'Перевірка пошукового сніпета',rec:'Перевірте заголовок, опис і пошуковий намір; оцініть вплив за подальшими даними GSC.',plan:'План дій · рекомендації',title:'Перевірити органічний пошуковий сніпет',step:'Перевірте запити й пошуковий намір у GSC',save:'Зберегти завдання',saved:'Збережено',empty:'У отриманій вибірці можливостей не знайдено.',denied:'Доступ до цього проєкту заборонено.'}
};
function fixture(locale){
 const form=new E('form'),out=new E('div'),tracker=new E('form'),submit=new E('button'),project=new E('select'),trackerProject=new E('select'),days=new E('select'),queue=[],saves=[];
 form.action='/aivisiory/api/growth/opportunities';submit.disabled=false;project.value='5';days.value='28';form.querySelector=q=>({'button[type=submit]':submit,'[name=project_id]':project,'[name=days]':days})[q];tracker.querySelector=q=>q==='[name=project_id]'?trackerProject:null;
 const document={documentElement:{lang:locale},getElementById:id=>({'growth-form':form,'growth-results':out,'growth-actions-form':tracker})[id],createElement:tag=>new E(tag)};
 const window={AIVisioryGrowthSave:async(id,d)=>{saves.push([id,d,trackerProject.value]);}};
 vm.runInNewContext(source,{document,window,FormData:class{},fetch:async(url,init)=>{assert.equal(url,form.action);assert.equal(init.credentials,'same-origin');const p=queue.shift();assert.ok(p);return {ok:p.status<400,status:p.status,json:async()=>structuredClone(p.body)};},Number,String,Object,Array,JSON,Error});
 return{form,out,queue,saves,submit};
}
(async()=>{for(const [locale,expected] of [['en',words.en],['ru',words.ru],['uk',words.uk],['ua',words.uk],['en-US',words.en]]){
 const f=fixture(locale),id='0123456789abcdef0123';
 const body={status:'VERIFIED',start:'2026-11-01',end:'2026-11-28',sampled_pages:1,sample_limit:250,opportunities:[{url:'https://example.invalid/',type:'CTR_REVIEW',evidence:{impressions:200,clicks:2,ctr:.01,average_position:5},recommended_action:words.en.rec}],action_plan:[{id,url:'https://example.invalid/',title:words.en.title,steps:[words.en.step]}]};
 f.queue.push({status:200,body});await f.form.fire('submit');assert.equal(f.out.all('th')[0].textContent,expected.page);assert.ok(f.out.all('th').every(heading=>heading.getAttribute('scope')==='col'));assert.equal(f.out.all('td')[1].textContent,expected.type);assert.equal(f.out.all('td')[6].textContent,expected.rec);assert.ok(f.out.textContent.includes(expected.plan));assert.ok(f.out.textContent.includes(expected.title));assert.ok(f.out.textContent.includes(expected.step));
 const save=f.out.all('button')[0];assert.equal(save.textContent,expected.save);assert.equal(save.getAttribute('aria-label'),expected.save+' · '+body.action_plan[0].url);await save.fire('click');assert.equal(save.textContent,expected.saved);assert.equal(save.getAttribute('aria-label'),expected.saved+' · '+body.action_plan[0].url);assert.deepEqual(f.saves,[[id,'28','5']]);
 f.queue.push({status:200,body:{...body,opportunities:[],action_plan:[]}});await f.form.fire('submit');assert.ok(f.out.textContent.includes(expected.empty));
 f.queue.push({status:403,body:{status:'ERROR',error:'RAW_MACHINE_CODE'}});await f.form.fire('submit');assert.equal(f.out.textContent,expected.denied);assert.equal(f.submit.disabled,false);assert.equal(f.queue.length,0);
 }
 console.log('PASS 5/5 locale profiles: GSC sample, translated deterministic recommendation, save, empty, denied; DOM double only.');
})().catch(error=>{console.error(error);process.exitCode=1;});
