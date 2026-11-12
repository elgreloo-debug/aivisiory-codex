"""Browser-only adversarial response fixtures for the real blog-more.js source."""
from pathlib import Path
import json,os,sys
from playwright.sync_api import sync_playwright
if not __debug__:raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_BLOG_PACKAGE_OUT','verification/blog-package-2026-11-12'))
if (OUT/'browser-edges.json').exists():raise ValueError('REFUSE_EXISTING_PROOF_OUTPUT')
checks=[]
def check(name,value):
 assert value,name
 checks.append(name)
html='''<!doctype html><html lang="en"><body><form id="blog-filters"><label for="q">Search</label><input id="q" name="q"><label for="s">Sort</label><select id="s" name="sort"><option value="newest">Newest</option></select><button>Apply</button></form><div id="blog-list"><article class="blog-card"><h2><a href="/aivisiory/blog/a">A</a></h2></article></div><p id="blog-error" role="status" tabindex="-1"></p><button id="blog-more" data-lang="en" data-page="2" data-cursor="initial">Show More</button><script id="blog-text" type="application/json">{"more":"Show More","loading":"Loading…","error":"Could not load articles. Please retry.","loaded":"New articles loaded.","end":"All articles loaded.","empty":"No articles found."}</script></body></html>'''
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox']);page=browser.new_page();page.route('http://blog.test/**',lambda r:r.fulfill(status=200,content_type='text/html',body=html));page.goto('http://blog.test/aivisiory/blog')
 page.evaluate('''()=>{window.requests=[];window.fetch=(url,options)=>new Promise((resolve,reject)=>requests.push({url,options,resolve,reject}));window.respond=(index,slug,more,next)=>requests[index].resolve({ok:true,json:async()=>({html:'<article class="blog-card"><h2><a href="/aivisiory/blog/'+slug+'">'+slug+'</a></h2></article>',has_more:more,next_page:next,next_cursor:more?'nextcursor':null})});}''')
 page.add_script_tag(path=str(ROOT/'public/assets/js/blog-more.js'))
 page.evaluate('document.getElementById("blog-more").click();document.getElementById("blog-more").click()');check('double click creates one request',page.evaluate('requests.length')==1)
 page.evaluate('''requests[0].resolve({ok:true,json:async()=>({html:document.getElementById('blog-list').innerHTML+'<article class="blog-card"><h2><a href="/aivisiory/blog/b">B</a></h2></article><article class="blog-card"><h2><a href="/aivisiory/blog/b">Duplicate B</a></h2></article>',has_more:true,next_page:3,next_cursor:'nextcursor'})})''');page.wait_for_function('!document.getElementById("blog-more").disabled');check('server duplicates are not appended',page.locator('#blog-list .blog-card').count()==2)
 page.locator('#blog-more').click();page.evaluate('respond(1,"c",true,999)');page.wait_for_function('document.getElementById("blog-error").getAttribute("role")==="alert"');check('malformed cursor progression leaves DOM and page unchanged',page.locator('#blog-list .blog-card').count()==2 and page.locator('#blog-more').get_attribute('data-page')=='3')
 page.evaluate('''const f=document.getElementById('blog-filters');f.elements.q.value='old';f.requestSubmit();f.elements.q.value='new';f.requestSubmit();''');check('both filter requests captured',page.evaluate('requests.length')==4)
 page.evaluate('respond(3,"fresh",false,2)');page.wait_for_function('document.querySelector("#blog-list a").textContent==="fresh"');page.evaluate('respond(2,"stale",true,2)');page.wait_for_timeout(50)
 check('late old response ignored even when transport ignores abort',page.locator('#blog-list').inner_text()=='fresh' and 'q=new' in page.url)
 check('last page hides button and moves focus',page.locator('#blog-more').is_hidden() and page.evaluate('document.activeElement.textContent')=='fresh')
 page.evaluate('''window.delays=[];window.aborted=false;const original=setTimeout;window.setTimeout=(fn,ms,...args)=>{if(ms===15000){delays.push(ms);return original(fn,100,...args)}return original(fn,ms,...args)};window.fetch=(url,options)=>new Promise((resolve,reject)=>options.signal.addEventListener('abort',()=>{aborted=true;reject(new DOMException('Timeout','AbortError'))}));document.getElementById('blog-filters').requestSubmit();''');page.wait_for_function('document.getElementById("blog-error").getAttribute("role")==="alert"')
 check('configured15s timeout aborts using accelerated fixture',page.evaluate('aborted&&delays.includes(15000)'))
 check('timeout retains previous rows and announces localized error',page.locator('#blog-list').inner_text()=='fresh' and page.locator('#blog-error').inner_text()=='Could not load articles. Please retry.' and page.evaluate('document.activeElement.id')=='blog-error')
 page.evaluate('window.fetch=()=>Promise.reject(new TypeError("offline"));document.getElementById("blog-filters").requestSubmit()');page.wait_for_function('document.getElementById("blog-error").getAttribute("role")==="alert"');check('offline rejection releases busy state',not page.locator('#blog-list').get_attribute('aria-busy') and not page.locator('#blog-more').is_disabled())
 page.evaluate('window.fetch=()=>Promise.resolve({ok:true,json:async()=>({html:"",has_more:false,next_page:2,next_cursor:null})});document.getElementById("blog-filters").requestSubmit()');page.wait_for_function('document.querySelectorAll("#blog-list .blog-card").length===0')
 check('empty final response moves focus to announcement',page.evaluate('document.activeElement.id')=='blog-error' and page.locator('#blog-more').is_hidden())
 browser.close()
(OUT/'browser-edges.json').write_text(json.dumps({'status':'PASS','checks':checks,'count':len(checks),'scope':'Real JS/Chromium with adversarial fake transports; timeout accelerated from configured15s to100ms, not a live outage'},indent=2)+'\n');print(json.dumps({'status':'PASS','checks':len(checks)}))
