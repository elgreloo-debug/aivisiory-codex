"""Real local cURL transfer limits, including a response without Content-Length; no providers."""
import http.server,threading,subprocess,json,pathlib
r=pathlib.Path(__file__).resolve().parents[2]
class Handler(http.server.BaseHTTPRequestHandler):
 def log_message(self,*a):pass
 def do_GET(self):
  self.send_response(200);self.end_headers()
  try:self.wfile.write(b'x'*(100 if self.path=='/small' else 3*1024*1024))
  except (BrokenPipeError,ConnectionResetError):pass
s=http.server.ThreadingHTTPServer(('127.0.0.1',0),Handler);threading.Thread(target=s.serve_forever,daemon=True).start()
code=r'''<?php
require 'src/Http/BoundedResponse.php';
$results=[];foreach(['small','large'] as $path){$c=curl_init('http://127.0.0.1:PORT/'.$path);curl_setopt($c,CURLOPT_TIMEOUT,5);$v=\AIVisiory\Http\BoundedResponse::execute($c,1024);curl_close($c);$results[$path]=['ok'=>$v['ok'],'overflow'=>$v['overflow'],'bytes'=>strlen($v['body'])];}
if(!$results['small']['ok']||$results['small']['bytes']!==100||$results['large']['ok']||!$results['large']['overflow']||$results['large']['bytes']>1024)throw new RuntimeException('RESPONSE_LIMIT_FAILED');echo json_encode($results);
'''.replace('PORT',str(s.server_port))
try:
 p=subprocess.run(['php'],input=code,cwd=r,capture_output=True,text=True,timeout=15)
 if p.returncode:raise RuntimeError('Local HTTP transfer test failed: '+p.stderr[-300:])
 out=r/'verification/v514';out.mkdir(exist_ok=True);(out/'bounded-http.json').write_text(json.dumps({'scope':'Actual loopback HTTP/cURL; no external provider calls','results':json.loads(p.stdout)},indent=2));print(p.stdout)
finally:s.shutdown();s.server_close()
