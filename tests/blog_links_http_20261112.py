"""Local HTTP checks for all draft CTA/internal paths and localized blog boundaries."""
from pathlib import Path
import json,os,sys,subprocess,secrets
if not __debug__:raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_BLOG_PACKAGE_OUT','verification/blog-package-2026-11-12'))
if (OUT/'links-http.json').exists():raise ValueError('REFUSE_EXISTING_PROOF_OUTPUT')
ENV=os.environ.copy()
for k in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:ENV.pop(k,None)
D=['docker','--host=unix:///var/run/docker.sock'];C='aivisiory-audit-20261103-scheduler-1'
def cmd(args):
 r=subprocess.run(D+args,cwd=ROOT,env=ENV,text=True,capture_output=True,timeout=60)
 if r.returncode:raise RuntimeError(r.stderr[:500])
 return r.stdout.strip()
port=cmd(['exec',C,'php','-r','$s=stream_socket_server("tcp://127.0.0.1:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);']);log='/tmp/qa-blog-links-'+secrets.token_hex(8)+'.log'
pid=cmd(['exec',C,'sh','-c','php -S 127.0.0.1:'+port+' -t public scripts/dev_router.php >'+log+' 2>&1 </dev/null & echo $!']);assert pid.isdigit()
try:
 code='''import json,http.client,time
from pathlib import Path
port=int(PORT)
for _ in range(40):
 try:
  conn=http.client.HTTPConnection('127.0.0.1',port,timeout=2);conn.request('GET','/aivisiory/blog');r=conn.getresponse();r.read();conn.close();break
 except OSError:time.sleep(.1)
rows=[]
def request(path):
 c=http.client.HTTPConnection('127.0.0.1',port,timeout=10);c.request('GET','/aivisiory'+path);r=c.getresponse();b=r.read().decode();c.close();return r.status,b
for path in json.loads(Path('verification/blog-package-2026-11-12/link-candidates.json').read_text())['local_paths']:
 status,body=request(path);assert status==200,(path,status);assert '<h1' in body,path;rows.append({'path':path,'status':status})
for lang,prefix,error,missing in [('en','', 'Check the search and sorting parameters.','Article not found.'),('ru','/ru','Проверьте параметры поиска и сортировки.','Статья не найдена.'),('ua','/ua','Перевірте параметри пошуку та сортування.','Статтю не знайдено.')]:
 status,body=request(prefix+'/blog?sort=DROP');assert status==400 and error in body,(lang,status);rows.append({'path':prefix+'/blog?sort=DROP','status':status,'localized':True})
 status,body=request(prefix+'/blog/not-a-published-article');assert status==404 and missing in body,(lang,status);rows.append({'path':prefix+'/blog/not-a-published-article','status':status,'localized':True})
 status,body=request(prefix+'/blog');assert status==200 and ('https://aivisiory.com'+prefix+'/blog') in body;rows.append({'path':prefix+'/blog','status':status})
print(json.dumps({'status':'PASS','checks':len(rows),'rows':rows},ensure_ascii=False))
'''.replace('PORT',port)
 report=json.loads(cmd(['exec',C,'python3','-c',code]));(OUT/'links-http.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');print(json.dumps({'status':'PASS','checks':report['checks']}))
finally:
 cmd(['exec',C,'kill',pid]);(OUT/'links-server.log').write_text(cmd(['exec',C,'cat',log]));cmd(['exec',C,'rm','-f',log])
