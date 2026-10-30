#!/usr/bin/env python3
"""Real unauthenticated HTTP checks, without MySQL/XAMPP/external services."""
import subprocess, socket, time, urllib.request, urllib.error, json, pathlib, sys
root=pathlib.Path(__file__).resolve().parents[1]
s=socket.socket();s.bind(('127.0.0.1',0));port=s.getsockname()[1];s.close()
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public')],cwd=root,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
checks=[]
try:
 for _ in range(50):
  if server.poll() is not None:raise RuntimeError('PHP server failed')
  try:
   with socket.create_connection(('127.0.0.1',port),timeout=.2):break
  except OSError:time.sleep(.1)
 for path,method,expected,error_expected in [('/api/impact.php','GET',401,'UNAUTHENTICATED'),('/api/impact.php?project_id=1&url_id=1','GET',401,'UNAUTHENTICATED'),('/api/impact.php','POST',405,'METHOD_NOT_ALLOWED'),('/api/local_analyze.php','POST',401,'UNAUTHENTICATED'),('/api/local_analyze.php','GET',405,'METHOD_NOT_ALLOWED')]:
  req=urllib.request.Request(f'http://127.0.0.1:{port}{path}',method=method)
  opener=urllib.request.build_opener(urllib.request.ProxyHandler({}))
  try:
   r=opener.open(req,timeout=5);status=r.status;body=r.read()
  except urllib.error.HTTPError as e:status=e.code;body=e.read()
  try:payload=json.loads(body)
  except ValueError:payload={}
  ok=status==expected and isinstance(payload,dict) and payload.get('error')==error_expected
  checks.append({'path':path,'method':method,'expected':expected,'status':status,'error':payload.get('error'),'pass':ok})
finally:
 server.terminate()
 try:server.wait(timeout=3)
 except subprocess.TimeoutExpired:server.kill();server.wait()
for c in checks:print('PASS' if c['pass'] else 'FAIL',c)
print('HTTP API auth:',sum(c['pass'] for c in checks),'/',len(checks))
sys.exit(0 if len(checks)==5 and all(c['pass'] for c in checks) else 1)
