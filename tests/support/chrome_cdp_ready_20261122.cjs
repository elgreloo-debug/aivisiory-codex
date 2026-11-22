'use strict';
const fs=require('node:fs'),path=require('node:path');
// Port-file publication does not guarantee that DevTools HTTP and a page target are ready.
async function waitForChromePage(profile,child,timeoutMs=15000){
 const deadline=Date.now()+timeoutMs,portFile=path.join(profile,'DevToolsActivePort');
 while(Date.now()<deadline){
  if(child.exitCode!==null||child.signalCode)throw Error('CHROME_EXITED_BEFORE_DEVTOOLS_READY');
  try{
   if(fs.existsSync(portFile)){
    const port=fs.readFileSync(portFile,'utf8').split('\n')[0];
    if(/^[1-9][0-9]{0,4}$/.test(port)&&Number(port)<=65535){
     const response=await fetch('http://127.0.0.1:'+port+'/json/list',{signal:AbortSignal.timeout(Math.max(1,Math.min(1000,deadline-Date.now())))});
     if(response.ok){const targets=await response.json(),page=Array.isArray(targets)?targets.find(t=>t.type==='page'&&typeof t.webSocketDebuggerUrl==='string'&&t.webSocketDebuggerUrl.startsWith('ws://127.0.0.1:'+port+'/')):null;if(page)return page.webSocketDebuggerUrl;}
    }
   }
  }catch{/* Connection refusal/partial readiness is transient only within this startup deadline. */}
  await new Promise(r=>setTimeout(r,50));
 }
 throw Error('CHROME_DEVTOOLS_READY_TIMEOUT');
}
module.exports={waitForChromePage};
