#!/usr/bin/env python3
import pathlib,subprocess,json
r=pathlib.Path(__file__).resolve().parents[1];o=r/'verification/v515'
old=json.loads((o/'gates.json').read_text())
if not (o/'gates-before-test-correction.json').exists():(o/'gates-before-test-correction.json').write_text(json.dumps(old,indent=2))
results=[]
for name,command in [('paid-workflow-final',['php','tests/integration/paid_workflow_v515.php']),('factor-roundtrip-final',['php','tests/integration/factor_persistence_v513.php']),('static-final',['python3','scripts/verify_release_v515.py'])]:
 history=r/'verification/v513/factor-runtime-roundtrip.json';before=history.read_bytes() if name=='factor-roundtrip-final' else None
 p=subprocess.run(command,cwd=r,capture_output=True,text=True,timeout=180);(o/(name+'.log')).write_text(p.stdout+p.stderr);results.append({'name':name,'command':command,'exit_code':p.returncode});print(name,p.returncode,flush=True)
 if before is not None:(o/'factor-runtime-roundtrip.json').write_bytes(history.read_bytes());history.write_bytes(before)
 if name=='paid-workflow-final' and p.returncode==0:
  for item in old:
   if item['command']==command:item['exit_code']=0;item['corrective_evidence']=name+'.log'
(o/'gates.json').write_text(json.dumps(old,indent=2));(o/'final-checks.json').write_text(json.dumps(results,indent=2));raise SystemExit(any(x['exit_code'] for x in results))
