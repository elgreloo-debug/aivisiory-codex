#!/usr/bin/env python3
"""Current reproducible offline quality gate; never equates skipped checks with readiness."""
import json
import pathlib
import subprocess
import sys

root=pathlib.Path(__file__).resolve().parents[1]
steps=[
 ('php_regression',['python3','scripts/full_regression_v172.py']),
 ('http_security',['python3','scripts/http_security_smoke_v250.py']),
 ('public_render',['python3','scripts/public_render_audit_v248.py']),
 ('static_public',['python3','scripts/consolidated_quality_v247.py']),
]
results=[]
for name,cmd in steps:
 try:
  p=subprocess.run(cmd,cwd=root,capture_output=True,text=True,timeout=240)
  result={'name':name,'status':'PASS' if p.returncode==0 else 'FAIL','return_code':p.returncode,'output':(p.stdout+p.stderr)[-1800:]}
 except subprocess.TimeoutExpired:
  result={'name':name,'status':'TIMEOUT','return_code':None,'output':'Step exceeded 240 seconds'}
 results.append(result)
 print(name,result['status'],flush=True)
summary={}
report_file=root/'FULL_TEST_REPORT_v172.json'
if report_file.exists():
 reg=json.loads(report_file.read_text())
 summary=reg.get('summary',{})
report={'release':'v254','checks':results,'php_tests':summary,'gate_pass':all(x['status']=='PASS' for x in results),'production_ready':False,'readiness_blockers':['PHP DOM functional tests not executed in this runtime','Authenticated tenant, MySQL and billing integration not verified','External provider API integration deferred by user','Real application browser E2E not verified'],'external_api_testing':'DEFERRED_BY_USER'}
(root/'OFFLINE_GATE_v254.json').write_text(json.dumps(report,indent=2,ensure_ascii=False),encoding='utf-8')
sys.exit(0 if report['gate_pass'] else 1)
