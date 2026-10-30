#!/usr/bin/env python3
"""Reproducible local audit; assertions enabled, no live providers, no DB auto-provisioning."""
import collections,json,pathlib,re,subprocess,sys,time
ROOT=pathlib.Path(__file__).resolve().parents[1]
out=ROOT/'audit/v276';out.mkdir(parents=True,exist_ok=True)
rows=[]
for f in sorted((ROOT/'tests').glob('*.php')):
 try:
  p=subprocess.run(['php','-d','zend.assertions=1','-d','assert.exception=1',str(f)],cwd=ROOT,text=True,capture_output=True,timeout=30)
  log=p.stdout+p.stderr;lines=log.strip().splitlines()
  skip=p.returncode==77 or bool(lines and re.match(r'^SKIP\b',lines[0],re.I))
  partial=bool(re.search(r'\b(?:live cURL SKIPPED)\b|^SKIP(?:PED)?\b',log,re.M))
  runtime_error=bool(re.search(r'(?:PHP )?(?:Warning|Fatal error|Parse error):',log))
  state='SKIP' if skip else 'FAIL' if p.returncode or runtime_error else 'PARTIAL' if partial else 'PASS'
  rows.append({'test':str(f.relative_to(ROOT)),'status':state,'exit_code':p.returncode,'output':log})
 except subprocess.TimeoutExpired:rows.append({'test':str(f.relative_to(ROOT)),'status':'FAIL','output':'TIMEOUT'})
lint=[]
for f in sorted(ROOT.rglob('*.php')):
 p=subprocess.run(['php','-l',str(f)],text=True,capture_output=True)
 if p.returncode:lint.append({'file':str(f.relative_to(ROOT)),'output':p.stdout+p.stderr})
report={'scope':'PHP standalone tests, not service E2E','assertions_enabled':True,'summary':dict(collections.Counter(x['status'] for x in rows)),'php_files_linted':len(list(ROOT.rglob('*.php'))),'lint_errors':lint,'cases':rows}
(out/'regression.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(report['summary'],'lint errors',len(lint))
for x in rows:
 if x['status']=='FAIL':print(x['test'],x['output'][-1000:])
sys.exit(bool(lint or report['summary'].get('FAIL')))
