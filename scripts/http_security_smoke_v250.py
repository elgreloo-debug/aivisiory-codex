#!/usr/bin/env python3
"""Actual HTTP smoke tests against PHP's built-in server; no DB or external APIs."""
import subprocess, pathlib, socket, time, urllib.request, urllib.error, json, sys, os
root=pathlib.Path(__file__).resolve().parents[1]
audit_rel=pathlib.Path(os.getenv('AIVISIORY_AUDIT_DIR','verification/v467'))
if audit_rel.is_absolute() or '..' in audit_rel.parts or not audit_rel.parts or audit_rel.parts[0]!='verification':raise SystemExit('AIVISIORY_AUDIT_DIR must stay under verification/')
audit_dir=root/audit_rel;audit_dir.mkdir(parents=True,exist_ok=True)
sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close()
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public')],cwd=root,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE)
results=[]
def check(path,method,expected_status,expected_location=None):
    req=urllib.request.Request(f'http://127.0.0.1:{port}{path}',method=method)
    opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPHandler())
    # Suppress redirects: the login target is not needed for this assertion.
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self,*args,**kwargs):return None
    opener.add_handler(NoRedirect())
    try:
        r=opener.open(req,timeout=5);status=r.status;headers=r.headers;body=r.read(1024)
    except urllib.error.HTTPError as e:
        status=e.code;headers=e.headers;body=e.read(1024)
    ok=status==expected_status and (expected_location is None or headers.get('Location')==expected_location)
    results.append({'path':path,'method':method,'status':status,'expected':expected_status,'location':headers.get('Location'),'ok':ok,'body_preview':body.decode('utf-8','replace')[:100]})
try:
    for _ in range(40):
        if server.poll() is not None:raise RuntimeError('PHP server exited')
        try:
            with socket.create_connection(('127.0.0.1',port),timeout=.2):break
        except OSError:time.sleep(.1)
    else:raise RuntimeError('PHP server failed to start')
    check('/index.php','GET',303,'/aivisiory/login')
    check('/api/local_analyze.php','GET',405)
    check('/api/local_analyze.php','POST',401)
finally:
    server.terminate()
    try:server.communicate(timeout=3)
    except subprocess.TimeoutExpired:server.kill();server.communicate()
report={'checks':results,'pass':sum(x['ok'] for x in results),'fail':sum(not x['ok'] for x in results),'scope':'REAL_HTTP_UNAUTHENTICATED_ONLY','mysql':'NOT_TESTED','external_apis':'NOT_TESTED'}
(audit_dir/'http_security_smoke_v250.json').write_text(json.dumps(report,indent=2),encoding='utf-8')
for x in results:print(('PASS' if x['ok'] else 'FAIL'),x['method'],x['path'],x['status'],'expected',x['expected'])
sys.exit(0 if report['fail']==0 else 1)
