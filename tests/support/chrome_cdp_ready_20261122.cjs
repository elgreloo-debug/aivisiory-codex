'use strict';
const fs=require('node:fs'),path=require('node:path');
// Readiness only: a slow CI boot gets a finite window; UI assertions are never retried.
async function waitForChromePage(profile,child,timeoutMs=45000){
 const started=Date.now(),deadline=started+timeoutMs,portFile=path.join(profile,'DevToolsActivePort');
 let stage='port-file',httpStatus=null,pageTargets=0,wsHost=null,lastError=null,stderr='';
 const capture=chunk=>{stderr=(stderr+String(chunk)).slice(-2000);};child.stderr?.on('data',capture);
 const diagnostic=()=>JSON.stringify({stage,elapsedMs:Date.now()-started,httpStatus,pageTargets,wsHost,lastError,stderr:stderr.replace(/ws:\/\/\S+/g,'[local DevTools endpoint]')});
 try{
  while(Date.now()<deadline){
   if(child.exitCode!==null||child.signalCode)throw Error('CHROME_EXITED_BEFORE_DEVTOOLS_READY '+diagnostic());
   try{
    if(fs.existsSync(portFile)){
     const port=fs.readFileSync(portFile,'utf8').split('\n')[0];
     if(/^[1-9][0-9]{0,4}$/.test(port)&&Number(port)<=65535){
      stage='http';const response=await fetch('http://127.0.0.1:'+port+'/json/list',{signal:AbortSignal.timeout(Math.max(1,Math.min(1000,deadline-Date.now())))});httpStatus=response.status;
      if(response.ok){
       stage='page-target';const targets=await response.json(),pages=Array.isArray(targets)?targets.filter(t=>t.type==='page'):[];pageTargets=pages.length;
       const page=pages.find(t=>typeof t.webSocketDebuggerUrl==='string'&&t.webSocketDebuggerUrl.startsWith('ws://127.0.0.1:'+port+'/'));
       try{wsHost=pages[0]?.webSocketDebuggerUrl?new URL(pages[0].webSocketDebuggerUrl).hostname:null;}catch{wsHost='INVALID';}
       if(page)return page.webSocketDebuggerUrl;
      }
     }else stage='invalid-port-file';
    }
   }catch(e){lastError=e.cause?.code||e.name;}
   await new Promise(r=>setTimeout(r,50));
  }
  throw Error('CHROME_DEVTOOLS_READY_TIMEOUT '+diagnostic());
 }finally{child.stderr?.removeListener('data',capture);child.stderr?.resume();}
}
module.exports={waitForChromePage};
