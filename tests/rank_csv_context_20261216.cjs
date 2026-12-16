'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const js=fs.readFileSync(process.argv[2]||'public/assets/js/service-workbench.js','utf8');
const start=js.indexOf(' function parseCsv('),end=js.indexOf(' function collectProfileData(',start);
assert(start>0&&end>start);
const parse=vm.runInNewContext(js.slice(start,end)+"\ntext=>normalizeCsv('rank_tracking',parseCsv(text))");
const csv=(first,second,position=2)=>[
 'observed_at,keyword,location,source_label,url,position,title,snippet,features',
 '2026-10-26T08:00:00Z,'+first+',https://example.org/a,1,A,text,[]',
 '2026-10-26T08:00:00Z,'+second+',https://example.org/b,'+position+',B,text,[]'
].join('\n');
for(const [first,second] of [['parts|local,Kyiv,manual','parts,local|Kyiv,manual'],['parts,Kyiv|UA,manual','parts,Kyiv,UA|manual'],['деталі|авто,Київ,CSV','деталі,авто|Київ,CSV']]){
 assert.throws(()=>parse(csv(first,second)),/CSV_PERIOD/);
 const row=parse(csv(first,first));
 assert.equal(row.rows.length,2);
 assert.equal(row.keyword,first.split(',')[0]);
 assert.equal(row.location,first.split(',')[1]);
 assert.equal(row.source_label,first.split(',')[2]);
}
assert.throws(()=>parse(csv('parts,Kyiv,manual','parts,Kyiv,manual').replace('org/b','org/a')),/CSV_DUPLICATE/);
console.log('PASS 3 ambiguous contexts, 3 valid contexts, 1 duplicate');
const convert=vm.runInNewContext(js.slice(js.indexOf(' function attributedCountValue('),end)+"\n(service,text)=>normalizeCsv(service,parseCsv(text))");
for(const [service,header,row] of [
 ...['gsc','gsc_queries','cannibalization'].map(service=>[service,'date,query,url,clicks,impressions,position','2026-10-26,one|two,https://example.org/a,1,2,3']),
 ['ga4','date,url,channel,sessions,conversions,revenue_cents,currency','2026-10-26,https://example.org/a,social|ads,2,0,0,USD'],
 ['backlinks','source_url,target_url','https://example.org/a,https://example.org/b']
]){
 const csvText=header+'\n'+row;
 assert.equal(convert(service,csvText).rows.length,1);
 assert.throws(()=>convert(service,csvText+'\n'+row),/CSV_DUPLICATE/);
}
console.log('PASS 5 additional service inputs and 5 exact duplicate rejections');
