"""Actual draft CLI idempotency, protected rows, bad file/arguments; own MySQL records."""
from pathlib import Path
import os,sys,json,secrets,subprocess
if not __debug__:raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_BLOG_CLI_OUT','verification/blog-seo-import-2026-11-12/cli'))
if any(OUT.iterdir()):raise ValueError('NEW_PROOF_REQUIRED')
ENV=os.environ.copy()
for k in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:ENV.pop(k,None)
D=['docker','--host=unix:///var/run/docker.sock'];C='aivisiory-audit-20261103-scheduler-1';tag='qa-import-'+secrets.token_hex(8);file='/tmp/'+tag+'.json';checks=[]
def cmd(args,ok=True):
 r=subprocess.run(D+['exec',C]+args,cwd=ROOT,env=ENV,capture_output=True,text=True,timeout=30)
 if ok and r.returncode:raise RuntimeError(r.stderr[:500])
 return r

def php(code):return cmd(['php','-r','require "src/Db.php";if(!str_contains((string)getenv("AIVISIORY_DSN"),"dbname=aivisiory_integration_test;"))exit(77);$db=AIVisiory\\Infrastructure\\Db::connect();'+code,tag]).stdout.strip()
def snapshot():return json.loads(php('$q=$db->prepare("SELECT id,translation_group,locale,slug,title,meta_description,body_html,editorial_status,published_at,updated_at FROM blog_posts WHERE source_version=? ORDER BY id");$q->execute([$argv[1]]);echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));'))
def write(items):cmd(['python3','-c','from pathlib import Path;Path('+repr(file)+').write_text('+repr(json.dumps(items,ensure_ascii=False))+')'])
def check(name,ok):
 assert ok,name
 checks.append(name)
base={'translation_group':tag,'locale':'en','slug':tag+'-en','title':'Example title','meta_description':'Example description','body_html':'<p>Draft fixture only</p>','source_version':tag}
try:
 write([base,{**base,'locale':'ru','slug':tag+'-ru'}]);r=cmd(['php','scripts/seed_blog_drafts.php','--file',file]);before=snapshot();check('first CLI imports drafts only',len(before)==2 and all(x['editorial_status']=='draft' and x['published_at'] is None for x in before))
 cmd(['php','scripts/seed_blog_drafts.php','--file='+file]);check('repeat CLI retains exact rows and IDs',snapshot()==before)
 php('$db->prepare("UPDATE blog_posts SET editorial_status=\'approved\',published_at=\'2020-01-01 00:00:00\' WHERE source_version=? AND locale=\'en\'")->execute([$argv[1]]);');approved=snapshot()[0]
 write([{**base,'title':'Changed'},{**base,'locale':'ru','slug':tag+'-ru','title':'Changed'}]);cmd(['php','scripts/seed_blog_drafts.php','--file',file]);rows=snapshot();check('approved unchanged through CLI',rows[0]==approved);check('draft updates through CLI',rows[1]['title']=='Changed')
 stable=rows;write([{**base,'locale':'ru','slug':tag+'-ru','title':'Should not persist'},{**base,'locale':'uk','slug':'../bad'}]);r=cmd(['php','scripts/seed_blog_drafts.php','--file',file],ok=False);check('invalid later entry rejects full import',r.returncode!=0 and snapshot()==stable)
 cmd(['python3','-c','from pathlib import Path;p=Path('+repr(file)+');f=p.open("wb");f.seek(16777216);f.write(b"x");f.close()']);r=cmd(['php','scripts/seed_blog_drafts.php','--file',file],ok=False);check('oversized file rejected before writes',r.returncode!=0 and 'BLOG_IMPORT_FILE_LIMIT' in r.stderr and snapshot()==stable)
 for args in [['--file'],['--file='],['--unknown'],['--file','--unknown']]:
  r=cmd(['php','scripts/seed_blog_drafts.php']+args,ok=False);check('invalid args '+str(args),r.returncode!=0 and 'INVALID_BLOG_IMPORT_ARGUMENTS' in r.stderr and snapshot()==stable)
 (OUT/'report.json').write_text(json.dumps({'status':'PASS','checks':checks,'count':len(checks),'scope':'Actual CLI+disposable MySQL; original corpus not imported,published rows were synthetic only'},indent=2)+'\n');print(json.dumps({'status':'PASS','checks':len(checks)}))
finally:
 php('$db->prepare("DELETE FROM blog_posts WHERE source_version=?")->execute([$argv[1]]);');cmd(['rm','-f',file])
