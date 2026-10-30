#!/usr/bin/env python3
"""Read-only integrity/static checks. Runtime acceptance is recorded separately."""
import ast,csv,hashlib,json,pathlib,subprocess
r=pathlib.Path(__file__).resolve().parents[1];out=r/'verification/v520';out.mkdir(exist_ok=True)
expected={'docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt':'e4b9b25fc3a2ded36ef3e25797e67e46241d4ce96253c232c0343f7d34e858dc','docs/FINAL_MASTER_PROMPT_2026-10-28_SOURCE.txt':'5f800dd24c1ce2dfc79816c3c8fb6d33082167131515fb9d1b6a3e078a9f0b84','docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html':'d97a0fb800e9ce5e420336880fe277a5dc29b962be21c706c9150b9aec230baf'}
errors=[]
for runtime in ['src/Finance/OperatorWalletQuery.php','public/platform-admin/refunds_pagination.php','public/assets/css/operator-refunds.css','src/ServiceWorkbench/BatchImport.php','src/ServiceWorkbench/NativeBatchImport.php','public/batch_imports.php','public/api/batch_imports.php','public/assets/js/batch-import-reader.js','public/assets/js/batch-imports.js','public/assets/css/batch-imports.css']:
 if not ((r/runtime).stat().st_mode & 0o004):errors.append('APACHE_READ_PERMISSION '+runtime)
counts={'php':0,'python':0,'json':0};php=[]
for name,sha in expected.items():
 if hashlib.sha256((r/name).read_bytes()).hexdigest()!=sha:errors.append('HASH '+name)
for p in sorted(r.rglob('*')):
 if not p.is_file() or '.local' in p.parts or '__pycache__' in p.parts:continue
 try:
  if p.suffix=='.php':
   counts['php']+=1;run=subprocess.run(['php','-l',str(p)],capture_output=True,text=True);php.append({'file':str(p.relative_to(r)),'exit_code':run.returncode})
   if run.returncode:errors.append('PHP '+str(p.relative_to(r)))
  elif p.suffix=='.py':counts['python']+=1;ast.parse(p.read_text(encoding='utf-8-sig'),filename=str(p))
  elif p.suffix=='.json':counts['json']+=1;json.loads(p.read_text(encoding='utf-8-sig'))
 except Exception as e:errors.append(type(e).__name__+' '+str(p.relative_to(r)))
services=json.loads((r/'config/services.json').read_text());factors=json.loads((r/'config/factors.json').read_text());migrations=list((r/'sql').glob('[0-9][0-9][0-9]_*.sql'))
if len({x['id'] for x in services})!=35 or len({x['ID'] for x in factors})!=349 or len(migrations)!=42:errors.append('REGISTRY_COUNTS')
for matrix,total in [('SERVICE_35_DEVELOPMENT_MATRIX_v520.csv',35),('FACTOR_349_STATUS_MATRIX_v520.csv',349)]:
 with (out/matrix).open() as f:
  if len(list(csv.DictReader(f)))!=total:errors.append('MATRIX_COUNT '+matrix)
result={'scope':'Static/integrity only; runtime evidence in final/gates.json and browser reports','counts':counts,'services':len(services),'factors':len(factors),'migrations':len(migrations),'immutable_hashes':expected,'errors':errors,'php_lint':php}
(out/'release-checks.json').write_text(json.dumps(result,indent=2));print(json.dumps({'counts':counts,'errors':errors}));raise SystemExit(bool(errors))
