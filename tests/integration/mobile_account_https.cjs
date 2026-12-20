const {webkit,devices}=require('playwright-core'),assert=require('node:assert/strict');
(async()=>{
 const browser=await webkit.launch();
 try{
  // A separate curl check pins the local test certificate. Block off-origin requests.
  const page=await browser.newPage({...devices['iPhone 15'],ignoreHTTPSErrors:true});
  const base='https://127.0.0.1:18443';
  await page.route('**/*',r=>new URL(r.request().url()).origin===base?r.continue():r.abort());
  await page.addInitScript({path:require.resolve('axe-core/axe.min.js')});
  let errors=0;
  for(const lang of ['en','ru','ua'])for(const route of ['login','register','forgot-password','resend-verification','verify-email','reset-password']){
   const res=await page.goto(base+'/aivisiory/'+route+'?lang='+lang);
   assert.equal(res.status(),200);
   assert.equal(res.headers()['x-powered-by'],undefined);
   assert.ok(res.headers()['content-security-policy'].includes("frame-ancestors 'none'"));
   assert.ok(!/PHP Warning|Fatal error|Stack trace:/.test(await page.locator('body').innerText()));
   for(const [key,val] of Object.entries({'cache-control':'no-store','referrer-policy':'no-referrer','x-frame-options':'DENY','x-content-type-options':'nosniff'}))assert.ok(res.headers()[key].includes(val));
   const cookie=(await page.context().cookies()).find(c=>c.name==='PHPSESSID');
   assert.ok(cookie.secure&&cookie.httpOnly&&cookie.sameSite==='Lax');
   const check=await page.evaluate(async()=>({lang:document.documentElement.lang,overflow:document.documentElement.scrollWidth>innerWidth+1,issues:(await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}})).violations.map(v=>v.id)}));
   console.log(lang,route,check);
   if(check.lang!==(lang==='ua'?'uk':lang)||check.overflow||check.issues.length)errors++;
  }
  assert.equal(errors,0);
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
