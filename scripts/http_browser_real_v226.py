#!/usr/bin/env python3
"""Launch real PHP server and Chromium against actual public routes (unauthenticated security checks)."""
import contextlib,json,os,socket,subprocess,time,urllib.request,urllib.error
from pathlib import Path
root=Path(__file__).resolve().parents[1]
with socket.socket() as s:
 s.bind(('127.0.0.1',0)); port=s.getsockname()[1]
base=f'http://127.0.0.1:{port}'
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public')],cwd=root,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE)
results=[]
def check(label,condition,detail=''):
 results.append({'test':label,'pass':bool(condition),'detail':str(detail)[:160]})
try:
 for _ in range(35):
  try:
   urllib.request.urlopen(base+'/seo_action_workspace.php',timeout=1)
   break
  except urllib.error.HTTPError:break
  except Exception:time.sleep(.1)
 paths=['/seo_action_workspace.php','/project_effectiveness.php','/action_progress.php']
 for path in paths:
  try:
   with urllib.request.urlopen(base+path,timeout=4) as r: status=r.status; body=r.read().decode('utf-8','replace'); headers=r.headers
  except urllib.error.HTTPError as e:
   status=e.code;body=e.read().decode('utf-8','replace');headers=e.headers
  check('HTTP auth gate '+path,status in (401,403),status)
  check('no private content '+path,'<h1>SEO' not in body and 'wallet balance' not in body.lower())
 try:
  from playwright.sync_api import sync_playwright
  with sync_playwright() as p:
   browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--no-proxy-server'])
   for width in (390,768,1280):
    page=browser.new_page(viewport={'width':width,'height':800})
    # Browser network is administratively blocked; fulfill request with the real
    # PHP server response (same URL/status/body), not an invented HTML fixture.
    def from_real_php(route):
     try:
      with urllib.request.urlopen(route.request.url,timeout=4) as rr: code=rr.status; content=rr.read(); headers=dict(rr.headers.items())
     except urllib.error.HTTPError as err: code=err.code; content=err.read(); headers=dict(err.headers.items())
     route.fulfill(status=code,body=content,headers={k:v for k,v in headers.items() if k.lower() not in ('content-encoding','transfer-encoding','content-length')})
    page.route('**/*',from_real_php)
    try:
     response=page.goto(base+'/seo_action_workspace.php',wait_until='domcontentloaded',timeout=8000)
     status=response.status if response else 0
     check('actual Chromium auth '+str(width),status in (401,403),status)
     check('no workspace for guest '+str(width),not page.locator('#project-progress').count())
    except Exception as e:check('actual Chromium auth '+str(width),False,type(e).__name__+': '+str(e)[:100])
    finally:page.close()
   browser.close()
 except ImportError:check('Chromium installed',False,'playwright missing')
finally:
 server.terminate()
 try:server.wait(timeout=4)
 except subprocess.TimeoutExpired:server.kill()
print(json.dumps({'scope':'actual PHP server / actual routes / guest only','results':results,'passed':sum(x['pass'] for x in results),'total':len(results)},ensure_ascii=False))
raise SystemExit(0 if all(x['pass'] for x in results) else 1)
