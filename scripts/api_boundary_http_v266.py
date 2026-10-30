#!/usr/bin/env python3
"""Exercise unauthenticated API boundaries through a real local PHP HTTP server.
No XAMPP, MySQL or external providers. Does not claim authenticated coverage.
"""
import json, pathlib, socket, subprocess, sys, time, urllib.error, urllib.request
root=pathlib.Path(__file__).resolve().parents[1]
sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close()
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public')],cwd=root,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
cases=[('/page_check_enqueue.php','POST',401,'UNAUTHENTICATED'),('/page_check_enqueue.php','GET',405,'METHOD_NOT_ALLOWED'),('/seo_batch_enqueue.php','POST',401,'UNAUTHENTICATED'),('/seo_batch_enqueue.php','GET',405,'METHOD_NOT_ALLOWED'),('/action_progress.php','GET',401,'UNAUTHENTICATED'),('/page_check_history.php','GET',401,'UNAUTHENTICATED'),('/api/impact.php','GET',401,'UNAUTHENTICATED'),('/api/local_analyze.php','POST',401,'UNAUTHENTICATED')]
results=[]
try:
 for _ in range(40):
  if server.poll() is not None:raise RuntimeError('PHP server exited')
  try:
   with socket.create_connection(('127.0.0.1',port),timeout=.2):break
  except OSError:time.sleep(.1)
 for path,method,expected,err in cases:
  request=urllib.request.Request(f'http://127.0.0.1:{port}{path}',method=method)
  try:
   response=urllib.request.urlopen(request,timeout=5);status=response.status;body=response.read()
  except urllib.error.HTTPError as exc:status=exc.code;body=exc.read()
  try:payload=json.loads(body)
  except (ValueError,UnicodeError):payload={}
  actual=payload.get('error') if isinstance(payload,dict) else None
  passed=status==expected and (err is None or actual==err)
  results.append({'path':path,'method':method,'expected':expected,'status':status,'error':actual,'pass':passed})
finally:
 server.terminate()
 try:server.wait(timeout=3)
 except subprocess.TimeoutExpired:server.kill();server.wait()
for item in results:print('PASS' if item['pass'] else 'FAIL',item)
print('HTTP API boundary:',sum(item['pass'] for item in results),'/',len(cases))
sys.exit(0 if len(results)==len(cases) and all(item['pass'] for item in results) else 1)
