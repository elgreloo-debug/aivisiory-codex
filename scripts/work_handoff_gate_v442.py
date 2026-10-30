#!/usr/bin/env python3
"""Read-only, fail-closed Work entry gate; no network, DB, credentials or live APIs."""
from pathlib import Path
import hashlib,json,subprocess,sys
root=Path(__file__).resolve().parents[1]
required=['docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt','docs/MANDATORY_PROMPT_COMPLIANCE.md','config/services.json','config/factors.json','scripts/work_acceptance_v430.py','docs/WORK_HANDOFF_v442_2026-10-27.md']
checks={p:(root/p).is_file() for p in required}
for p in ['scripts/static_contract_gate_v436.py','scripts/service_readiness_v429.py']:
 r=subprocess.run([sys.executable,str(root/p)],cwd=root,capture_output=True,text=True,timeout=150)
 checks[p]=r.returncode==0
source=root/'docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt'
sha=hashlib.sha256(source.read_bytes()).hexdigest() if source.exists() else None
checks['mandatory_prompt_sha256_match']=sha=='e4b9b25fc3a2ded36ef3e25797e67e46241d4ce96253c232c0343f7d34e858dc'
result={'checks':checks,'mandatory_prompt_sha256':sha,'source_gate':'PASS' if all(checks.values()) else 'FAIL','production_ready':False,'integration_tests':'NOT_RUN'}
print(json.dumps(result,ensure_ascii=False,indent=2))
sys.exit(0 if all(checks.values()) else 1)
