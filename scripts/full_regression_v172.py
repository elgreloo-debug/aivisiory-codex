#!/usr/bin/env python3
"""Run complete PHP suite and distinguish full, partial, and skipped execution."""
import subprocess,pathlib,json,collections,re,sys
root=pathlib.Path(__file__).resolve().parents[1]
results=[]
for f in sorted((root/'tests').glob('*.php')):
 try:
  p=subprocess.run(['php',str(f)],cwd=root,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,text=True,timeout=15)
  output=p.stdout.strip()
  lines=[x.strip() for x in output.splitlines() if x.strip()]
  # Some legacy scripts print SKIP and exit 0; that is NOT a passing test.
  if p.returncode==77 or (p.returncode==0 and lines and re.match(r'^SKIP\b',lines[0],re.I)):
   status='SKIP'
  elif p.returncode==0:
   status='PASS'
  else:
   status='FAIL'
  partial=bool(re.search(r'\bSKIPPED\b|\bSKIP\b',output,re.I)) and status=='PASS'
  if partial:status='PARTIAL'
  results.append({'test':f.name,'status':status,'partial_coverage':partial,'exit_code':p.returncode,'output':output[-1200:]})
 except subprocess.TimeoutExpired:
  results.append({'test':f.name,'status':'TIMEOUT','partial_coverage':False,'output':'Exceeded 15 seconds'})
lint=[]
for f in sorted(root.rglob('*.php')):
 p=subprocess.run(['php','-l',str(f)],stdout=subprocess.PIPE,stderr=subprocess.STDOUT,text=True)
 if p.returncode:lint.append({'file':str(f.relative_to(root)),'output':p.stdout.strip()})
extensions=subprocess.run(['php','-m'],capture_output=True,text=True).stdout.splitlines()
summary=dict(collections.Counter(x['status'] for x in results))
report={'version':'v172','suite_total':len(results),'summary':summary,'partial_pass_count':sum(x['status']=='PARTIAL' for x in results),'php_files_linted':len(list(root.rglob('*.php'))),'lint_errors':lint,'environment':{'php':subprocess.run(['php','-r','echo PHP_VERSION;'],capture_output=True,text=True).stdout,'extensions':extensions},'integration':{'mysql':'NOT_RUN','live_external_api':'NOT_RUN','browser':'NOT_RUN'},'cases':results}
(root/'FULL_TEST_REPORT_v172.json').write_text(json.dumps(report,indent=2,ensure_ascii=False),encoding='utf-8')
print('LINT',report['php_files_linted'],'errors',len(lint),'TEST',summary,'PARTIAL_PASS',report['partial_pass_count'])
for x in results:
 if x['status'] in ('FAIL','TIMEOUT'):print('FAILED',x['test'],x['output'][:250])
sys.exit(1 if lint or summary.get('FAIL',0) or summary.get('TIMEOUT',0) else 0)
