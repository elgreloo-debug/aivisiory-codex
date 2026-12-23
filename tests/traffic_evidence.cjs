'use strict';
const assert=require('node:assert/strict');
const parse=require('../public/assets/js/traffic-evidence.js');
const host='one.test',page='https://one.test/item?x=21';
function task(path,result){
 return {status_code:20000,tasks_error:0,tasks:[{status_code:20000,path:['v3',...path.split('/')],result:[result]}]};
}
const kw=url=>({keyword_data:{keyword:'parts',keyword_info:{search_volume:200,cpc:1.1}},
 ranked_serp_element:{serp_item:{url,type:'organic',rank_group:3,etv:10}}});
const keywords=task('dataforseo_labs/google/ranked_keywords/live',{target:host,items:[
 kw(page),kw(page+'0'),kw('https://one.test.evil.test/path'),kw('https://blog.one.test/path')]});
assert.deepEqual(parse(keywords,host,page).rows,[['parts',page,3,200,10,1.1,'—']]);
assert.equal(parse(keywords,host,'').rows.length,2);
assert.throws(()=>parse(keywords,'two.test',''));
assert.throws(()=>parse({...keywords,tasks_error:1},host,page));
assert.throws(()=>parse({...keywords,tasks:[...keywords.tasks,...keywords.tasks]},host,page));
for(const name of ['referring_domains','summary']){
 const input=task('backlinks/'+name+'/live',{target:host,backlinks:11,items:[{domain:'ref.test',backlinks:11}]});
 assert.equal(parse(input,host,'').rows[0][1],11);
 assert.throws(()=>parse(input,host,page));
}
const ref=task('backlinks/backlinks/live',{target:host,items:[{url_from:'https://ref.test/article?private=1',url_to:page,rank:32}]});
assert.equal(parse(ref,host,page).rows[0][0],'https://ref.test/article');
const serp=task('serp/google/organic/live/advanced',{keyword:'test',items:[kw(page).ranked_serp_element.serp_item]});
assert.equal(parse(serp,host,page).rows[0][2],3);
for(const name of ['relevant_pages','domain_rank_overview']){
 const input=task('dataforseo_labs/google/'+name+'/live',{target:host,items:[{page_address:page,metrics:{organic:{count:3,etv:14.2}}}]});
 assert.equal(parse(input,host,'').rows[0][2],14.2);
 if(name==='domain_rank_overview')assert.throws(()=>parse(input,host,page));
 input.tasks[0].result[0].items[0].metrics.organic.etv=-1;
 assert.throws(()=>parse(input,host,''));
}
console.log('PASS seven DataForSEO JSON formats, exact scope, missing and invalid values');
