"""Run on migrated disposable MySQL with Playwright, pdftotext, PHP_BIN and CHROME_BIN."""
import json, os, socket, subprocess, tempfile, time
from pathlib import Path
from http.server import BaseHTTPRequestHandler, HTTPServer
from threading import Thread

class Origin(BaseHTTPRequestHandler):
 def do_GET(self):
  code=int(self.path[1:]) if self.path in ('/404','/500','/200') else 400
  self.send_response(code)
  self.send_header('Content-Type','text/html')
  self.end_headers()
  self.wfile.write(b'<html><body><h1>Local check</h1></body></html>' if code==200 else b'PRIVATE_ERROR_BODY')

from playwright.sync_api import sync_playwright

def test_pages(base,seed):
 with sync_playwright() as p:
  b=p.chromium.launch(executable_path=os.getenv('CHROME_BIN'),args=['--disable-dev-shm-usage'])
  c=b.new_context()
  c.add_cookies([dict(name='PHPSESSID',value=seed['cookie'],url=base)])
  page=c.new_page()
  errors=[]
  page.on('pageerror',lambda e: errors.append(str(e)))
  page.on('response',lambda r: errors.append((r.status,r.url[:110])) if r.status>=400 else None)
  page.set_default_timeout(3500)
  for lang,marker in [('en','HTTP status'),('ru','Статус HTTP'),('ua','Статус HTTP')]:
   dashboard=page.goto(base+'/aivisiory/dashboard?project_id='+str(seed['project'])+'&lang='+('uk' if lang=='ua' else lang))
   assert dashboard.status==200,dashboard.status
   assert page.locator('a[href*="seo-action-workspace"]').count()>=1
   links=page.locator('a[href*="seo-action-workspace"]').evaluate_all('(nodes)=>nodes.map(n=>n.href)')
   for i,id in enumerate(seed['ids']):
    path=f"/aivisiory/seo-action-workspace?project_id={seed['project']}&url_id={seed['urlId']}&check_id={id}&lang={lang}"
    target=next((link for link in links if 'check_id='+str(id)+'&' in link),None)
    assert target, (id,links)
    page.goto(target if lang!='ua' else base+path)
    panel=page.locator('#a01')
    panel.wait_for()
    anchor=panel.locator('a')
    anchor.focus()
    page.keyboard.press('Shift+Tab')
    page.keyboard.press('Tab')
    assert anchor.evaluate('(a)=>document.activeElement===a')
    assert 'heading' in panel.aria_snapshot() and 'link' in panel.aria_snapshot()
    page.set_viewport_size({'width':375,'height':800})
    assert panel.evaluate('(e)=>e.scrollWidth<=e.clientWidth+1')
    page.set_viewport_size({'width':1280,'height':900})
    lines=panel.inner_text().splitlines()
    assert marker in lines[0],lines
    link=panel.locator('a').get_attribute('href')
    response=c.request.get(base+link)
    assert response.status==200 and response.body().startswith(b'%PDF'),response.status
    Path(os.environ['A01_TEST_OUTPUT'],f'a01-{lang}-{i}.pdf').write_bytes(response.body())
    pdf=subprocess.run(['pdftotext','-','-'],input=response.body(),capture_output=True,check=True).stdout.decode()
    for line in lines[:-1]:
     assert line in pdf,(line,pdf[:410])
    if i==2: assert 'HTTP 200' not in pdf and '2026-01-03' not in pdf
    else: assert ['HTTP 404','HTTP 500','','HTTP 200'][i] in pdf and seed['times'][i] in pdf
    assert c.request.get(base+link.replace("url_id="+str(seed["urlId"]),"url_id=99999999")).status==403
    anonymous=b.new_context()
    assert anonymous.request.get(base+link).status in [401,403]
    anonymous.close()
    assert not errors,errors
    assert page.locator('#overview').is_visible()
    state={'en':['Historical analysis','Latest saved analysis'],
           'ru':['Архивный анализ','Последний сохранённый анализ'],
           'ua':['Архівний аналіз','Останній збережений аналіз']}
    assert state[lang][int(i==3)] in lines
    print(lang,i,'PASS')
  b.close()

if __name__=='__main__':
 os.chdir(Path(__file__).resolve().parents[2])
 with tempfile.TemporaryDirectory() as directory:
  router=Path(directory)/'route.php'
  router.write_text('''<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(preg_match('~^/aivisiory/assets/((?:css/|js/)?[a-zA-Z0-9_-]+[.](css|js|svg))$~D',$path,$m)){
 $file=getcwd().'/public/assets/'.$m[1];
 if(!is_file($file)){http_response_code(404);exit;}
 header('Content-Type: '.['css'=>'text/css','js'=>'application/javascript','svg'=>'image/svg+xml'][$m[2]]);
 readfile($file);exit;
}
$routes=['/aivisiory/seo-action-workspace'=>'seo_action_workspace.php','/aivisiory/action-progress'=>'action_progress.php','/aivisiory/dashboard'=>'index.php'];
$r=$routes[parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)]??null;
if(!$r){http_response_code(404);exit;}
require getcwd().'/public/'.$r;
''')
  with socket.socket() as probe:
   probe.bind(('127.0.0.1',0))
   addr=probe.getsockname()
  host='127.0.0.1:'+str(addr[1])
  php=[os.getenv('PHP_BIN','php'),'-d','display_errors=0','-d','session.save_path='+directory]
  os.environ['A01_TEST_OUTPUT']=directory
  origin=HTTPServer(('127.0.0.1',0),Origin)
  os.environ['A01_ORIGIN_PORT']=str(origin.server_port)
  Thread(target=origin.serve_forever,daemon=True).start()
  with subprocess.Popen(php+['tests/integration/a01_browser_fixture.php'],stdin=subprocess.PIPE,stdout=subprocess.PIPE) as fixture:
   try:
    seed=json.loads(fixture.stdout.readline())
    server=subprocess.Popen(php+['-S',host,str(router)])
    try:
     for _ in range(60):
      if server.poll() is not None: raise RuntimeError('PHP server stopped')
      with socket.socket() as probe:
       if probe.connect_ex(addr)==0: break
      time.sleep(.05)
     else: raise RuntimeError('PHP server timeout')
     test_pages('http://'+host,seed)
     files=sorted(Path(directory).glob('*.pdf'))
     assert len(files)==21
     for pdf in Path(directory).glob('page-*.pdf'):
      content=subprocess.check_output(['pdftotext',str(pdf),'-']).decode()
      assert 'A01 · HTTP '+pdf.stem.split('-')[-1] in content
     if os.getenv('VERAPDF_BIN'):
      raw=subprocess.check_output([os.environ['VERAPDF_BIN'],'-f','ua1','--format','json',*map(str,files)])
      jobs=json.loads(raw)['report']['jobs']
      assert len(jobs)==21 and all(j['validationResult'][0]['compliant'] for j in jobs)
      print('PDF/UA-1 machine checks PASS',len(jobs))
    finally:
     server.terminate()
     server.wait(timeout=10)
   finally:
    origin.shutdown()
    origin.server_close()
    fixture.stdin.close()
    if fixture.wait(timeout=15)!=0: raise RuntimeError('Fixture setup or cleanup failed')
