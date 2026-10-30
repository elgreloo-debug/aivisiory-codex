#!/usr/bin/env python3
"""Offline source-level risk inventory. Never equate keyword matches with runtime assurance."""
from pathlib import Path
import json,re,hashlib,subprocess
root=Path(__file__).resolve().parents[1]
files=[p for p in root.rglob('*.php') if 'verification' not in p.parts]
checks={}
checks['mandatory_prompt_sha256']=hashlib.sha256((root/'docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt').read_bytes()).hexdigest()=='e4b9b25fc3a2ded36ef3e25797e67e46241d4ce96253c232c0343f7d34e858dc'
checks['wallet_audit_strict_validation']='integerField' in (root/'src/Finance/WalletIntegrityAudit.php').read_text()
checks['wallet_has_transaction_boundaries']=all(s in (root/'src/Finance/WalletIntegrityAudit.php').read_text() for s in ('beginTransaction','commit()','rollBack()'))
checks['localization_directory_exists']=(root/'content/public').is_dir()
checks['service_registry_exists']=any(p.is_file() for p in [root/'config/service_execution_contracts_v42.json'])
checks['approved_design_prototype_in_archive']=any('v8_13' in p.name.lower() or 'v8.13' in p.name.lower() for p in root.rglob('*') if p.is_file())
# Risk signals are for manual inspection, not confirmed vulnerabilities.
risk_patterns={'direct_sql_interpolation':r'(?i)(?:query|exec)\s*\(\s*["\'](?:SELECT|UPDATE|DELETE|INSERT)[^"\']*\$', 'raw_output_echo':r'(?m)\becho\s+\$_(?:GET|POST|REQUEST)\b', 'unrestricted_unserialize':r'\bunserialize\s*\(', 'shell_execution':r'\b(?:shell_exec|passthru|system|proc_open)\s*\('}
findings={}
for name,pat in risk_patterns.items():
 matches=[]
 for p in files:
  data=p.read_text(errors='replace')
  for m in list(re.finditer(pat,data))[:10]:
   matches.append({'file':str(p.relative_to(root)),'line':data.count('\n',0,m.start())+1})
 findings[name]=matches[:100]
# Scope: only self-contained tests, not integration/API/browser.
tests=['tests/test_wallet_audit_cast_guard_v443.php','tests/test_wallet_adversarial_v418.php','tests/test_project_link_security_v397.php','tests/test_offline_factor_chain_v441.php','tests/test_autonomous_finance_regression_v437.php']
results={}
for t in tests:
 try:
  p=subprocess.run(['php',t],cwd=root,text=True,capture_output=True,timeout=35)
  results[t]={'status':'PASS' if p.returncode==0 else 'FAIL','returncode':p.returncode,'stdout':p.stdout[-1200:],'stderr':p.stderr[-500:]}
 except (OSError,subprocess.TimeoutExpired) as e:results[t]={'status':'BLOCKED','reason':str(e)}
report={'scope':'offline source inspection and selected local tests','checks':checks,'risk_signals_not_confirmed_vulnerabilities':findings,'tests':results,'limitations':['No MySQL concurrency, HTTP auth, browser, real API or payment testing','Factor registry is not proof of end-to-end implementation','V8.13 visual parity requires approved reference file and browser'],'gate_pass':all(v for k,v in checks.items() if k!='approved_design_prototype_in_archive') and all(v.get('status')=='PASS' for v in results.values())}
out=root/'verification/v444';out.mkdir(parents=True,exist_ok=True)
(out/'offline_risk_gate.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'gate_pass':report['gate_pass'],'checks':checks,'test_statuses':{k:v['status'] for k,v in results.items()},'risk_signal_counts':{k:len(v) for k,v in findings.items()}},ensure_ascii=False,indent=2))
raise SystemExit(0 if report['gate_pass'] else 1)
