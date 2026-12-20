(()=>{'use strict';const form=document.querySelector('form[action="/aivisiory/api/google/metrics"]'),out=document.getElementById('google-analytics-result');if(!form||!out)return;const language=document.documentElement.lang.toLowerCase().split('-')[0],lang=language==='ua'?'uk':language;
const copy={
 en:{numberLocale:'en-US',loading:'Loading Google data…',unavailable:'Data is unavailable. Check the Google connection and try again.',session:'Your session has ended. Sign in again.',denied:'Access to this project is denied.',daily:'by day',maximum:'Daily maximum',tableNote:'See the table for details.',empty:'Google returned 0 rows for the period',noData:'There is no data for this period.',clicks:'Clicks',impressions:'Impressions',ctr:'CTR, %',position:'Average position',sessions:'Sessions',activeUsers:'Active users',activeDaily:'Active users (daily sum)',keyEvents:'Key events',previous:'Previous period',priorNote:'Comparison supplied by the Google API. Data may be revised.',date:'Date',updated:'Updated',source:'Source: Google API',unknown:'Unknown metric',note:'Google may omit days with no data. GA4: the sum of daily active users is not the number of unique users for the whole period. The current-period summary does not aggregate average GSC position.'},
 ru:{numberLocale:'ru-RU',loading:'Загрузка данных из Google…',unavailable:'Данные недоступны. Проверьте подключение Google и повторите попытку.',session:'Сеанс завершён. Войдите снова.',denied:'Доступ к этому проекту запрещён.',daily:'по дням',maximum:'Максимум за день',tableNote:'Подробные значения приведены в таблице.',empty:'Google вернул 0 строк за период',noData:'Данных за этот период нет.',clicks:'Клики',impressions:'Показы',ctr:'CTR, %',position:'Средняя позиция',sessions:'Сеансы',activeUsers:'Активные пользователи',activeDaily:'Активные пользователи (сумма по дням)',keyEvents:'Ключевые события',previous:'Предыдущий период',priorNote:'Сравнение предоставлено Google API. Данные могут уточняться.',date:'Дата',updated:'Обновлено',source:'Источник: Google API',unknown:'Неизвестная метрика',note:'Отсутствующие дни Google может не возвращать. GA4: сумма ежедневных активных пользователей не равна уникальным пользователям за весь период. Средняя позиция GSC не агрегируется в сводке текущего периода.'},
 uk:{numberLocale:'uk-UA',loading:'Завантаження даних із Google…',unavailable:'Дані недоступні. Перевірте підключення Google та спробуйте ще раз.',session:'Сеанс завершено. Увійдіть знову.',denied:'Доступ до цього проєкту заборонено.',daily:'за днями',maximum:'Максимум за день',tableNote:'Детальні значення наведено в таблиці.',empty:'Google повернув 0 рядків за період',noData:'Даних за цей період немає.',clicks:'Кліки',impressions:'Покази',ctr:'CTR, %',position:'Середня позиція',sessions:'Сеанси',activeUsers:'Активні користувачі',activeDaily:'Активні користувачі (сума за днями)',keyEvents:'Ключові події',previous:'Попередній період',priorNote:'Порівняння надано Google API. Дані можуть уточнюватися.',date:'Дата',updated:'Оновлено',source:'Джерело: Google API',unknown:'Невідома метрика',note:'Google може не повертати дні без даних. GA4: сума щоденних активних користувачів не дорівнює кількості унікальних користувачів за весь період. Середня позиція GSC не агрегується у зведенні поточного періоду.'}
};
const t=Object.hasOwn(copy,lang)?copy[lang]:copy.en,metricLabels={clicks:t.clicks,impressions:t.impressions,ctr:t.ctr,position:t.position,sessions:t.sessions,active_users:t.activeUsers,active_users_daily_sum:t.activeDaily,key_events:t.keyEvents};
const ui={
 en:{quota:'Google request limit reached. Try again later.',coverage:'Days with data',change:'Selection changed. Request metrics again.',ready:'Metrics loaded',table:'Daily metrics',invalid:'Check the selected project, source and period.',retry:'Unable to load data. Try again later.'},
 ru:{quota:'Достигнут лимит запросов Google. Повторите позже.',coverage:'Дней с данными',change:'Параметры изменились. Запросите показатели заново.',ready:'Показатели загружены',table:'Показатели по дням',invalid:'Проверьте проект, источник и период.',retry:'Не удалось загрузить данные. Повторите попытку позже.'},
 uk:{quota:'Досягнуто ліміту запитів Google. Спробуйте пізніше.',coverage:'Днів із даними',change:'Параметри змінилися. Запитайте показники знову.',ready:'Показники завантажено',table:'Показники за днями',invalid:'Перевірте проєкт, джерело й період.',retry:'Не вдалося завантажити дані. Повторіть спробу пізніше.'}
};
const labels=Object.hasOwn(ui,lang)?ui[lang]:ui.en;
const live=document.getElementById('google-metrics-status');
const button=form.querySelector('button[type="submit"]');
let revision=0, pending=null;
function announce(text){live.textContent=text;}
function busy(state){
 out.setAttribute('aria-busy',String(state));
 button.setAttribute("aria-disabled",String(button.disabled||state));
}
form.addEventListener('change',()=>{
 ++revision;
 pending?.abort();
 pending=null;
 out.replaceChildren();
 busy(false);
 announce(labels.change);
});
const responseError=response=>Object.assign(new Error(t.unavailable),{displayMessage:response.status===429?labels.quota:response.status===401?t.session:response.status===403?t.denied:response.status===400?labels.invalid:response.status===409?t.unavailable:labels.retry});
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));const num=(v,d=0)=>(v===null||v===undefined||v===''||!Number.isFinite(Number(v))?'—':Number(v).toLocaleString(t.numberLocale,{maximumFractionDigits:d}));
// ISO dates are UTC calendar days. Missing dates are neither zeroes nor observations.
const day=date=>Date.parse(date)/86400000;
const span=period=>day(period.end)-day(period.start)+1;
function coverage(period,count){
 const days=span(period);
 if(!Number.isInteger(count)||!Number.isInteger(days)||days<1)return '';
 return `<p class="analytics-coverage">${esc(labels.coverage)}: ${count} / ${days}</p>`;
}
function chart(period,key,label){
 const {rows}=period;
 const values=rows.map(r=>Number(r[key]||0));
 const observedMax=Math.max(...values,0),max=Math.max(observedMax,1);
 const w=680,h=170,p=16,days=span(period),first=day(period.start);
 const segments=[];
 let last=null;
 rows.forEach((row,i)=>{
  const date=day(row.date);
  if(last===null||date!==last+1)segments.push([]);
  const x=days===1?w/2:p+(date-first)*(w-2*p)/(days-1);
  const y=h-p-values[i]/max*(h-2*p);
  segments[segments.length-1].push([x,y]);
  last=date;
 });
 const plot=segments.map(points=>points.length===1
  ?`<circle cx="${points[0][0]}" cy="${points[0][1]}" r="5" fill="#00699B"/>`
  :`<polyline points="${points.join(' ')}" fill="none" stroke="#00699B" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>`).join('');
 return `<section class="metric-chart"><h3>${esc(label)}</h3><svg viewBox="0 0 ${w} ${h}" role="img" aria-label="${esc(label)} ${esc(t.daily)}">${plot}</svg><small>${esc(t.maximum)}: ${num(observedMax,2)}. ${esc(t.tableNote)}</small></section>`;
}
form.addEventListener('submit',async e=>{
 e.preventDefault();
 if(pending||button.disabled)return;
 const token=++revision;
 pending=new AbortController();
 out.replaceChildren();
 announce(t.loading);
 busy(true);
 try{const response=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{Accept:'application/json'},redirect:'error',signal:pending.signal});
 if(token!==revision)return;
 if(!response.ok)throw responseError(response);
 const data=await response.json();
 if(token!==revision)return;
 if(data.status!=='VERIFIED'||!Array.isArray(data.rows)||data.source!==form.elements.source.value)throw responseError(response);
 const rows=data.rows;if(!rows.length){announce(`${t.empty} ${data.start} — ${data.end}. ${t.noData}`);return;}const gsc=data.source==='GSC';const fields=gsc?[['clicks',t.clicks],['impressions',t.impressions],['ctr',t.ctr],['position',t.position]]:[['sessions',t.sessions],['active_users',t.activeUsers],['key_events',t.keyEvents]];const total=(key)=>rows.reduce((sum,r)=>sum+Number(r[key]||0),0);const summary=gsc?[[t.clicks,num(total('clicks'))],[t.impressions,num(total('impressions'))],['CTR',total('impressions')?num(total('clicks')/total('impressions')*100,2)+' %':'—']]:[[t.sessions,num(data.summary?.sessions)],[t.activeUsers,num(data.summary?.active_users)],[t.keyEvents,num(data.summary?.key_events,2)]];const prev=data.previous;const comparison=prev?.row_count===0?`<section class="analytics-comparison"><h3>${esc(t.previous)}: ${esc(prev.start)} — ${esc(prev.end)}</h3>${coverage(prev,prev.row_count)}<p>${esc(t.noData)}</p></section>`:prev?`<section class="analytics-comparison"><h3>${esc(t.previous)}: ${esc(prev.start)} — ${esc(prev.end)}</h3>${coverage(prev,prev.row_count)}<div class="analytics-summary">${Object.entries(prev.summary||{}).map(([k,v])=>`<div class="metric"><span>${esc(Object.hasOwn(metricLabels,k)?metricLabels[k]:t.unknown)}</span><strong>${v===null?'—':num(v,2)}</strong></div>`).join('')}</div><p>${esc(t.priorNote)}</p></section>`:'';const table=`<div class="table-scroll"><table><caption>${esc(labels.table)} · ${esc(data.source)} · ${esc(data.start)} — ${esc(data.end)}</caption><thead><tr><th scope="col">${esc(t.date)}</th>${fields.map(f=>`<th scope="col">${esc(f[1])}</th>`).join('')}</tr></thead><tbody>${rows.map(r=>`<tr><th scope="row">${esc(r.date)}</th>${fields.map(([k])=>`<td>${num(r[k],['ctr','position','key_events'].includes(k)?2:0)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;out.innerHTML=`<p><strong>${esc(data.source)}</strong> · ${esc(data.start)} — ${esc(data.end)} · ${esc(t.updated)} ${esc(data.fetched_at)} · ${esc(t.source)}</p>${coverage(data,rows.length)}<div class="analytics-summary">${summary.map(([k,v])=>`<div class="metric"><span>${esc(k)}</span><strong>${esc(v)}</strong></div>`).join('')}</div>${comparison}${chart(data,gsc?'clicks':'sessions',gsc?t.clicks:t.sessions)}${table}<p class="analytics-note">${esc(t.note)}</p>`;
 announce(`${labels.ready}: ${data.source}, ${data.start} — ${data.end}.`);
 }catch(err){
  if(token===revision)announce(err.displayMessage||labels.retry);
 }finally{
  if(token===revision){pending=null;busy(false);}
 }
});
})();