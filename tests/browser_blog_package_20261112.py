"""Actual Chromium/PHP/MySQL blog flow; synthetic disposable fixtures only."""
import json,os,secrets,subprocess,time,sys
from pathlib import Path
from playwright.sync_api import sync_playwright
if not __debug__:raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
relative=os.getenv('AIVISIORY_BLOG_BROWSER_OUT','verification/blog-package-2026-11-12/browser')
if (ROOT/relative).exists():raise ValueError('REFUSE_EXISTING_BROWSER_PROOF')
OUT=output_directory(ROOT,relative)
ENV=os.environ.copy()
for key in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:ENV.pop(key,None)
D=['docker','--host=unix:///var/run/docker.sock'];C='aivisiory-audit-20261103-scheduler-1';checks=[];pid=None;tag=None

def cmd(args):
 r=subprocess.run(D+args,cwd=ROOT,env=ENV,capture_output=True,text=True,timeout=30)
 if r.returncode:raise RuntimeError(r.stderr[:500])
 return r.stdout.strip()
def fixture(action):return cmd(['exec','-e','AIVISIORY_DISPOSABLE_DB=YES',C,'php','tests/support/BlogPackageFixture_20261112.php',action,tag])
def check(name,condition):
 assert condition,name
 checks.append(name)
try:
 address=next(iter(json.loads(cmd(['inspect','--format','{{json .NetworkSettings.Networks}}',C])).values()))['IPAddress']
 port=cmd(['exec',C,'php','-r','$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);'])
 log='/tmp/qa-blog-'+secrets.token_hex(8)+'.log'
 pid=cmd(['exec',C,'sh','-c','php -S 0.0.0.0:'+port+' -t public scripts/dev_router.php >'+log+' 2>&1 </dev/null & echo $!'])
 assert pid.isdigit();base='http://'+address+':'+port+'/aivisiory'
 with sync_playwright() as p:
  launch={'executable_path':'/usr/bin/chromium','headless':True,'args':['--no-sandbox']}
  if ENV.get('HTTP_PROXY'):launch['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
  browser=p.chromium.launch(**launch);context=browser.new_context();page=context.new_page()
  for lang,path in [('en','/blog'),('ru','/ru/blog'),('ua','/ua/blog')]:
   tag='qa-blog-'+secrets.token_hex(8);fixture('create');fault={'mode':'ok','calls':0}
   def route(r):
    fault['calls']+=1
    if fault['mode']=='error':r.fulfill(status=503,content_type='application/json',body='{"error":"SERVICE_UNAVAILABLE"}')
    elif fault['mode']=='malformed':r.fulfill(status=200,content_type='application/json',body='{"html":"","has_more":true,"next_page":100,"next_cursor":"bad"}')
    else:r.continue_()
   page.route('**/api/blog/more?*',route)
   try:
    response=page.goto(base+path+'?q='+tag);check(lang+' SSR status',response.status==200)
    page.wait_for_function('document.querySelectorAll("#blog-list .blog-card").length===6')
    check(lang+' first portion without JS',response.text().count('class="blog-card"')==6)
    check(lang+' search label',page.locator('#blog-search').get_attribute('id')==page.locator('label[for="blog-search"]').get_attribute('for'))
    check(lang+' canonical',page.locator('link[rel="canonical"]').get_attribute('href')=='https://aivisiory.com'+path)
    if os.getenv('AIVISIORY_BLOG_LAYOUT_ONLY')=='YES':
     page.set_viewport_size({'width':390,'height':844})
     check(lang+' touch controls at least44px',page.locator('#blog-filters input,#blog-filters select,#blog-filters button').evaluate_all('(els)=>els.every(e=>e.getBoundingClientRect().height>=44)'))
     check(lang+' mobile filter no overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
     page.locator('#blog-search').focus();check(lang+' keyboard focus visible',page.evaluate('getComputedStyle(document.activeElement).outlineStyle')!='none')
     page.keyboard.press('Tab');check(lang+' tab reaches sort',page.evaluate('document.activeElement.id')=='blog-sort')
     page.keyboard.press('Tab');check(lang+' tab reaches submit',page.evaluate('document.activeElement===document.querySelector("#blog-filters button")'))
     with page.expect_response(lambda r:'/api/blog/more?' in r.url) as keyboard_response:page.keyboard.press('Enter')
     check(lang+' Enter submits filters with AJAX',keyboard_response.value.status==200)
     page.wait_for_function('!document.getElementById("blog-list").hasAttribute("aria-busy")')
     page.keyboard.press('Shift+Tab');check(lang+' reverse tab returns to sort',page.evaluate('document.activeElement.id')=='blog-sort')
     page.add_script_tag(path=str(ROOT/'.local/test-tools/axe-4.10.3.min.js'))
     axe=page.evaluate('axe.run(document.getElementById("blog-filters").parentElement,{runOnly:{type:"tag",values:["wcag2a","wcag2aa","wcag21aa"]}}).then(r=>({violations:r.violations.map(v=>({id:v.id,targets:v.nodes.map(n=>n.target)})),passes:r.passes.length}))')
     (OUT/(lang+'-axe.json')).write_text(json.dumps(axe,indent=2));check(lang+' final layout axe',not axe['violations'])
     page.screenshot(path=str(OUT/(lang+'-mobile.png')));continue
    for mode in ['error','malformed']:
     fault['mode']=mode;page.locator('#blog-more').click();page.wait_for_function('document.getElementById("blog-error").getAttribute("role")==="alert"')
     check(lang+' '+mode+' no partial rows',page.locator('#blog-list .blog-card').count()==6)
     check(lang+' '+mode+' focus announcement',page.evaluate('document.activeElement.id')=='blog-error')
     check(lang+' '+mode+' localized error','SERVICE_UNAVAILABLE' not in page.locator('#blog-error').inner_text())
    fault['mode']='ok';fixture('insert')
    page.evaluate('document.getElementById("blog-more").click();document.getElementById("blog-more").click()')
    page.wait_for_function('document.querySelectorAll("#blog-list .blog-card").length===12')
    check(lang+' retry clears error',page.locator('#blog-error').get_attribute('role')=='status')
    check(lang+' double click one request',fault['calls']==3)
    page.locator('#blog-more').focus();page.keyboard.press('Enter');page.wait_for_function('document.getElementById("blog-more").hidden')
    links=page.locator('#blog-list h2 a').evaluate_all('(links)=>links.map(a=>a.href)')
    check(lang+' cursor excludes new top and final page',len(links)==14 and len(set(links))==14 and not any(x.endswith('-17') for x in links))
    check(lang+' final focus preserved',page.evaluate('document.activeElement.tagName')=='A')
    page.locator('#blog-sort').select_option('oldest');page.locator('#blog-filters button').click();page.wait_for_function('!document.getElementById("blog-list").hasAttribute("aria-busy")')
    check(lang+' sorting resets rows',page.locator('#blog-list .blog-card').count()==6 and page.locator('#blog-list h2 a').first.get_attribute('href').endswith('-01'))
    check(lang+' filter state retained',page.locator('#blog-search').input_value()==tag and 'sort=oldest' in page.url)
    page.locator('#blog-search').fill('no-such-'+tag);page.locator('#blog-filters button').click();page.wait_for_function('!document.getElementById("blog-list").hasAttribute("aria-busy")')
    check(lang+' empty localized',page.locator('#blog-list .blog-card').count()==0 and bool(page.locator('#blog-error').inner_text()) and page.locator('#blog-more').is_hidden())
    page.locator('#blog-search').fill(tag);page.locator('#blog-sort').select_option('oldest')
    page.evaluate('const f=document.getElementById("blog-filters");f.requestSubmit();f.elements.sort.value="title_desc";f.requestSubmit()')
    page.wait_for_function('!document.getElementById("blog-list").hasAttribute("aria-busy")&&document.querySelectorAll("#blog-list .blog-card").length===6')
    check(lang+' stale filter race rejected',page.locator('#blog-list h2 a').first.get_attribute('href').endswith('-17'))
    page.set_viewport_size({'width':390,'height':844});check(lang+' mobile no overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
    page.screenshot(path=str(OUT/(lang+'-mobile.png')))
    axe=ROOT/'.local/test-tools/axe-4.10.3.min.js';assert axe.exists();page.add_script_tag(path=str(axe))
    result=page.evaluate('axe.run(document.getElementById("blog-filters").parentElement,{runOnly:{type:"tag",values:["wcag2a","wcag2aa","wcag21aa"]}}).then(r=>({violations:r.violations.map(v=>({id:v.id,targets:v.nodes.map(n=>n.target)})),passes:r.passes.length}))')
    (OUT/(lang+'-axe.json')).write_text(json.dumps(result,indent=2));check(lang+' scoped axe',not result['violations'])
    for suffix,expected in [('lang='+lang+'&sort=DROP',400),('lang[]=en',400),('lang='+lang+'&page=0',400),('lang='+lang+'&cursor=!',400),('lang='+lang+'&unknown=1',400)]:check(lang+' HTTP reject '+suffix,context.request.get(base+'/api/blog/more?'+suffix).status==expected)
    check(lang+' method guard',context.request.post(base+'/api/blog/more').status==405)
   finally:
    page.unroute('**/api/blog/more?*',route);fixture('cleanup');tag=None
  page.goto(base+'/en/blog');check('English old alias stays available',page.locator('link[rel="canonical"]').get_attribute('href')=='https://aivisiory.com/blog')
  result=page.evaluate('''async()=>{
   const {loadTablePage}=await import('/aivisiory/assets/js/server-tables.js');const tbody=document.createElement('tbody');document.body.append(tbody);const original=window.fetch;const requests=[];
   window.fetch=(url,opts)=>new Promise(resolve=>requests.push({url:String(url),resolve}));
   try{const old=loadTablePage('/aivisiory/api/tables/projects?keep=1','projects',1,'hostname_asc',false,tbody,{q:'alpha',size:1}).catch(e=>e.name);
    const latest=loadTablePage('/aivisiory/api/tables/projects?keep=1','projects',2,'hostname_desc',false,tbody,{q:'alpha',size:1});
    requests[1].resolve({ok:true,json:async()=>({rows:[{id:2,hostname:'latest'}],has_more:false})});await latest;requests[0].resolve({ok:true,json:async()=>({rows:[{id:1,hostname:'stale'}],has_more:true})});const stale=await old;
    const appended=loadTablePage('/aivisiory/api/tables/projects','projects',3,'hostname_desc',true,tbody,{q:'alpha',size:1});requests[2].resolve({ok:true,json:async()=>({rows:[{id:2,hostname:'duplicate'},{id:3,hostname:'<img src=x>'}],has_more:false})});await appended;
    return {stale,rows:tbody.children.length,text:tbody.textContent,images:tbody.querySelectorAll('img').length,url:requests[1].url,busy:tbody.hasAttribute('aria-busy')};
   }finally{window.fetch=original;tbody.remove();}
  }''')
  check('table stale response ignored',result['stale']=='AbortError' and 'stale' not in result['text'])
  check('table append deduplicates and escapes',result['rows']==2 and result['images']==0 and '<img src=x>' in result['text'])
  check('table preserves filters/size/query',all(x in result['url'] for x in ['keep=1','q=alpha','size=1','sort=hostname_desc','page=2']) and not result['busy'])
  browser.close()
 (OUT/'report.json').write_text(json.dumps({'status':'PASS','checks':checks,'count':len(checks),'scope':'Chromium/PHP/disposable MySQL EN/RU/UA; synthetic rows; no manual screen-reader certification'},ensure_ascii=False,indent=2)+'\n')
 print(json.dumps({'status':'PASS','checks':len(checks)}))
finally:
 if tag:fixture('cleanup')
 if pid:
  cmd(['exec',C,'kill',pid]);(OUT/'server.log').write_text(cmd(['exec',C,'cat',log]));cmd(['exec',C,'rm','-f',log])
