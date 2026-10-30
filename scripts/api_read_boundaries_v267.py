#!/usr/bin/env python3
"""Real unauthenticated HTTP assertions for three protected read APIs."""
import json,pathlib,socket,subprocess,time,urllib.error,urllib.request,sys
root=pathlib.Path(__file__).resolve().parents[1]
s=socket.socket();s.bind(('127.0.0.1',0));port=s.getsockname()[1];s.close()
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public')],cwd=root,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
paths=['/page_check_job.php','/seo_queue_summary.php','/page_check_diff.php']
checks=[]
try:
 for _ in range(50):
  if server.poll() is not None:raise RuntimeError('PHP server exited')
  try:
   with socket.create_connection(('127.0.0.1',port),timeout=.2):break
  except OSError:time.sleep(.1)
 for path in paths:
  for method,expected,error in [('GET',401,'UNAUTHENTICATED'),('POST',405,'METHOD_NOT_ALLOWED')]:
   req=urllib.request.Request(f'http://127.0.0.1:{port}{path}?project_id=1&job_id=1&url_id=1',method=method)
   try:
    with urllib.request.urlopen(req,timeout=5) as response:status=response.status;body=response.read()
   except urllib.error.HTTPError as e:status=e.code;body=e.read()
   try:actual=json.loads(body).get('error')
   except Exception:actual=None
   ok=status==expected and actual==error
   checks.append({'path':path,'method':method,'status':status,'expected':expected,'error':actual,'pass':ok})
finally:
 server.terminate()
 try:server.wait(timeout=3)
 except subprocess.TimeoutExpired:server.kill();server.wait()
for c in checks:print('PASS' if c['pass'] else 'FAIL',c)
(root/'API_READ_BOUNDARIES_v267.json').write_text(json.dumps(checks,indent=2))
print('API read boundaries:',sum(x['pass'] for x in checks),'/',len(checks))
sys.exit(0 if len(checks)==6 and all(x['pass'] for x in checks) else 1)
