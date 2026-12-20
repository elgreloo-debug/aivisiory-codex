/* Runs real dashboard client script against local fake transport/DOM. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const source=fs.readFileSync(process.argv[2]||path.join(__dirname,'../public/assets/js/google-dashboard.js'),'utf8');
const copy={en:{clicks:'Clicks',impressions:'Impressions',maximum:'Daily maximum',previous:'Previous period',date:'Date',sessions:'Sessions',active:'Active users (daily sum)',key:'Key events',empty:'There is no data for this period.',session:'Your session has ended. Sign in again.'},ru:{clicks:'Клики',impressions:'Показы',maximum:'Максимум за день',previous:'Предыдущий период',date:'Дата',sessions:'Сеансы',active:'Активные пользователи (сумма по дням)',key:'Ключевые события',empty:'Данных за этот период нет.',session:'Сеанс завершён. Войдите снова.'},uk:{clicks:'Кліки',impressions:'Покази',maximum:'Максимум за день',previous:'Попередній період',date:'Дата',sessions:'Сеанси',active:'Активні користувачі (сума за днями)',key:'Ключові події',empty:'Даних за цей період немає.',session:'Сеанс завершено. Увійдіть знову.'}};
function fixture(lang){const responses=[],live={},button={disabled:false,setAttribute(){}},out={setAttribute(){},nodes:[],html:'',replaceChildren(){this.nodes=[];this.html='';},append(n){this.nodes.push(n);},set innerHTML(v){this.html=v;this.nodes=[];},get innerHTML(){return this.html;}};const form={elements:{source:{value:'GSC'}},action:'/aivisiory/api/google/metrics',querySelector:()=>button,addEventListener(event,f){this[event]=f;}};
 const document={documentElement:{lang},querySelector:()=>form,getElementById:id=>id==='google-metrics-status'?live:out,createElement:()=>({textContent:''})};
 vm.runInNewContext(source,{document,AbortController,FormData:class{},fetch:async(url,init)=>{assert.equal(url,form.action);assert.equal(init.credentials,'same-origin');const response=responses.shift();assert.ok(response);return {ok:response.status<400,status:response.status,json:async()=>structuredClone(response.body)};},Object,Number,Math,Array,String,Error});
 return {responses,button,out,live,form,send:()=>form.submit({preventDefault(){}})};
}
(async()=>{for(const [lang,t] of [['en',copy.en],['ru',copy.ru],['uk',copy.uk],['ua',copy.uk],['en-US',copy.en]]){
 const f=fixture(lang),base={status:'VERIFIED',source:'GSC',start:'2026-11-01',end:'2026-11-28',fetched_at:'<img src=x onerror=bad>'};
 f.responses.push({status:200,body:{...base,rows:[{date:'2026-11-01',clicks:0,impressions:0,ctr:null,position:null}],previous:{start:'2026-10-04',end:'2026-10-31',summary:{clicks:0,impressions:0,ctr:null,position:null}}}});await f.send();
 assert.ok(f.out.html.includes(`<th scope="col">${t.clicks}</th>`));assert.ok(f.out.html.includes(`<th scope="col">${t.impressions}</th>`));assert.ok(f.out.html.includes(`<th scope="col">${t.date}</th>`));assert.ok(f.out.html.includes(`${t.maximum}: 0.`));assert.ok(f.out.html.includes(t.previous));assert.ok(f.out.html.includes('<td>—</td>'));assert.ok(f.out.html.includes('&lt;img'));assert.ok(!f.out.html.includes('<img src=x'));assert.ok(!f.out.html.includes('<span>impressions</span>'));
 const coverage=t===copy.uk?'Днів із даними':t===copy.ru?'Дней с данными':'Days with data';
 assert.ok(f.out.html.includes(coverage+': 1 / 28'));
 const observation={clicks:1,impressions:5,ctr:20,position:3};
 f.responses.push({status:200,body:{...base,rows:['2026-11-02','2026-11-27'].map(date=>({...observation,date})),
  previous:{start:'2026-10-04',end:'2026-10-31',row_count:28,summary:{clicks:40}}}});
 await f.send();
 assert.ok(f.out.html.includes(coverage+': 2 / 28'));
 assert.ok(f.out.html.includes(coverage+': 28 / 28'));
 assert.ok(f.out.html.includes('<circle cx="40"')&&f.out.html.includes('<circle cx="640"'));
 assert.ok(!f.out.html.includes('<polyline'));
 f.form.elements.source.value='GA4';f.responses.push({status:200,body:{...base,source:'GA4',summary:{sessions:137,active_users:116,key_events:42},rows:[{date:'2026-11-01',sessions:12,active_users:8,key_events:1.5}],previous:{start:'2026-10-04',end:'2026-10-31',summary:{sessions:5,active_users_daily_sum:4,key_events:1}}}});await f.send();assert.ok(f.out.html.includes(`<th scope="col">${t.sessions}</th>`));assert.ok(f.out.html.includes(t.active));assert.ok(f.out.html.includes(t.key));assert.ok(!f.out.html.includes('active_users_daily_sum'));
 assert.ok(f.out.html.includes('<strong>137</strong>'));assert.ok(f.out.html.includes('<strong>116</strong>'));
 f.form.elements.source.value='GSC';f.responses.push({status:200,body:{...base,rows:[]}});await f.send();assert.ok(f.live.textContent.includes(t.empty));
 f.responses.push({status:429,body:{error:"RAW_MACHINE_CODE"}});await f.send();assert.ok(f.live.textContent.includes(t===copy.ru?"лимит":t===copy.uk?"ліміт":"limit"));assert.equal(f.button.disabled,false);assert.equal(f.out.html,"");
 f.responses.push({status:401,body:{status:'ERROR',error:'RAW_MACHINE_CODE'}});await f.send();assert.equal(f.live.textContent,t.session);assert.equal(f.button.disabled,false);assert.equal(f.responses.length,0);
 }
 console.log('PASS 5/5 locale profiles: GSC zero/null, true chart maximum, localized previous metrics, GA4, empty, auth, escaping; DOM double only.');
})().catch(error=>{console.error(error);process.exitCode=1;});
