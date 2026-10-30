#!/usr/bin/env python3
"""Conservative per-service static evidence inventory; no invented completeness claims."""
import json,re,pathlib,sys
root=pathlib.Path(__file__).resolve().parents[1]
services=json.loads((root/'config/services.json').read_text())
contracts={x['id']:x for x in json.loads((root/'config/service_execution_contracts_v42.json').read_text())}
old={x['id']:x for x in json.loads((root/'SERVICE_IMPLEMENTATION_AUDIT_v151.json').read_text())['services']}
files=[p for folder in ('src','public','tests','scripts') for p in (root/folder).rglob('*') if p.is_file() and p.suffix in ('.php','.py','.js')]
source={str(p.relative_to(root)):p.read_text(errors='replace') for p in files}
results=[]
for item in services:
 sid=item['id']; e=old.get(sid,{}); paths=e.get('evidence_files',[])
 present=[p for p in paths if (root/p).is_file()]; missing=[p for p in paths if p not in present]
 # Do not count protocol contracts or test-only files as an implemented executor.
 executors=[p for p in present if p.startswith('src/') and not p.endswith('ProviderProtocolContracts.php')]
 dedicated=[p for p in source if re.search(r'(^|[/_.-])'+re.escape(sid)+r'([/_.-]|$)',p,re.I)]
 checks=[]
 if sid not in contracts: checks.append('MISSING_EXECUTION_CONTRACT')
 if not executors: checks.append('NO_CONCRETE_EXECUTOR_EVIDENCE')
 if missing: checks.append('MISSING_EVIDENCE_FILES')
 if not dedicated: checks.append('NO_SERVICE_SPECIFIC_SOURCE_OR_TEST_FILENAME')
 checks.extend(['AUTHENTICATED_E2E_NOT_VERIFIED','REAL_PROVIDER_OR_DATABASE_NOT_VERIFIED','BILLING_END_TO_END_NOT_VERIFIED'])
 results.append({'id':sid,'title_ru':item['title_ru'],'declared_status':item.get('status'),'previous_triage':e.get('status'),
                 'contract_present':sid in contracts,'evidence_files_present':present,'evidence_files_missing':missing,
                 'concrete_executor_file_evidence':executors,'dedicated_named_files':dedicated[:12],
                 'audit_status':'NOT_FUNCTIONALLY_VERIFIED','open_gaps':checks})
assert len(results)==35 and len({x['id'] for x in results})==35
summary={'services':35,'verified_functional_e2e':0,'no_concrete_executor_evidence':sum('NO_CONCRETE_EXECUTOR_EVIDENCE' in x['open_gaps'] for x in results),
         'missing_contracts':sum(not x['contract_present'] for x in results),'missing_evidence_files':sum(bool(x['evidence_files_missing']) for x in results)}
report={'version':229,'method':'source-code evidence inventory; not a behavioral verification','summary':summary,'services':results}
(root/'SERVICE_FUNCTIONAL_AUDIT_v229.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps(summary));sys.exit(0)
