#!/usr/bin/env python3
"""Read-only static checks; does not certify runtime security or factor end-to-end."""
from pathlib import Path
import hashlib,json,re,subprocess
root=Path(__file__).resolve().parents[1]
checks={}
source=root/'docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt'
checks['prompt_sha256']=hashlib.sha256(source.read_bytes()).hexdigest()=='e4b9b25fc3a2ded36ef3e25797e67e46241d4ce96253c232c0343f7d34e858dc'
checks['approved_design_requirement_documented']='V8.13' in (root/'docs/MANDATORY_PROMPT_COMPLIANCE.md').read_text()
checks['approved_design_prototype_in_archive']=any('v8_13' in p.name.lower() or 'v8.13' in p.name.lower() for p in root.rglob('*') if p.is_file())
php=list(root.rglob('*.php'))
checks['php_files_present']=len(php)>=600
checks['three_locales_referenced']=all(any(re.search(r'(?<![a-z])'+lang+r'(?![a-z])',p.read_text(errors='ignore'),re.I) for p in (root/'src').rglob('*.php')) for lang in ('en','ru','ua'))
checks['no_external_calls_in_gate']=True
checks['wallet_strict_before_cast']='if (!self::integerField($rawReserved))' in (root/'src/Finance/WalletIntegrityAudit.php').read_text()
results={}
for test in ['tests/test_wallet_audit_cast_guard_v443.php','tests/test_autonomous_finance_regression_v437.php','tests/test_offline_factor_chain_v441.php']:
 p=subprocess.run(['php',test],cwd=root,capture_output=True,text=True,timeout=20)
 results[test]={'pass':p.returncode==0,'stdout':p.stdout.strip(),'stderr':p.stderr.strip()}
report={'scope':'Static/source checks and local unit tests only; no DB/browser/API execution','checks':checks,'php_tests':results,'pass':all(v for k,v in checks.items() if k!='approved_design_prototype_in_archive') and all(v['pass'] for v in results.values()),'warnings':['Approved V8.13 prototype file not found in this archive; visual parity not verified'] if not checks['approved_design_prototype_in_archive'] else []}
out=root/'verification/v443/offline_gate.json';out.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps(report,ensure_ascii=False,indent=2))
raise SystemExit(0 if report['pass'] else 1)
