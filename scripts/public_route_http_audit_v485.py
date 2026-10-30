#!/usr/bin/env python3
"""Enumerate configured static public routes in EN/RU/UA over local PHP HTTP."""
from __future__ import annotations
import json, os, pathlib, socket, subprocess, time, urllib.error, urllib.request
ROOT=pathlib.Path(__file__).resolve().parents[1]
OUT=pathlib.Path(os.getenv('AIVISIORY_PUBLIC_ROUTE_AUDIT_OUT', str(ROOT/'verification/v485/public_route_http_audit.json')))
OUT.parent.mkdir(parents=True,exist_ok=True)
with socket.socket() as sock:
    sock.bind(('127.0.0.1',0)); port=sock.getsockname()[1]
proc=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'public/router.php')],cwd=ROOT,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE)
rows=[]
try:
    for _ in range(50):
        if proc.poll() is not None: break
        try:
            with socket.create_connection(('127.0.0.1',port),timeout=.2): break
        except OSError: time.sleep(.1)
    for route in json.loads((ROOT/'config/routes.json').read_text(encoding='utf-8')):
        if route.get('zone')!='public' or '{slug}' in route.get('path',''): continue
        langs=['en','ru','ua'] if '{lang}' in route['path'] else ['']
        for lang in langs:
            path=route['path'].replace('{lang}',lang).replace('//','/')
            path='/aivisiory'+path
            try:
                with urllib.request.urlopen(f'http://127.0.0.1:{port}{path}',timeout=5) as res:
                    status=res.status; body=res.read(1_000_000).decode('utf-8','replace')
            except urllib.error.HTTPError as exc:
                status=exc.code; body=exc.read(1_000_000).decode('utf-8','replace')
            except Exception as exc:
                status=0; body=''; error=type(exc).__name__
            else: error=None
            if route['id']=='blog' and status==503 and 'Blog temporarily unavailable' in body:
                result='ENV_BLOCKED'
            else:
                good=200<=status<300 and '<title' in body.lower() and '<h1' in body.lower()
                if lang:
                    expected_html_lang='uk' if lang=='ua' else lang
                    good=good and f'<html lang="{expected_html_lang}"' in body.lower()
                faq_link=(f'href="/aivisiory/{lang}/faq"' in body.lower()) if lang and route['id'] not in ['registration'] else None
                if faq_link is False: good=False
                result='PASS' if good else 'FAIL'
            if route['id']=='blog' and status==503 and 'Blog temporarily unavailable' in body: faq_link=None
            rows.append({'route_id':route['id'],'lang':lang or None,'path':path,'status':status,'result':result,'title_present':'<title' in body.lower(),'h1_present':'<h1' in body.lower(),'faq_link_present':faq_link,'error':error})
finally:
    proc.terminate()
    try: proc.communicate(timeout=3)
    except subprocess.TimeoutExpired: proc.kill(); proc.communicate()
database='DISPOSABLE_MYSQL' if os.getenv('AIVISIORY_PUBLIC_ROUTE_DB_TESTED')=='YES' else 'NOT_TESTED'
summary={'version':os.getenv('AIVISIORY_AUDIT_VERSION','v485'),'kind':'local PHP HTTP configured static public route audit','scope':'all static public routes; each localized route tested for EN/RU/UA; dynamic blog article excluded','database':database,'results':rows,'counts':{k:sum(r['result']==k for r in rows) for k in ['PASS','FAIL','ENV_BLOCKED']}}
OUT.write_text(json.dumps(summary,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'counts':summary['counts'],'total':len(rows),'failed':[r for r in rows if r['result']=='FAIL'],'blocked':[r for r in rows if r['result']=='ENV_BLOCKED']},ensure_ascii=False,indent=2))
raise SystemExit(1 if summary['counts']['FAIL'] else 0)
