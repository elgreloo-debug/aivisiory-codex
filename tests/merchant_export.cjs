'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const js=name=>fs.readFileSync(__dirname+'/../public/assets/js/'+name+'.js','utf8');
const google=js('google-reports'),work=js('service-workbench');
const start=google.indexOf("protectedExport(price,'M11"),end=google.indexOf('\n      });',start);
assert(start>0&&end>start);
const link='https://large.example/product?variant=Red&size=2';
const ctx={url:link,a:{link},cfg:{project:12},selected:'accounts/312',cell:{isConnected:true},price:{},targetId:'7',
 captured:new Date().toISOString().slice(0,19)+'Z',p:{offerId:'T1'},variant:'en:US',amount:'15.99',currency:'USD',
 crypto:require('node:crypto').webcrypto,TextEncoder,
 protectedExport:(parent,label,id,fn)=>{ctx.download=fn;},exportJson:(name,data)=>{ctx.data=data;},
 by:id=>id==='selected-url-id'?{value:ctx.targetId}:{textContent:ctx.url}};
vm.createContext(ctx);
vm.runInContext(google.slice(start,end)+'\n});',ctx);
vm.runInContext(work.slice(work.indexOf(' function selectedPageUrl()'),work.indexOf(' function servicePageKey()')),ctx);
vm.runInContext(work.slice(work.indexOf(' function storeFile('),work.indexOf(' function invalidateFileRead(')),ctx);
(async()=>{
 await ctx.download();
 const data=ctx.data;
 assert.equal(data.exports.M11.manifest.page_url,link);
 assert.equal(ctx.storeFile('schema',data,12).schema_review.feed_price,'15.99');
 const php=String.raw`require "src/ServiceWorkbench/Input.php";require "src/Seo/StoreReferences.php";
 $r=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
 echo json_encode(AIVisiory\Seo\StoreReferences::exports($r["exports"],$r,12,$argv[1]),JSON_THROW_ON_ERROR);`;
 const facts=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php,link],{cwd:__dirname+'/..',input:JSON.stringify(data)}));
 assert.equal(facts.M11.page_bound,1);
 assert.equal(facts.M11.provider_verified,false);
 assert.throws(()=>ctx.storeFile('schema',data,13),/STORE_FILE_CONTEXT/);
 ctx.url=link.toLowerCase();ctx.data=null;
 assert.throws(()=>ctx.storeFile('schema',data,12),/STORE_FILE_CONTEXT/);
 await ctx.download();assert.equal(ctx.data,null);
 ctx.url=link;const pending=ctx.download();ctx.cfg.project=13;await pending;assert.equal(ctx.data,null);
 console.log('PASS Merchant M11 JS export, PHP preflight, scoped import and stale selection');
})().catch(err=>{console.error(err);process.exitCode=1;});
