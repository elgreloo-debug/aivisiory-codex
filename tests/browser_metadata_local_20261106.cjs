'use strict';
// Host Chromium CDP + existing disposable PHP/MySQL HTTP runner; no npm packages.
const http=require('node:http'),readline=require('node:readline');
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),cp=require('node:child_process'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..'),out=path.resolve(root,process.env.METADATA_BROWSER_PROOF||'verification/metadata-local-2026-11-06/browser');if(fs.existsSync(out))throw Error('REFUSE_EXISTING_PROOF');fs.mkdirSync(out,{recursive:true});
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-metadata-browser-')),container='aivisiory-audit-20261103-scheduler-1',baseHolder=null,env={...process.env};for(const x of ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH'])delete env[x];
function fixture(action){return JSON.parse(cp.execFileSync('docker',['--host=unix:///var/run/docker.sock','exec','-e','AIVISIORY_DISPOSABLE_DB=YES',container,'php','tests/support/P0BrowserFixture.php',action],{cwd:root,env,encoding:'utf8',maxBuffer:4*1024*1024}));}
const checks=[];let base,bridge,bridgeProcess;const responses=new Map();let bridgeSeq=0;
let chrome,ws,ids,serverPid,seq=0,waiting=new Map(),finished=false;const started=Date.now();
function check(name,value){checks.push({name,status:value?'PASS':'FAIL'});assert.ok(value,name);}
const delay=ms=>new Promise(r=>setTimeout(r,ms));
async function until(fn,ms=20000){const end=Date.now()+ms;while(Date.now()<end){if(await fn())return;await delay(80);}throw Error('WAIT_TIMEOUT');}
function send(method,params={}){const id=++seq;return new Promise((resolve,reject)=>{waiting.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});}
async function evaluate(expression){const r=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error('BROWSER_EVALUATION_FAILED');return r.result.value;}
async function click(id){await evaluate(`document.getElementById(${JSON.stringify(id)}).click()`);}
(async()=>{try{
 cp.execFileSync('docker',['--host=unix:///var/run/docker.sock','exec',container,'php','-r','$s=@stream_socket_server("tcp://127.0.0.1:8080",$errno,$error);if(!$s)exit(1);fclose($s);'],{cwd:root,env});
 serverPid=cp.execFileSync('docker',['--host=unix:///var/run/docker.sock','exec',container,'sh','-c','php -S 127.0.0.1:8080 -t public scripts/dev_router.php >/tmp/aivisiory-metadata-http-20261112.log 2>&1 </dev/null & echo $!'],{cwd:root,env,encoding:'utf8'}).trim();
 if(!/^[1-9][0-9]*$/.test(serverPid))throw Error('INVALID_TEST_SERVER_PID');
 await until(()=>{try{cp.execFileSync('docker',['--host=unix:///var/run/docker.sock','exec',container,'php','-r','$s=@fsockopen("127.0.0.1",8080,$errno,$error,1);if(!$s)exit(1);fclose($s);'],{cwd:root,env,stdio:'ignore'});return true;}catch{return false;}});
 bridgeProcess=cp.spawn('docker',['--host=unix:///var/run/docker.sock','exec','-i',container,'python3','-u','tests/support/http_stdio_bridge_20261106.py'],{cwd:root,env,stdio:['pipe','pipe','ignore']});
 readline.createInterface({input:bridgeProcess.stdout}).on('line',line=>{const r=JSON.parse(line),res=responses.get(r.id);if(res){responses.delete(r.id);const headers={};for(const [k,v] of r.headers)if(!['transfer-encoding','connection','content-length'].includes(k.toLowerCase())){if(k.toLowerCase()==='set-cookie'){headers[k]??=[];headers[k].push(v);}else headers[k]=v;}res.writeHead(r.status,headers);res.end(Buffer.from(r.body,'base64'));}});
 bridge=http.createServer((req,res)=>{const chunks=[];req.on('data',c=>chunks.push(c));req.on('end',()=>{const id=++bridgeSeq;responses.set(id,res);bridgeProcess.stdin.write(JSON.stringify({id,method:req.method,path:req.url,headers:req.headers,body:Buffer.concat(chunks).toString('base64')})+'\n');});});await new Promise((r,j)=>{bridge.once('error',j);bridge.listen(0,'127.0.0.1',r);});base=`http://127.0.0.1:${bridge.address().port}/aivisiory`;
 ids=fixture('create');chrome=cp.spawn('/usr/bin/chromium',['--headless=new','--no-sandbox','--disable-dev-shm-usage','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+path.join(temp,'profile'),'--window-size=1280,900','about:blank'],{stdio:'ignore',env});
 const portFile=path.join(temp,'profile','DevToolsActivePort');await until(()=>fs.existsSync(portFile));const port=fs.readFileSync(portFile,'utf8').split('\n')[0];const targets=await(await fetch(`http://127.0.0.1:${port}/json/list`)).json();ws=new WebSocket(targets.find(x=>x.type==='page').webSocketDebuggerUrl);await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j;});ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const h=waiting.get(m.id);if(h){waiting.delete(m.id);m.error?h.reject(Error(m.error.message)):h.resolve(m.result);}}};await send('Page.enable');await send('Network.enable');await send('Network.setCookie',{name:'PHPSESSID',value:ids.session,url:base,httpOnly:true,sameSite:'Lax'});


 const cases=[
  {name:'bad-canonical',html:'<html><head><title>Атлас — Україна</title><meta name="description" content="Опис сторінки"><link rel="canonical" href="/a|b"></head><body>Atlas</body></html>',status:'ISSUE'},
  {name:'fixed-canonical',html:'<html><head><title>Атлас — Україна</title><meta name="description" content="Опис сторінки"><link rel="canonical" href="/a%7Cb"></head><body>Atlas</body></html>',status:'PASS'}
 ];
 for(const lang of ['en','ru','uk','ua']){
  await send('Page.navigate',{url:base+`/analysis-workspace?project_id=${ids.projects[0]}&lang=${lang}`});await until(()=>evaluate("!!document.getElementById('service-select')&&document.readyState==='complete'"));
  await evaluate(`{for(const d of document.querySelectorAll('details'))d.open=true;window.__last=null;const original=window.fetch;window.fetch=async(...a)=>{const r=await original(...a);if(a[1]?.method==='POST'&&String(a[0]).includes('local-reports'))window.__last={status:r.status,body:await r.clone().json()};return r;};const s=document.getElementById('service-select');s.value='metadata';s.dispatchEvent(new Event('change'));}`);
  let lastId;
  for(const c of cases){
   await evaluate(`{const h=${JSON.stringify(c.html)};document.getElementById('service-data').value=JSON.stringify({html:h});document.getElementById('service-data').dispatchEvent(new Event('input'));document.getElementById('service-html').value=h;window.__last=null;document.getElementById('service-run').focus();}`);
   check('keyboard focus '+lang,await evaluate("document.activeElement.id==='service-run'"));
   await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13,nativeVirtualKeyCode:13,text:'\r',unmodifiedText:'\r'});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
   try{await until(()=>evaluate('window.__last!==null'),30000);}catch(e){fs.writeFileSync(path.join(out,'timeout-state.json'),JSON.stringify(await evaluate("({message:document.getElementById('service-message').innerText,disabled:document.getElementById('service-run').disabled,htmlLength:document.getElementById('service-html').value.length,invalid:[...document.querySelectorAll(':invalid')].map(e=>({id:e.id,message:e.validationMessage}))})"),null,2));throw e;}const result=await evaluate('window.__last');check(c.name+' HTTP '+lang,[200,201].includes(result.status));
   const r=result.body.saved.result;check(c.name+' oracle '+lang,r.checks.find(x=>x.code==='CANONICAL_TARGET').status===c.status);check('new method '+lang,r.version==='metadata-20261112-url-syntax');lastId=result.body.saved.id;
   try{await until(()=>evaluate("document.getElementById('service-content').textContent.includes('Атлас')"),5000);}catch(e){fs.writeFileSync(path.join(out,'ui-timeout.json'),JSON.stringify(await evaluate("({message:document.getElementById('service-message').innerText,content:document.getElementById('service-content').textContent.slice(0,2500)})"),null,2));throw e;}check('Unicode UI '+lang,true);
   const ax=await send('Accessibility.getFullAXTree');check('named run button '+lang,ax.nodes.some(n=>n.role?.value==='button'&&n.name?.value&&n.backendDOMNodeId));
   check('live result announcement '+lang,await evaluate("['status','alert'].includes(document.getElementById('service-message').getAttribute('role'))||document.getElementById('service-message').hasAttribute('aria-live')"));
  }
  await evaluate(fs.readFileSync(path.join(root,'.local/test-tools/axe-4.10.3.min.js'),'utf8'));
  const axe=await evaluate("axe.run(document.getElementById('service-workbench'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21aa']}}).then(r=>({violations:r.violations.map(v=>({id:v.id,impact:v.impact,nodes:v.nodes.map(n=>n.target)})),passes:r.passes.length}))");
  fs.writeFileSync(path.join(out,'axe-'+lang+'.json'),JSON.stringify(axe,null,2));check('scoped axe '+lang,axe.violations.length===0);
  const shot=await send('Page.captureScreenshot',{format:'png'});fs.writeFileSync(path.join(out,'metadata-'+lang+'.png'),Buffer.from(shot.data,'base64'));
 }
 finished=true;
}finally{

 let cleaned=false;try{if(ids)fixture('cleanup');cleaned=true;}catch{finished=false;}
 if(ws)ws.close();if(chrome){chrome.kill('SIGTERM');await new Promise(r=>chrome.once('exit',r));}
 if(bridge)bridge.closeAllConnections();if(bridge)bridge.close();if(bridgeProcess)bridgeProcess.kill();if(serverPid&&/^[1-9][0-9]*$/.test(serverPid))cp.execFileSync('docker',['--host=unix:///var/run/docker.sock','exec',container,'kill',serverPid],{cwd:root,env});fs.rmSync(temp,{recursive:true,force:true});fs.writeFileSync(path.join(out,'report.json'),JSON.stringify({status:finished?'PASS':'FAIL',checks,duration_seconds:(Date.now()-started)/1000,own_fixtures_cleaned:cleaned},null,2)+'\n');
}console.log(JSON.stringify({status:'PASS',checks:checks.length}));})().catch(e=>{console.error(e.message);process.exitCode=1;});
