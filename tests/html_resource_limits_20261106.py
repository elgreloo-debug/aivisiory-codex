"""Isolated PHP resource probes; measured bounds are test budgets, not a production SLA."""
import json,pathlib,resource,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[1];out=ROOT/'verification/html-hardening-2026-11-06/resource-limits.json'
if out.exists():raise RuntimeError('NEW_PROOF_REQUIRED')
def bound():resource.setrlimit(resource.RLIMIT_AS,(512*1024*1024,512*1024*1024))
rows=[];passed=True
for service in ['metadata','content']:
 for case in ['ascii-limit','unicode-limit','json-over','delimiter-limit','delimiter-over','excessive-depth']:
  try:
   p=subprocess.run(['php','-d','memory_limit=192M','-d','zend.exception_ignore_args=1','tests/support/HtmlLimitCase.php',case,service],cwd=ROOT,preexec_fn=bound,capture_output=True,text=True,timeout=20)
   row=json.loads(p.stdout);row['exit_code']=p.returncode;row['budget_pass']=p.returncode==0 and row['seconds']<20 and row['php_peak_bytes']<=192*1024*1024 and (row['rss_kib'] or 0)<512*1024;passed=passed and row['budget_pass']
  except (subprocess.TimeoutExpired,json.JSONDecodeError) as e:row={'case':case,'service':service,'status':'FAIL','error':type(e).__name__};passed=False
  rows.append(row)
out.parent.mkdir(parents=True,exist_ok=True);out.write_text(json.dumps({'status':'PASS' if passed else 'FAIL','scope':'Exact JSON/markup budgets, overflow and parser depth;12 fresh isolated child processes,192MiB PHP/512MiB address space/20s timeout per child. Not sustained load or a runtime SLA.','cases':rows},indent=2)+'\n')
print(json.dumps({'status':'PASS' if passed else 'FAIL','cases':len(rows),'max_seconds':max((r.get('seconds',0) for r in rows),default=0),'max_php_peak_bytes':max((r.get('php_peak_bytes',0) for r in rows),default=0)}));raise SystemExit(0 if passed else 1)
