'use strict';
const test=require('node:test'),assert=require('node:assert/strict'),vm=require('node:vm');
const js=require('node:fs').readFileSync(__dirname+'/../public/assets/js/service-workbench.js','utf8');
const part=(from,to)=>js.slice(js.indexOf(' function '+from+'('),js.indexOf(' function '+to+'('));
const read=vm.runInNewContext(part('historyDecimal','checkHistoryJson')+part('attributedCountValue','collectProfileData')+
 '\n(service,text)=>normalizeCsv(service,parseCsv(text,csvRowLimit(service)))');
const day='2026-12-01',at=day+'T12:30:00Z',url='https://one.test/';
const google={date:day,query:'шини',url,clicks:3,impressions:8,position:1.25};
const ga={date:day,url,channel:'Social',sessions:5,converted_sessions:2,conversions:1.25,revenue:'-10.20',currency:'USD'};
const keyword={keyword:'car parts',volume:123,difficulty:75,intent:'Commercial',target_url:url};
const rank={observed_at:at,keyword:'car',location:'Kyiv',source_label:'manual',url,position:5,title:'Car',snippet:'Parts',features:'[]'};
const click={query:'parts',clicks:2,impressions:5,position:1.2},period={start:day,end:day,url,keyword:'car'};
const history={date:day,value:0.5};
const impact={baseline_gsc_clicks:1,baseline_gsc_impressions:10,baseline_ga4_sessions:7,baseline_ga4_conversions:1,
 current_gsc_clicks:3,current_gsc_impressions:12,current_ga4_sessions:8,current_ga4_conversions:2};
const cases={
 gsc:[google,r=>r.rows[0].position,1.25],gsc_queries:[google,r=>r.rows[0].query,'шини'],
 cannibalization:[google,r=>r.rows[0].clicks,3],ga4:[ga,r=>r.rows[0].revenue_cents,-1020],
 rank_tracking:[rank,r=>r.rows[0].position,5],
 backlinks:[{source_url:url,target_url:url+'a',nofollow:'NO'},r=>r.rows[0].nofollow,false],
 ctr_opportunities:[click,r=>r.gsc_metrics[0].clicks,2],ranking_opportunities:[click,r=>r.gsc_metrics[0].position,1.2],
 pagespeed:[{observed_at:at,kind:'lab',lighthouse_performance:0.9},r=>r.lighthouse_performance,0.9],
 ai_mentions:[{provider:'manual',model:'sample',observed_at:at,prompt:'test',answer:'example'},r=>r.responses[0].answer,'example'],
 competitor_analysis:[period,r=>r.pages[0].keywords[0],'car'],content_gaps:[period,r=>r.pages[0].url,url],
 decline_detection:[history,r=>r.history[0].value,0.5],growth_opportunities:[history,r=>r.history[0].date,day],
 action_plan:[{code:'PAGE_TITLE',severity:'HIGH'},r=>r.findings[0].severity,'high'],
 keyword_research:[keyword,r=>r.rows[0].intent,'commercial'],post_fix_impact:[impact,r=>r.gsc.clicks,3]
};
const csv=(row,...rest)=>[Object.keys(row),Object.values(row),...rest.map(r=>Object.values(r))].map(r=>r.join(',')).join('\n');
for(const [service,[row,pick,expected]] of Object.entries(cases))
 test(service+' converts data',()=>assert.equal(pick(read(service,csv(row))),expected));
for(const [service,change] of [
 ['gsc',{clicks:9}],['gsc_queries',{position:0}],['cannibalization',{position:1001}],['gsc',{impressions:1e12+1}],
 ['ga4',{converted_sessions:6}],['ga4',{revenue:'10000000000.01'}],['rank_tracking',{position:1.25}],
 ['rank_tracking',{position:1001}],['keyword_research',{difficulty:101}],['keyword_research',{volume:1e12+1}],
 ['post_fix_impact',{baseline_gsc_clicks:11}],['post_fix_impact',{current_gsc_clicks:13}],
 ['ctr_opportunities',{clicks:6}],['ranking_opportunities',{position:0}]
])test(service+' rejects '+JSON.stringify(change),()=>assert.throws(()=>read(service,csv({...cases[service][0],...change})),/CSV_/));
test('keyword identity ignores case, whitespace and changes to volume',()=>{
 assert.throws(()=>read('keyword_research',csv(keyword,{...keyword,keyword:'CAR  PARTS',volume:2})),/CSV_DUPLICATE/);
});
test('GSC query identity ignores repeated spaces',()=>{
 assert.throws(()=>read('gsc',csv({...google,query:'car parts'},{...google,query:'CAR  PARTS'})),/CSV_DUPLICATE/);
});
test('blank lines before TSV header and CR records',()=>{
 assert.equal(read('action_plan','\r\ncode\tseverity\rPAGE_TITLE\tHIGH').findings[0].severity,'high');
});
test('keyword import enforces 300 row limit',()=>{
 const rows=Array.from({length:301},(_,i)=>({...keyword,keyword:'car '+i}));
 assert.equal(read('keyword_research',csv(...rows.slice(0,300))).rows.length,300);
 assert.throws(()=>read('keyword_research',csv(...rows)),/CSV_SIZE/);
});
const service='keyword_recommendations';
const branches=require('../config/service_p0_contracts_20261106.json').services[service].branches;
const observation={start:day,end:'2026-12-31',...keyword};
test('recommendations map period and observations to declared branch',()=>{
 const data=read(service,csv(observation,{...observation,keyword:'oil',volume:0}));
 const schema=branches.find(b=>b.properties.rows);
 assert.deepEqual(Object.keys(data).sort(),[...schema.required].sort());
 assert.equal(data.start,day);assert.equal(data.end,observation.end);
 assert.deepEqual(Object.keys(data.rows[0]).sort(),Object.keys(schema.properties.rows.items.properties).sort());
 assert.equal(data.rows[0].intent,'commercial');assert.equal(data.rows[1].volume,0);
});
test('unknown keyword metrics stay absent',()=>{
 const data=read(service,csv({start:day,end:day,keyword:'шини'}));
 assert.deepEqual({...data.rows[0]},{keyword:'шини'});
});
for(const [label,row,error] of [
 ['no period',keyword,/CSV_REQUIRED/],['invalid date',{...observation,end:'2026-02-29'},/CSV_DATE/],
 ['inverted range',{...observation,end:'2026-11-30'},/CSV_PERIOD/],
 ['mixed branches',{...observation,topic:'test'},/CSV_COLUMNS_UNKNOWN/],
 ['invalid difficulty',{...observation,difficulty:101},/CSV_VALUE/]
])test('recommendations reject '+label,()=>assert.throws(()=>read(service,csv(row)),error));
test('recommendations reject mixed periods',()=>assert.throws(()=>read(service,csv(observation,{...observation,start:'2026-12-02',keyword:'oil'})),/CSV_PERIOD/));
test('recommendations only expose CSV on the observations branch',()=>{
 const snippet=js.slice(js.indexOf(' const csvTemplates='),js.indexOf("csvTemplate.addEventListener('click'"));
 for(const branch of branches){
  const hint={},button={after:node=>assert.equal(node,hint)};
  const file={getAttribute:()=>null,removeAttribute(){}};
  const fields={'service-select':{value:service},'service-csv-template':button,'service-data-file':file};
  const columns=vm.runInNewContext(snippet+';syncCsvTemplate();csvTemplates.keyword_recommendations',
   {by:id=>fields[id],profileSchema:()=>branch,document:{createElement:()=>hint},c:{lang:'uk'},googleCsvServices:new Set()});
  assert.equal(hint.hidden,true);
  assert.equal(button.hidden,!branch.properties.rows);
  assert.deepEqual([...columns],Object.keys(observation));
 }
});
test('keyword branch switches cannot silently discard submitted observations or a topic',()=>{
 for(const branch of branches){
  const guard=vm.runInNewContext(part('preflightDeclineBranch','historyDecimal')+'\npreflightDeclineBranch',{profileSchema:()=>branch});
  const imported=read(service,csv(observation)),topic={url,topic:'oil'};
  guard(service,branch.properties.rows?imported:topic);
  assert.throws(()=>guard(service,branch.properties.rows?topic:imported),/INPUT_BRANCH_MISMATCH/);
  assert.throws(()=>guard(service,{...topic,...imported}),/INPUT_BRANCH_MISMATCH/);
 }
});

for(const service of ['gsc','gsc_queries','cannibalization']){
 test(service+' identifies country and device case variants without folding URL paths',()=>{
  const row={...google,device:'mobile',country:'ukr'};
  const upper={...row,device:'MOBILE',country:'UKR'};
  assert.throws(()=>read(service,csv(row,upper)),/CSV_DUPLICATE/);
  assert.throws(()=>read(service,csv({...row,country:''},{...upper,country:'ALL'})),/CSV_DUPLICATE/);
  for(const change of [{device:'desktop'},{country:'fra'},{url:url+'Product'}])
   assert.equal(read(service,csv(row,{...upper,...change})).rows.length,2);
 });
}

for(const service of ['gsc','gsc_queries','cannibalization']){
 test(service+' prevents overlapping totals without blocking distinct segments',()=>{
  const row={...google,device:'mobile',country:'ukr'};
  for(const change of [{device:'all'},{country:''},{device:'',country:'ALL'}]){
   const aggregate={...row,...change};
   assert.throws(()=>read(service,csv(aggregate,row)),/OVERLAPPING_GSC_ROWS_1_2/);
   assert.throws(()=>read(service,csv(row,aggregate)),/OVERLAPPING_GSC_ROWS_1_2/);
  }
  assert.throws(()=>read(service,csv({...row,device:''},{...row,country:''})),/OVERLAPPING_GSC_ROWS_1_2/);
  assert.equal(read(service,csv({...row,device:''},{...row,country:'pol'})).rows.length,2);
 });
}
const readInventory=vm.runInNewContext(part('historyDecimal','checkHistoryJson')+part('attributedCountValue','collectProfileData')+
 "\ntext=>normalizeCsv('technical_seo',parseCsv(text,csvRowLimit('technical_seo')))",{URL});
const inventoryHeader='url,observed_at,inventory_complete\n';
test('A14 preserves duplicates, row order and the exact URL supplied to PHP',()=>{
 const raw='HTTPS://ONE.TEST:443/a/../b#top';
 const source=inventoryHeader+raw+','+at+',TRUE\n"'+url+'one,two",,\n'+raw+',,';
 const result=readInventory(source).url_inventory;
 assert.equal(result.root,url);
 assert.equal(result.observed_at,at);
 assert.equal(result.inventory_complete,true);
 assert.deepEqual(Array.from(result.records,r=>r.url),[raw,url+'one,two',raw]);
 assert.equal(readInventory('URL;observed_at\n'+url+';'+at).url_inventory.inventory_complete,false);
});
test('A14 requires consistent addresses, timestamps and scope',()=>{
 const source=inventoryHeader+url+','+at+',false\n';
 for(const [row,why] of [
  ['https://another.test/,,','URL'],['http://one.test/,,','URL'],['https://one.test:8000/,,','URL'],
  ['https://user@one.test/,,','URL'],['not a URL,,','URL'],[url+',2026-12-02T12:30:00Z,','TIME'],
  [url+',,true','COMPLETE'],[url+',,partial','COMPLETE']])
  assert.throws(()=>readInventory(source+row),new RegExp('INVENTORY_CSV_'+why));
 for(const wrong of ['','2026-02-30T00:00:00Z','2026-12-01'])assert.throws(()=>readInventory(inventoryHeader+url+','+wrong+','),/INVENTORY_CSV_TIME/);
 assert.throws(()=>readInventory('URL,url,observed_at\n'+url+','+url+','+at),/CSV_HEADER/);
 assert.throws(()=>readInventory('url,observed_at,unexpected\n'+url+','+at+',x'),/CSV_HEADER/);
});
test('A14 import accepts 5000 rows, rejects 5001 and isolates the inventory form',()=>{
 const source=inventoryHeader+url+','+at+',false\n'+(url+',,\n').repeat(4999);
 const data=readInventory(source);
 assert.equal(data.url_inventory.records.length,5000);
 assert.throws(()=>readInventory(source+url+',,'),/CSV_SIZE/);
 for(const key of ['html','url_inventory','site_graph']){
  const guard=vm.runInNewContext(part('preflightDeclineBranch','historyDecimal')+'\npreflightDeclineBranch',
    {profileSchema:()=>({properties:{[key]:{}}})});
  if(key==='url_inventory')guard('technical_seo',data);
  else assert.throws(()=>guard('technical_seo',data),/INPUT_BRANCH_MISMATCH/);
 }
});
