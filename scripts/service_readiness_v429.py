#!/usr/bin/env python3
"""Fail-closed, machine-readable offline service readiness assessment."""
import json, subprocess, sys
from pathlib import Path
root=Path(__file__).resolve().parents[1]
out=root/'verification/v429';out.mkdir(parents=True,exist_ok=True)
p=subprocess.run(['php','tests/test_service_pipeline_v422.php'],cwd=root,capture_output=True,text=True,timeout=120)
try:
 data=json.loads(p.stdout)
except json.JSONDecodeError:
 data={}
required=('services','pipeline_validated','positive_pass','positive_uncovered','positive_failed','positive_blocked_env','negative_pass','negative_failed','oversize_pass','oversize_failed')
valid=p.returncode==0 and all(type(data.get(k)) is int and data[k]>=0 for k in required)
if valid:
 valid=(data['services']==35 and data['positive_pass']+data['positive_uncovered']+data['positive_failed']+data['positive_blocked_env']==35 and data['negative_pass']+data['negative_failed']==35 and data['oversize_pass']+data['oversize_failed']==35 and data['pipeline_validated']<=data['positive_pass'])
all_pass=valid and data['positive_pass']==35 and data['positive_blocked_env']==0 and data['positive_uncovered']==0 and data['positive_failed']==0 and data['negative_failed']==0 and data['oversize_failed']==0
report={'version':'v429','test_exit_code':p.returncode,'data_valid':valid,'service_gate':'PASS' if all_pass else 'BLOCKED' if valid and data['positive_blocked_env'] and not data['positive_failed'] else 'FAIL','production_ready':False,'pipeline':data,'stderr_tail':p.stderr[-1000:]}
(out/'service_readiness.json').write_text(json.dumps(report,indent=2,ensure_ascii=False)+'\n')
print(json.dumps(report,ensure_ascii=False,indent=2))
sys.exit(0 if valid and not data['positive_failed'] and not data['negative_failed'] and not data['oversize_failed'] else 1)
