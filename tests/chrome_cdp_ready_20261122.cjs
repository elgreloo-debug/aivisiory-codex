'use strict';
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),http=require('node:http'),assert=require('node:assert/strict');
const {waitForChromePage}=require('./support/chrome_cdp_ready_20261122.cjs');
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-cdp-ready-'));let requests=0;
const server=http.createServer((req,res)=>{assert.equal(req.url,'/json/list');requests++;res.setHeader('Content-Type','application/json');if(requests===1){res.statusCode=503;res.end('{}');}else if(requests===2)res.end('[]');else res.end(JSON.stringify([{type:'page',webSocketDebuggerUrl:'ws://127.0.0.1:'+server.address().port+'/devtools/page/fixture'}]));});
(async()=>{try{
 await new Promise(r=>server.listen(0,'127.0.0.1',r));const port=server.address().port;
 // Publication is delayed, then HTTP503 and missing page must not complete startup.
 const timer=setTimeout(()=>fs.writeFileSync(path.join(temp,'DevToolsActivePort'),String(port)+'\n'),50);
 const page=await waitForChromePage(temp,{exitCode:null},3000);clearTimeout(timer);
 assert.equal(page,'ws://127.0.0.1:'+port+'/devtools/page/fixture');assert.equal(requests,3);
 await assert.rejects(waitForChromePage(temp,{exitCode:17},1000),/CHROME_EXITED_BEFORE_DEVTOOLS_READY/);
 fs.unlinkSync(path.join(temp,'DevToolsActivePort'));
 await assert.rejects(waitForChromePage(temp,{exitCode:null},100),/CHROME_DEVTOOLS_READY_TIMEOUT/);
 console.log(JSON.stringify({status:'PASS',scope:'real loopback HTTP readiness: delayed port file,503,missing page,ready target; exited child and finite timeout fail closed; no UI assertions retried'}));
}finally{await new Promise(r=>server.close(r));fs.rmSync(temp,{recursive:true,force:true});}})().catch(e=>{console.error(e);process.exitCode=1;});
