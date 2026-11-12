"""Actual Apache rewrites, MySQL publication filters and Chromium JS/no-JS discovery."""
from pathlib import Path
import os,sys,json,secrets,subprocess,time,xml.etree.ElementTree as ET
from playwright.sync_api import sync_playwright
if not __debug__:raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_BLOG_SEO_OUT','verification/blog-seo-import-2026-11-12/http'))
if any(OUT.iterdir()):raise ValueError('NEW_PROOF_REQUIRED')
ENV=os.environ.copy()
for k in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:ENV.pop(k,None)
D=['docker','--host=unix:///var/run/docker.sock'];C='aivisiory-audit-20261103-scheduler-1';tag='qa-blog-'+secrets.token_hex(8);checks=[];running=[];created=False

def cmd(args):
 r=subprocess.run(D+args,cwd=ROOT,env=ENV,capture_output=True,text=True,timeout=60)
 if r.returncode:raise RuntimeError(r.stderr[:700])
 return r.stdout.strip()
def fixture(action):return cmd(['exec','-e','AIVISIORY_DISPOSABLE_DB=YES',C,'php','tests/support/BlogPackageFixture_20261112.php',action,tag])
def check(name,value):
 assert value,name
 checks.append(name)
def apache(mode):
 port=cmd(['exec',C,'php','-r','$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);']);work='/tmp/qa-blog-apache-'+secrets.token_hex(8)
 root='/var/www/html'+('/public' if mode=='public' else '')
 conf='''ServerRoot /etc/apache2
ServerName localhost
Listen 0.0.0.0:PORT
PidFile WORK/httpd.pid
DefaultRuntimeDir WORK
LoadModule mpm_prefork_module /usr/lib/apache2/modules/mod_mpm_prefork.so
LoadModule authz_core_module /usr/lib/apache2/modules/mod_authz_core.so
LoadModule alias_module /usr/lib/apache2/modules/mod_alias.so
LoadModule dir_module /usr/lib/apache2/modules/mod_dir.so
LoadModule mime_module /usr/lib/apache2/modules/mod_mime.so
LoadModule rewrite_module /usr/lib/apache2/modules/mod_rewrite.so
LoadModule env_module /usr/lib/apache2/modules/mod_env.so
LoadModule php_module /usr/lib/apache2/modules/libphp.so
TypesConfig /etc/mime.types
User www-data
Group www-data
StartServers 1
MinSpareServers 1
MaxSpareServers 2
MaxRequestWorkers 4
ErrorLog WORK/error.log
LogLevel warn
PassEnv AIVISIORY_ENV AIVISIORY_DSN AIVISIORY_DB_USER AIVISIORY_DB_PASSWORD AIVISIORY_RATE_SECRET
DocumentRoot ROOT
Alias /aivisiory ROOT
<Directory />
 AllowOverride None
 Require all denied
</Directory>
<Directory ROOT>
 Options FollowSymLinks
 AllowOverride All
 Require all granted
</Directory>
<FilesMatch "\\.php$">
 SetHandler application/x-httpd-php
</FilesMatch>
'''.replace('PORT',port).replace('WORK',work).replace('ROOT',root)
 payload='from pathlib import Path;p=Path('+repr(work)+');p.mkdir(mode=0o755);(p/"apache.conf").write_text('+repr(conf)+')'
 cmd(['exec',C,'python3','-c',payload]);cmd(['exec',C,'apache2','-t','-f',work+'/apache.conf'])
 pid=cmd(['exec',C,'sh','-c','apache2 -DFOREGROUND -f '+work+'/apache.conf >'+work+'/launcher.log 2>&1 </dev/null & echo $!']);assert pid.isdigit();running.append((pid,work,mode))
 return int(port)
try:
 fixture('create');created=True;fixture('seo')
 address=next(iter(json.loads(cmd(['inspect','--format','{{json .NetworkSettings.Networks}}',C])).values()))['IPAddress']
 with sync_playwright() as p:
  opts={'executable_path':'/usr/bin/chromium','headless':True,'args':['--no-sandbox']}
  if ENV.get('HTTP_PROXY'):opts['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
  browser=p.chromium.launch(**opts)
  for mode in ['public','root']:
   port=apache(mode);base='http://'+address+':'+str(port)+'/aivisiory';ctx=browser.new_context(java_script_enabled=False)
   for _ in range(40):
    try:
     res=ctx.request.get(base+'/blog-sitemap.xml')
     if res.status!=503:break
    except Exception:pass
    time.sleep(.1)
   check(mode+' sitemap route',res.status==200)
   root=ET.fromstring(res.text());ns={'s':'http://www.sitemaps.org/schemas/sitemap/0.9'};locs=[x.text for x in root.findall('s:url/s:loc',ns)];mine=[u for u in locs if tag in u]
   check(mode+' all42 published URLs only',len(mine)==42 and len(set(mine))==42 and not any(('-15' in u or '-16' in u) for u in mine))
   check(mode+' no Host header poisoning',all(u.startswith('https://aivisiory.com/') for u in locs))
   check(mode+' XML content type','application/xml' in res.headers.get('content-type',''))
   for q,expected in [('?page=0',400),('?page[]=1',400),('?page=2',404),('?unknown=1',400)]:check(mode+' sitemap '+q,ctx.request.get(base+'/blog-sitemap.xml'+q).status==expected)
   check(mode+' no direct PHP',ctx.request.get(base+'/blog_sitemap.php').status==403)
   check(mode+' POST denied',ctx.request.post(base+'/blog-sitemap.xml').status==405)
   check(mode+' arbitrary XML stays denied',ctx.request.get(base+'/config/private.xml').status==403)
   if mode=='root':
    ctx.close();continue
   for loc in mine:
    response=ctx.request.get(base+loc.removeprefix('https://aivisiory.com'))
    check('published sitemap target200 '+loc.rsplit('/',1)[-1],response.status==200)
   for lang,prefix,suffix in [('en','', ''),('ru','/ru','-ru'),('ua','/ua','-ua')]:
    page=ctx.new_page();res=page.goto(base+prefix+'/blog?q='+tag);check(lang+' SSR first six',res.status==200 and page.locator('#blog-list .blog-card').count()==6)
    check(lang+' no filters',page.locator('#blog-filters,#blog-search,#blog-sort').count()==0)
    check(lang+' JS-only button hidden',page.locator('#blog-more').is_hidden())
    nextlink=page.locator('#blog-pages a[rel="next"]');check(lang+' next crawlable',nextlink.is_visible());nextlink.click();check(lang+' second page canonical',page.locator('link[rel="canonical"]').get_attribute('href')=='https://aivisiory.com'+prefix+'/blog?page=2')
    nextlink=page.locator('#blog-pages a[rel="next"]');nextlink.click();check(lang+' final SSR page',page.locator('#blog-list .blog-card').count()==2 and page.locator('#blog-pages a[rel="next"]').count()==0)
    check(lang+' previous page link',page.locator('#blog-pages a[rel="prev"]').is_visible())
    check(lang+' beyond last page404',ctx.request.get(base+prefix+'/blog?q='+tag+'&page=4').status==404)
    check(lang+' bad page400',ctx.request.get(base+prefix+'/blog?page=0').status==400)
    article=base+prefix+'/blog/'+tag+'-14'+suffix;res=page.goto(article);check(lang+' article exists',res.status==200)
    alts=page.locator('link[rel="alternate"]').evaluate_all('(els)=>Object.fromEntries(els.map(e=>[e.hreflang,e.href]))')
    wanted={'en':'https://aivisiory.com/blog/'+tag+'-14','ru':'https://aivisiory.com/ru/blog/'+tag+'-14-ru','uk-UA':'https://aivisiory.com/ua/blog/'+tag+'-14-ua'}
    check(lang+' reciprocal exact translation slugs',alts==wanted)
    schema=json.loads(page.locator('script[type="application/ld+json"]').first.text_content());check(lang+' actual modified date present','dateModified' in schema and schema['datePublished']=='2020-01-14T00:00:00Z')
    page.close()
   fixture('hide_uk');page=ctx.new_page();page.goto(base+'/blog/'+tag+'-14');check('withdrawn translation omitted',page.locator('link[hreflang="uk-UA"]').count()==0);check('withdrawn translation404',ctx.request.get(base+'/ua/blog/'+tag+'-14-ua').status==404);page.close()
   # Restore the fixture for the second mode's expected42 URLs.
   cmd(['exec',C,'php','-r','require "src/Db.php";$d=AIVisiory\\Infrastructure\\Db::connect();$d->prepare("UPDATE blog_posts SET editorial_status=\'approved\' WHERE source_version=? AND translation_group=? AND locale=\'uk\'")->execute([$argv[1],$argv[1]."-14"]);',tag])
   js=browser.new_context();page=js.new_page();page.goto(base+'/blog?q='+tag);page.wait_for_function('!document.getElementById("blog-more").hidden');check('JS hides fallback pagination',page.locator('#blog-pages').is_hidden())
   for n in [12,14]:page.locator('#blog-more').click();page.wait_for_function('(n)=>document.querySelectorAll("#blog-list .blog-card").length===n',arg=n)
   check('Show More still completes',page.locator('#blog-more').is_hidden());check('no new filter UI',page.locator('#blog-filters').count()==0);page.screenshot(path=str(OUT/'no-filters-final.png'))
   def corrupt(r):r.fulfill(status=200,content_type='application/javascript',body='document.getElementById("blog-text").textContent="broken";'+(ROOT/'public/assets/js/blog-more.js').read_text())
   page.route('**/assets/js/blog-more.js',corrupt);page.goto(base+'/blog?q='+tag)
   check('broken JS configuration keeps fallback links',page.locator('#blog-pages').is_visible() and page.locator('#blog-more').is_hidden())
   page.locator('#blog-pages a[rel="next"]').click();check('fallback works after enhancement error',page.locator('#blog-list .blog-card').count()==6 and 'page=2' in page.url)
   js.close();ctx.close()
  browser.close()
 (OUT/'report.json').write_text(json.dumps({'status':'PASS','checks':checks,'count':len(checks),'scope':'Actual Apache/public+root sitemap rewrites; actual MySQL; Chromium JS disabled/enabled EN/RU/UA. Synthetic fixtures only.'},ensure_ascii=False,indent=2)+'\n');print(json.dumps({'status':'PASS','checks':len(checks)}))
except Exception as e:
 (OUT/'failure.json').write_text(json.dumps({'status':'FAIL','checks':checks,'error':str(e)},ensure_ascii=False,indent=2)+'\n');raise
finally:
 for pid,work,mode in running:
  try:cmd(['exec',C,'kill',pid])
  except Exception:pass
  for name in ['error.log','launcher.log','apache.conf']:
   try:(OUT/(mode+'-'+name)).write_text(cmd(['exec',C,'cat',work+'/'+name]))
   except Exception:pass
  time.sleep(.2);cmd(['exec',C,'rm','-rf',work])
 if created:fixture('cleanup')
