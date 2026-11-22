'use strict';
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),http=require('node:http'),assert=require('node:assert/strict');
const {waitForChromePage}=require('./support/chrome_cdp_ready_20261122.cjs');
const {PassThrough}=require('node:stream');
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-cdp-ready-'));let requests=0,foreign=false;
const server=http.createServer((req,res)=>{assert.equal(req.url,'/json/list');requests++;res.setHeader('Content-Type','application/json');if(foreign){res.end(JSON.stringify([{type:'page',webSocketDebuggerUrl:'ws://example.invalid/devtools/page/fixture'}]));}else if(requests===1){res.statusCode=503;res.end('{}');}else if(requests===2)res.end('[]');else res.end(JSON.stringify([{type:'page',webSocketDebuggerUrl:'ws://127.0.0.1:'+server.address().port+'/devtools/page/fixture'}]));});
(async()=>{try{
 await new Promise(r=>server.listen(0,'127.0.0.1',r));const port=server.address().port;
 // Publication is delayed, then HTTP503 and missing page must not complete startup.
 const timer=setTimeout(()=>fs.writeFileSync(path.join(temp,'DevToolsActivePort'),String(port)+'\n'),50);
 const page=await waitForChromePage(temp,{exitCode:null},3000);clearTimeout(timer);
 assert.equal(page,'ws://127.0.0.1:'+port+'/devtools/page/fixture');assert.equal(requests,3);
 await assert.rejects(waitForChromePage(temp,{exitCode:17},1000),/CHROME_EXITED_BEFORE_DEVTOOLS_READY/);
 foreign=true;
 await assert.rejects(waitForChromePage(temp,{exitCode:null},1000),e=>e.message.includes('CHROME_DEVTOOLS_READY_TIMEOUT')&&e.message.includes('"stage":"page-target"')&&e.message.includes('"httpStatus":200')&&e.message.includes('"wsHost":"example.invalid"'));
 fs.unlinkSync(path.join(temp,'DevToolsActivePort'));
 const stderr=new PassThrough();setTimeout(()=>stderr.write('bounded startup probe ws://127.0.0.1:1234/private-endpoint\n'),10);
 await assert.rejects(waitForChromePage(temp,{exitCode:null,stderr},100),e=>e.message.includes('CHROME_DEVTOOLS_READY_TIMEOUT')&&e.message.includes('"stage":"port-file"')&&e.message.includes('bounded startup probe')&&!e.message.includes('private-endpoint'));stderr.end();
 console.log(JSON.stringify({status:'PASS',scope:'real loopback HTTP readiness: delayed port file,503,missing page,ready target; wrong-host page/exited child/finite timeout fail closed; bounded startup diagnostics and redaction; no UI assertions retried'}));
}finally{await new Promise(r=>server.close(r));fs.rmSync(temp,{recursive:true,force:true});}})().catch(e=>{console.error(e);process.exitCode=1;});
