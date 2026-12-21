'use strict';
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
module.exports=async function merchantTest(p,first,second,project) {
 const pattern='https://merchantapi.googleapis.com/**';
 const calls=[];
 let denied=false;
 await p.route(pattern,async r=>{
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
   const product=(sku,link)=>({name:'accounts/7/products/en~US~'+sku,offerId:sku,feedLabel:'US',contentLanguage:'en',
    productAttributes:{title:'Sample '+sku,link,price:{amountMicros:'25990000',currencyCode:'USD'},availability:'IN_STOCK'},
    productStatus:{itemLevelIssues:[{code:'image',description:'<strong>unsafe</strong>'}]}});
   json=u.searchParams.has('pageToken')?{products:[product('B','https://one.test/other')]}:
    {products:[product('A','https://one.test/item?x=21'),product('C','https://two.test/other')],nextPageToken:'more'};
  }
  await r.fulfill({status:denied?403:200,json:denied?{}:json,headers:{'Access-Control-Allow-Origin':'*'}});
 });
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
 const [file]=await Promise.all([p.waitForEvent('download'),card.getByText('M11 · JSON').click()]);
 const raw=require('node:fs').readFileSync(await file.path(),'utf8');
 assert(!raw.includes('mock'));
 const data=JSON.parse(raw);
 assert.equal(data.feed_sku,'A');
 assert.equal(data.exports.M11.manifest.project,String(project));
 execFileSync('php',['-r',String.raw`
 require "src/ServiceWorkbench/Input.php";
 require "src/Seo/StoreReferences.php";
 $row=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
 $r=AIVisiory\Seo\StoreReferences::exports($row['exports'],$row,(int)$argv[1]);
 if ($r['M11']!==['reference_rows'=>1,'provider_verified'=>false])exit(1);
 `,String(project)],{input:raw});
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
};
