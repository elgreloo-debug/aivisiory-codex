#!/usr/bin/env python3
"""Run reproducible offline gates, without mislabeling partial/skip as full readiness."""
import subprocess, pathlib, json, sys
root=pathlib.Path(__file__).resolve().parents[1]
steps=[('php_regression',['python3','scripts/full_regression_v172.py']),('http_security',['python3','scripts/http_security_smoke_v250.py']),('public_render',['python3','scripts/public_render_audit_v248.py'])]
results=[]
for name,command in steps:
    p=subprocess.run(command,cwd=root,capture_output=True,text=True,timeout=240)
    results.append({'name':name,'return_code':p.returncode,'passed':p.returncode==0,'output':(p.stdout+p.stderr)[-1500:]})
    print(name,'PASS' if p.returncode==0 else 'FAIL',p.stdout.strip()[-240:])
reg=json.loads((root/'FULL_TEST_REPORT_v172.json').read_text())
report={'release':'v250','checks':results,'php_tests':reg['summary'],'php_lint_errors':len(reg['lint_errors']),'php_files_linted':reg['php_files_linted'],'offline_gate_pass':all(x['passed'] for x in results),'offline_ready':False,'offline_ready_reason':'Unexecuted PHP DOM positive tests, 6 partial and 7 skipped tests, and unverified authenticated/MySQL flows.','external_api_testing':'DEFERRED_BY_USER','mysql_testing':'DEFERRED_BY_USER'}
(root/'OFFLINE_GATE_v250.json').write_text(json.dumps(report,indent=2,ensure_ascii=False),encoding='utf-8')
sys.exit(0 if report['offline_gate_pass'] else 1)
