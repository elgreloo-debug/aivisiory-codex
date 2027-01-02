'use strict';
// DOM execution + real local HTTP/PHP/MySQL. This is NOT a real browser test.
const fs=require('node:fs');let JSDOM;try{({JSDOM}=require('jsdom'));}catch(_){console.log('SKIP: optional jsdom test dependency unavailable');process.exit(77);}
const input=JSON.parse(fs.readFileSync(0,'utf8')),rows=[];
function check(test,ok){rows.push({test,status:ok?'PASS':'FAIL'});if(!ok)throw Error(test);}
const dom=new JSDOM(input.html,{url:input.url,runScripts:'outside-only'}),w=dom.window,d=w.document;
let copied='',dropOnce=true;const keys=[];
Object.defineProperty(w.navigator,'clipboard',{value:{writeText:async text=>{copied=text;}}});
w.fetch=async (path,options={})=>{
 const url=new URL(path,w.location.href);if(url.origin!==new URL(input.url).origin)throw Error('External request forbidden');
 const opts={...options,headers:{...(options.headers||{}),Cookie:input.cookie}};
 if(options.body instanceof w.FormData){const fd=new FormData();for(const [key,value] of options.body){if(typeof value==='string')fd.append(key,value);else if(value.size)throw Error('File import is covered by separate actual upload tests');}opts.body=fd;}
 if(options.signal){const controller=new AbortController();options.signal.addEventListener('abort',()=>controller.abort());if(options.signal.aborted)controller.abort();opts.signal=controller.signal;}
 if(url.pathname.endsWith('/api/local-reports')&&options.method==='POST')keys.push(JSON.parse(options.body).request_key);
 const response=await fetch(url,opts);
 if(dropOnce&&url.pathname.endsWith('/api/local-reports')&&options.method==='POST'&&response.status===201){dropOnce=false;await response.arrayBuffer();throw new TypeError('Simulated lost successful response');}
 return response;
};
const submit=id=>d.getElementById(id).dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
const delay=ms=>new Promise(resolve=>setTimeout(resolve,ms));
async function until(fn,label){for(let i=0;i<250;i++){if(fn())return;await delay(20);}throw Error('Timeout '+label);}
(async()=>{
 w.eval(fs.readFileSync(require('node:path').join(require('node:path').dirname(input.source),'pending-request.js'),'utf8'));
 w.eval(fs.readFileSync(input.source,'utf8'));
 const urls=d.querySelector('#intake-form textarea[name=urls]'),save=d.getElementById('save-urls');
 urls.value='/before-edit';submit('intake-form');urls.value='/after-edit';urls.dispatchEvent(new w.Event('input',{bubbles:true}));
 await until(()=>!d.querySelector('#intake-form [data-mode=preview]').disabled,'first preview');check('stale preview cleared',!d.getElementById('intake-preview').textContent);check('editing during preview cannot enable stale confirmation',save.disabled);
 urls.value=Array.from({length:22},(_,i)=>'/node-'+i).join('\n');urls.dispatchEvent(new w.Event('input',{bubbles:true}));submit('intake-form');await until(()=>!save.disabled,'valid preview');check('preview allows explicit confirmation',!save.disabled);
 save.click();await until(()=>d.querySelectorAll('#url-list [data-row]').length===20,'URL save refresh');check('confirmed import renders only first server slice',d.querySelectorAll('#url-list [data-row]').length===20);
 const first=[...d.querySelectorAll('#url-list [data-row]')].map(x=>x.dataset.row);
 d.querySelector('#url-pages button[data-page="2"]:not([data-append])').click();await until(()=>d.querySelectorAll('#url-list [data-row]').length===2,'second URL page');check('numeric page navigation replaces first slice',![...d.querySelectorAll('#url-list [data-row]')].some(x=>first.includes(x.dataset.row)));
 d.querySelector('#url-pages button[data-page="1"]').click();await until(()=>d.querySelectorAll('#url-list [data-row]').length===20,'first URL page');d.querySelector('#url-pages button[data-append="1"]').click();await until(()=>d.querySelectorAll('#url-list [data-row]').length===22,'append URL page');check('Show more appends a distinct server slice',new Set([...d.querySelectorAll('#url-list [data-row]')].map(x=>x.dataset.row)).size===22);
 d.querySelector('#url-list .select-url').click();check('URL selection enables saved analysis',!d.getElementById('analyze-save').disabled&&Number(d.getElementById('selected-url-id').value)>0);
 d.getElementById('analysis-html').value='<html><head><title>DOM submitted page</title><meta name="description" content="&lt;img src=x&gt;"></head><body><h1>Hello</h1><img src="x"></body></html>';
 submit('saved-analysis-form');await until(()=>!d.getElementById('analyze-save').disabled&&keys.length===1,'lost first response');check('lost save response gives retry message',d.getElementById('workflow-message').textContent===JSON.parse(d.getElementById('workspace-config').textContent).text.save_failed);
 submit('saved-analysis-form');await until(()=>d.getElementById('report-content').textContent.includes('DOM submitted page'),'retry save render');check('retry retains the original idempotency key',keys.length===2&&keys[0]===keys[1]);
 check('saved evidence and actions share one result area',d.querySelectorAll('#report-content .recommendation').length>0&&d.querySelector('#report-content .metrics'));
 check('untrusted evidence stays text, not HTML',!d.querySelector('#report-content img')&&d.getElementById('report-content').textContent.includes('<img src=x>'));
 check('39 checks visible in the actual new UI',d.querySelector('#report-content .diagnostics').textContent.includes('Local checks (39)'));
 check('ten dimensions are explicit without made-up scores',d.querySelectorAll('#report-content .diagnostics dl.metrics > div').length===10&&d.querySelector('#report-content .diagnostics').textContent.includes('Not measured'));
 check('action steps and reviewable draft rendered together',d.querySelector('#report-content .diagnostics').textContent.includes('How to verify')&&d.querySelector('#report-content .diagnostics').textContent.includes('Draft to review before applying'));
 check('permalink records the saved report',!d.getElementById('report-permalink').hidden&&new URL(w.location.href).searchParams.has('report_id'));
 await until(()=>d.querySelector('#report-list a'),'history refresh');check('saved report appears in history',d.querySelector('#report-list a').href===d.getElementById('report-permalink').href);
 d.getElementById('copy-saved-plan').click();await until(()=>copied.length>0,'clipboard mock');check('action plan copy receives actual recommendation text',copied.includes('P2'));
 d.getElementById('analysis-html').value='<html lang="en"><head><title>Updated DOM page</title><meta name="description" content="Accurate summary"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><h1>Primary</h1><img src="x" alt="" width="10" height="10"></body></html>';
 submit('saved-analysis-form');await until(()=>d.getElementById('report-content').textContent.includes('Updated DOM page'),'updated report');
 check('dynamic same-version comparison rendered',d.querySelector('#report-content .diagnostics').textContent.includes('Versions comparable')&&d.querySelector('#report-content .diagnostics').textContent.includes('Resolved in HTML'));
 await until(()=>!d.getElementById('analyze-save').disabled,'previous save finished');
 d.getElementById('http-evidence').value=JSON.stringify({status:404,observed_at:'2026-10-23T12:00:00Z',headers:{'X-Robots-Tag':'noindex'},ttfb_ms:123,response_ms:200});
 submit('saved-analysis-form');await until(()=>d.querySelector('#report-content .diagnostics').textContent.includes('Local checks (43)'),'captured HTTP report');
 check('HTTP input actually changes fetched report and renders unverified source',d.querySelector('#report-content .diagnostics').textContent.includes('USER_SUPPLIED_HTTP_CAPTURE')&&d.querySelector('#report-content .http-metrics').textContent.includes('milliseconds'));

 await until(()=>!d.getElementById('analyze-save').disabled,'HTTP save finished');
 d.getElementById('crawl-evidence').value=JSON.stringify({robots:{status:200,observed_at:'2026-10-23T12:00:00Z',body:'User-agent: *\nDisallow: /'}});
 submit('saved-analysis-form');await until(()=>d.querySelector('#report-content .diagnostics').textContent.includes('Local checks (45)'),'crawl HTTP report');
 check('crawl JSON input executes actual HTTP save and dynamic source rendering',d.getElementById('report-content').textContent.includes('USER_SUPPLIED_CRAWL_CAPTURE')&&d.querySelector('#report-content .recommendation').textContent.includes('P0'));
 await until(()=>!d.getElementById('analyze-save').disabled,'crawl save finished');
 const beforeInvalid=keys.length;d.getElementById('crawl-evidence').value='{invalid';submit('saved-analysis-form');await delay(100);
 check('malformed crawl JSON does not send a save request',keys.length===beforeInvalid);
 const filter=d.querySelector('#report-filter input[name=q]');filter.value='not-present';submit('report-filter');await until(()=>d.querySelector('#report-list .empty'),'history filter');check('history filter requests fresh server results',d.querySelectorAll('#report-list [data-row]').length===0);
 console.log(JSON.stringify({scope:'jsdom DOM execution + real local HTTP/PHP/MySQL; no browser, no external API; clipboard mocked',cases:rows}));dom.window.close();
})().catch(error=>{console.error(error.message);console.log(JSON.stringify({scope:'jsdom DOM execution; NOT browser',cases:rows,error:error.message}));dom.window.close();process.exitCode=1;});
