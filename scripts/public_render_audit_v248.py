#!/usr/bin/env python3
"""Test real PHP-rendered public page HTML without a web server, DB or external API."""
import json,pathlib,subprocess
from bs4 import BeautifulSoup
root=pathlib.Path(__file__).resolve().parents[1]
checks=[]
pages=list(json.loads((root/'content/public/pages.json').read_text()))
for lang in ('en','ru','ua'):
 for page in pages:
  code='$_GET=["page"=>"'+page+'","lang"=>"'+lang+'"]; include "'+str(root/'public/site-preview.php')+'";'
  run=subprocess.run(['php','-r',code],capture_output=True,text=True,timeout=15)
  soup=BeautifulSoup(run.stdout,'html.parser')
  result={'lang':lang,'page':page,'php_exit':run.returncode,'title':bool(soup.title and soup.title.get_text(strip=True)),'lang_attribute':soup.html.get('lang') if soup.html else None,'h1_count':len(soup.select('h1')),'body_length':len(soup.body.get_text(' ',strip=True)) if soup.body else 0,'error':run.stderr[-250:]}
  result['pass']=result['php_exit']==0 and result['title'] and result['lang_attribute']==lang and result['h1_count']>=1 and result['body_length']>100
  checks.append(result)
report={'scope':'PHP_RENDERED_HTML_STRUCTURE_ONLY_NOT_BROWSER_OR_BACKEND_E2E','passed':sum(c['pass'] for c in checks),'total':len(checks),'checks':checks}
(root/'PUBLIC_RENDER_AUDIT_v248.json').write_text(json.dumps(report,ensure_ascii=False,indent=2))
print('PHP PUBLIC RENDER',report['passed'],'/',report['total'])
for c in checks:
 if not c['pass']:print('FAILED',c)
if report['passed']!=report['total']:raise SystemExit(1)
