"""Real loopback HTTP + PHP cURL through explicitly test-only transport; no public DNS/TLS claim."""
import http.server,threading,subprocess,tempfile,os,pathlib,json,time
ROOT=pathlib.Path(__file__).resolve().parents[2]
class Handler(http.server.BaseHTTPRequestHandler):
 def log_message(self,*a):pass
 def do_GET(self):
  p=self.path
  if p=='/slow':time.sleep(.5)
  status=302 if p in ['/start','/loop','/private','/duplicate'] else int(p[1:]) if p in ['/404','/500'] else 200
  self.send_response(status)
  if p in ['/start','/loop','/private','/duplicate']:
   self.send_header('Location',{'/start':'/end','/loop':'/loop','/private':'http://127.0.0.1/admin','/duplicate':'/end'}[p])
   if p=='/duplicate':self.send_header('Location','/other')
  self.end_headers()
  body=b'x'*4096 if p=='/large' else b'User-agent: *\nDisallow: /blocked\n' if p=='/robots.txt' else b'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://fixture.example/end</loc></url></urlset>' if p=='/sitemap.xml' else b'<html><title>Fixture</title></html>'
  try:self.wfile.write(body)
  except (BrokenPipeError,ConnectionResetError):pass
server=http.server.ThreadingHTTPServer(('127.0.0.1',0),Handler);threading.Thread(target=server.serve_forever,daemon=True).start()
php=r'''<?php
require_once __ROOT__.'/src/Crawl/HttpInspector.php';
require_once __ROOT__.'/tests/support/loopback_transport_v273.php';
use AIVisiory\Crawl\HttpInspector;
$n=0;function check273($v,$label){global $n;if(!$v)throw new RuntimeException($label);$n++;}
$t=new LoopbackTransport273(__PORT__);$i=new HttpInspector($t);
$r=$i->chain('https://fixture.example/start');check273($r['state']==='COMPLETE'&&count($r['hops'])===2,'relative redirect actual HTTP');
foreach([404,500] as $s){$r=$i->chain('https://fixture.example/'.$s);check273($r['response']['status']===$s&&$r['state']==='COMPLETE','error status preserved');}
check273($i->chain('https://fixture.example/loop')['state']==='LOOP','loop bounded');
check273($i->chain('https://fixture.example/duplicate')['state']==='INVALID_LOCATION','ambiguous location');
$before=count($t->calls);try{$i->chain('https://fixture.example/private');throw new LogicException('UNBLOCKED');}catch(InvalidArgumentException $e){check273(count($t->calls)===$before+1,'private redirect not requested');}
foreach([['large',100,'HTTP_RESPONSE_LIMIT'],['slow',1000,'HTTP_TIMEOUT']] as [$p,$max,$error]){try{$i->chain('https://fixture.example/'.$p,$max);throw new LogicException('UNBOUNDED');}catch(RuntimeException $e){check273($e->getMessage()===$error,$p.' bounded');}}
$r=$i->capture('https://fixture.example/end');check273($r['source']==='CONTROLLED_HTTP_TEST','honest test source');check273($r['errors']===[],'capture no errors');check273(str_contains($r['robots']['response']['body'],'Disallow'),'real robots body');check273(str_contains($r['sitemap']['response']['body'],'urlset'),'real XML body');
echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'loopback HTTP + PHP cURL; production public DNS/TLS not exercised']);
'''.replace('__ROOT__',repr(str(ROOT))).replace('__PORT__',str(server.server_port))
try:
 with tempfile.NamedTemporaryFile('w',suffix='.php') as f:
  f.write(php);f.flush();p=subprocess.run(['php',f.name],cwd=ROOT,text=True,capture_output=True,timeout=20)
 result=json.loads(p.stdout) if p.returncode==0 else {'status':'FAIL','exit_code':p.returncode,'output':p.stdout+p.stderr}
 out=ROOT/'audit/v273';out.mkdir(parents=True,exist_ok=True);(out/'http_capture.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(p.returncode)
finally:server.shutdown();server.server_close()
