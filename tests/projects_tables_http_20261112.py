"""Authenticated HTTP query wiring for projects; own disposable identity only."""
from pathlib import Path
import json,os,sys,secrets,subprocess
if not __debug__:raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_BLOG_PACKAGE_OUT','verification/blog-package-2026-11-12'))
if (OUT/'projects-auth-http.json').exists():raise ValueError('REFUSE_EXISTING_PROOF_OUTPUT')
ENV=os.environ.copy()
for k in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:ENV.pop(k,None)
D=['docker','--host=unix:///var/run/docker.sock'];C='aivisiory-audit-20261103-scheduler-1'
def cmd(args):
 r=subprocess.run(D+args,cwd=ROOT,env=ENV,text=True,capture_output=True,timeout=60)
 if r.returncode:raise RuntimeError(r.stderr[:300])
 return r.stdout.strip()
ids=None;pid=None
try:
 ids=json.loads(cmd(['exec','-e','AIVISIORY_DISPOSABLE_DB=YES',C,'php','tests/support/P0BrowserFixture.php','create']))
 port=cmd(['exec',C,'php','-r','$s=stream_socket_server("tcp://127.0.0.1:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);']);log='/tmp/qa-table-'+secrets.token_hex(8)+'.log'
 pid=cmd(['exec',C,'sh','-c','php -S 127.0.0.1:'+port+' -t public scripts/dev_router.php >'+log+' 2>&1 </dev/null & echo $!']);assert pid.isdigit()
 # Session value is passed in memory to the child and never printed or stored as evidence.
 code='''import http.client,json,time,urllib.parse
port=int(PORT);sid=SESSION;rows=[]
def get(query):
 c=http.client.HTTPConnection('127.0.0.1',port,timeout=10);c.request('GET','/aivisiory/api/tables/projects?'+urllib.parse.urlencode(query),headers={'Cookie':'PHPSESSID='+sid});r=c.getresponse();data=json.loads(r.read());c.close();return r.status,data
for _ in range(40):
 try:get({'q':'example'});break
 except OSError:time.sleep(.1)
for sort in ['newest','oldest','id_asc','id_desc','hostname_asc','hostname_desc']:
 status,a=get({'sort':sort,'q':'example','size':1,'page':1});assert status==200 and a['total']==2 and a['has_more'] and a['sort']==sort and a['q']=='example' and a['size']==1
 status,b=get({'sort':sort,'q':'example','size':1,'page':2});assert status==200 and not b['has_more'] and b['rows'][0]['id']!=a['rows'][0]['id']
 expected='large.example' if sort in ['oldest','id_asc','hostname_asc'] else 'second.example';assert a['rows'][0]['hostname']==expected,(sort,a)
 rows.append({'sort':sort,'two_pages':'PASS','filter_size_preserved':True,'order':'PASS'})
for q,expected in [({'sort':'DROP'},400),({'q[]':'x'},400),({'q':'я'*200},200),({'q':'я'*201},400),({'q':'example','tenant_id':999999,'user_id':999999},200)]:
 status,data=get(q);assert status==expected
 if 'tenant_id' in q:assert data['total']==2
 rows.append({'boundary':list(q),'status':status})
print(json.dumps({'status':'PASS','cases':rows,'checks':len(rows),'scope':'Authenticated synthetic identity,all project columns,q/size/page and injection boundaries;no credential values retained'}))
'''.replace('PORT',port).replace('SESSION',repr(ids['session']))
 result=json.loads(cmd(['exec',C,'python3','-c',code]));(OUT/'projects-auth-http.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps({'status':'PASS','checks':result['checks']}))
finally:
 if pid:cmd(['exec',C,'kill',pid]);(OUT/'projects-server.log').write_text(cmd(['exec',C,'cat',log]));cmd(['exec',C,'rm','-f',log])
 if ids:cmd(['exec','-e','AIVISIORY_DISPOSABLE_DB=YES',C,'php','tests/support/P0BrowserFixture.php','cleanup'])
