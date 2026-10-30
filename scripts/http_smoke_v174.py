#!/usr/bin/env python3
"""Local loopback PHP HTTP smoke tests; no secrets, no DB writes, no external traffic."""
import json, os, pathlib, socket, subprocess, time, urllib.error, urllib.request
ROOT=pathlib.Path(__file__).resolve().parents[1]
AUDIT_REL=pathlib.Path(os.getenv('AIVISIORY_AUDIT_DIR','verification/v467'))
if AUDIT_REL.is_absolute() or '..' in AUDIT_REL.parts or not AUDIT_REL.parts or AUDIT_REL.parts[0]!='verification':raise SystemExit('AIVISIORY_AUDIT_DIR must stay under verification/')
AUDIT_DIR=ROOT/AUDIT_REL
AUDIT_DIR.mkdir(parents=True,exist_ok=True)
with socket.socket() as s:
 s.bind(('127.0.0.1',0)); port=s.getsockname()[1]
cmd=['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'public/router.php')]
p=subprocess.Popen(cmd,cwd=ROOT,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE)
results=[]
def check(path,expected,contains=None):
 try:
  with urllib.request.urlopen(f'http://127.0.0.1:{port}{path}',timeout=4) as response:
   status=response.status; body=response.read(1000000).decode('utf-8','replace'); headers=dict(response.headers)
 except urllib.error.HTTPError as e:
  status=e.code;body=e.read(1000000).decode('utf-8','replace');headers=dict(e.headers)
 except Exception as e:
  results.append({'path':path,'result':'FAIL','reason':type(e).__name__});return
 ok=status==expected and (contains is None or contains in body)
 results.append({'path':path,'result':'PASS' if ok else 'FAIL','status':status,'expected':expected,'body_marker_present':contains is None or contains in body,'content_type':headers.get('Content-Type','')})
try:
 for _ in range(40):
  if p.poll() is not None:break
  try:
   with socket.create_connection(('127.0.0.1',port),timeout=.2):break
  except OSError:time.sleep(.1)
 for lang in ['en','ru','ua']:
  check(f'/aivisiory/{lang}/',200,'AIVisiory')
  check(f'/aivisiory/{lang}/features',200,'AIVisiory')
 check('/aivisiory/en/features/competitor-analysis',200,'AIVisiory')
 check('/aivisiory/en/register',200,'Create an account')
 check('/aivisiory/does-not-exist',404)
finally:
 p.terminate()
 try:p.communicate(timeout=3)
 except subprocess.TimeoutExpired:p.kill();p.communicate()
report={'version':'v174','kind':'PHP built-in HTTP loopback smoke','database':'NOT_TESTED','external_api':'NOT_TESTED','results':results,'passed':sum(x['result']=='PASS' for x in results),'failed':sum(x['result']=='FAIL' for x in results)}
(AUDIT_DIR/'http_smoke_v174.json').write_text(json.dumps(report,ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps(report,ensure_ascii=False,indent=2))
raise SystemExit(1 if report['failed'] else 0)
