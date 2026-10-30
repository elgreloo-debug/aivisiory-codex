import subprocess,pathlib,json,time,collections
root=pathlib.Path(__file__).resolve().parent.parent; results=[]
for f in sorted((root/'tests').glob('*.php')):
 try:
  p=subprocess.run(['php',str(f)],cwd=root,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,text=True,timeout=5)
  out=p.stdout.strip()[-1200:]
  status='SKIP' if p.returncode==77 and out.upper().startswith('SKIP') else ('PASS' if p.returncode==0 else 'FAIL')
 except subprocess.TimeoutExpired:status='TIMEOUT';out='Exceeded 5s'
 results.append({'file':f.name,'status':status,'output':out})
lints=[]
for f in root.rglob('*.php'):
 p=subprocess.run(['php','-l',str(f)],capture_output=True,text=True)
 if p.returncode:lints.append({'file':str(f.relative_to(root)),'error':p.stdout+p.stderr})
summary=dict(collections.Counter(r['status'] for r in results))
report={'version':'v170','php_lint':{'total':len(list(root.rglob('*.php'))),'failures':lints},'test_suite':{'total':len(results),'summary':summary,'cases':results},'environment':{'php':subprocess.run(['php','-r','echo PHP_VERSION;'],capture_output=True,text=True).stdout,'extensions':subprocess.run(['php','-m'],capture_output=True,text=True).stdout.splitlines()},'live_mysql_e2e':'NOT_RUN','live_external_apis':'NOT_RUN','browser_e2e':'NOT_RUN'}
(root/'FULL_TEST_REPORT_v170.json').write_text(json.dumps(report,ensure_ascii=False,indent=2))
print('LINT',report['php_lint']['total'],len(lints),'TESTS',summary)
for r in results:
 if r['status'] in ('FAIL','TIMEOUT'):print(r['file'],r['status'],r['output'][:180].replace('\n',' '))
