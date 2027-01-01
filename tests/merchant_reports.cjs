'use strict';
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
module.exports=async function merchantTest(p,first,second,project) {
 const pattern='https://merchantapi.googleapis.com/**';
 const calls=[];
 let denied=false;
 const respond=async r=>{
  const request=r.request(),u=new URL(request.url());
  assert.equal(request.method(),'GET');
  assert.equal(request.headers().authorization,'Bearer mock');
  calls.push(u.pathname);
  let json;
  if(u.pathname==='/accounts/v1/accounts'){
   json=u.searchParams.get('pageToken')==='two'?
    {accounts:[{name:'accounts/7',accountName:'One',homePageUri:'https://one.test/'}]}:
    {accounts:[{name:'accounts/8',homePageUri:'https://one.test.evil.test/'}],nextPageToken:'two'};
  }else{
   assert.equal(u.pathname,'/products/v1/accounts/7/products');
   assert.match(u.searchParams.get('fields'),/structuredDescription.*gtins/);
   const product=(sku,link)=>({name:'accounts/7/products/en~US~'+sku,offerId:sku,feedLabel:'US',contentLanguage:'en',
    productAttributes:{title:'Sample '+sku,structuredDescription:{content:'<strong>sample</strong>'},brand:'Demo',mpn:'MPN-A',link,price:{amountMicros:'25990000',currencyCode:'USD'},availability:'IN_STOCK'},
    productStatus:{itemLevelIssues:[{code:'image',severity:'DISAPPROVED',description:'<strong>unsafe</strong>'}]}});
   json=u.searchParams.has('pageToken')?{products:[product('B','https://one.test/other')]}:
    {products:[product('A','https://one.test/item?x=21'),product('C','https://two.test/other')],nextPageToken:'more'};
  }
  await r.fulfill({status:denied?403:200,json:denied?{}:json,headers:{'Access-Control-Allow-Origin':'*'}});
 };
 await p.route(pattern,respond);
 const card=p.locator('#merchant'),select=card.locator('select');
 await p.goto(first.split('project_id=')[0]+'google=1');
 await card.locator('button').first().click();
 await select.selectOption('accounts/7');
 assert.equal(await p.inputValue('#domain'),'one.test');
 assert.equal(calls.length,2);
 calls.length=0;
 await p.goto(first+'&google=1');
 await p.evaluate(()=>window.refuse=true);
 await card.locator('button').first().click();
 assert.equal(calls.length,0);
 assert(await select.isHidden());
 await p.evaluate(()=>window.refuse=false);
 await card.locator('button').first().click();
 await select.waitFor();
 assert.deepEqual(await p.evaluate(()=>[last.scope,last.prompt,last.include_granted_scopes]),
  ['https://www.googleapis.com/auth/content','select_account consent',false]);
 assert(await select.locator('[value="accounts/8"]').evaluate(o=>o.disabled));
 assert.equal(calls.length,2);
 await select.selectOption('accounts/7');
 await card.locator('tbody tr').nth(1).waitFor();
 assert.equal(await card.locator('tbody tr').count(),2);
 assert.equal(await card.locator('td strong').count(),0);
 assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 await card.getByText('Sample A',{exact:true}).click();
 await card.getByText('M11 · JSON').waitFor();
 assert.equal(await card.locator('tbody tr').count(),1);
 assert.match(await card.innerText(),/25\.99 USD/);
 await card.locator('details summary').click();
 assert.match(await card.innerText(),/P0/);
 assert.equal(await card.locator('strong').count(),0);
 const [brief]=await Promise.all([p.waitForEvent('download'),card.getByText('SEO + GEO · JSON').click()]);
 const content=require('node:fs').readFileSync(await brief.path(),'utf8');
 assert(!content.includes('mock')&&!content.includes('two.test'));
 const product=JSON.parse(content);
 assert.equal(product.url,'https://one.test/item?x=21');
 assert.equal(product.offerId,'A');
 assert.equal(product.gsc,null);
 assert.equal(product.ga4,null);
 assert.deepEqual(product.actions.map(a=>a.priority),['P0','P1']);
 const [file]=await Promise.all([p.waitForEvent('download'),card.getByText('M11 · JSON').click()]);
 const raw=require('node:fs').readFileSync(await file.path(),'utf8');
 assert(!raw.includes('mock'));
 const data=JSON.parse(raw);
 assert.equal(data.feed_sku,'A');
 assert.equal(data.exports.M11.manifest.project,String(project));
 assert.equal(data.exports.M11.manifest.page_url,product.url);
 assert.equal(data.exports.M11.manifest.source,'accounts:7');
 execFileSync('php',['-r',String.raw`
 require "src/ServiceWorkbench/Input.php";
 require "src/Seo/StoreReferences.php";
 $row=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
 $project=(int)$argv[1];
 $url=$argv[2];
 $r=AIVisiory\Seo\StoreReferences::exports($row['exports'],$row,$project,$url);
 if ($r['M11']!==['reference_rows'=>1,'provider_verified'=>false,
     'reference_at'=>$row['exports']['M11']['manifest']['captured_at'],'page_bound'=>1])exit(1);
 foreach ([[$project,null],[$project,'https://one.test/item?x=22'],[$project+1,$url]] as [$scope,$page]) {
     try { AIVisiory\Seo\StoreReferences::exports($row['exports'],$row,$scope,$page); }
     catch (InvalidArgumentException $e) {
         if ($e->getMessage()==='INVALID_SERVICE_INPUT') continue;
         throw $e;
     }
     exit(1);
 }
 `,String(project),product.url],{input:raw});
 denied=true;
 await card.locator('button').filter({hasText:/Refresh products|Обновить товары/}).click();
 await select.waitFor({state:'hidden'});
 assert.equal(await card.locator('tbody tr').count(),0);
 await p.goto(second+'&google=1');
 assert(!(await card.innerText()).includes('accounts/7'));
 await p.goto(first+'&google=1');
 await card.getByText(/accounts\/7/).waitFor();
 await card.locator('button').filter({hasText:/Disconnect|Отключить/}).click();
 await card.getByText(/accounts\/7/).waitFor({state:'hidden'});
 await p.unroute(pattern);
 console.log('PASS Merchant consent, paginated shops and products, exact URL, M11 PHP, 403, isolation, disconnect');
 return async()=>{
  denied=false;
  await p.route(pattern,respond);
  await card.locator('button').first().click();
  await select.selectOption('accounts/7');
  await card.locator('details summary').click();
  const [combined]=await Promise.all([p.waitForEvent('download'),card.getByText('SEO + GEO · JSON').click()]);
  const data=JSON.parse(require('node:fs').readFileSync(await combined.path(),'utf8'));
  assert.equal(data.url,'https://one.test/item?x=21');
  assert.equal(data.ga4.url,data.url);
  assert.equal(data.gsc.url,data.url);
  assert.equal(data.ga4.metrics.sessions,51);
  assert.equal(data.gsc.metrics.clicks,17);
  assert.equal(data.gsc.metrics.impressions,42);
  await card.locator('button').filter({hasText:/Disconnect|Отключить/}).click();
  await card.getByText(/accounts\/7/).waitFor({state:'hidden'});
  await p.unroute(pattern);
  console.log('PASS Merchant page brief with GSC and GA4 for the same URL');
 };
};
