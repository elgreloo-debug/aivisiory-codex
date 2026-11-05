"""Targeted offline factor/renderer regression. Historical artifacts are never overwritten."""
from pathlib import Path
import subprocess,json
root=Path(__file__).resolve().parents[1];out=root/'verification/commerce-factors-2026-11-04';out.mkdir(exist_ok=True)
if (out/'receipt.json').exists():raise SystemExit('REFUSE_FINALIZED_SNAPSHOT')
commands=[['php','-l',p] for p in ['src/Seo/StructuredDataDiagnostics.php','src/Seo/MarkupFactorEvidence.php','src/Seo/FactorPresentation.php','src/ServiceWorkbench/Executor.php']]
commands += [['php','tests/'+p] for p in ['commerce_factor_oracles_20261104.php','commerce_factor_chain_20261104.php','test_structured_data_diagnostics_v359.php','test_markup_factor_evidence_v472.php','test_entity_evidence_v369.php','factor_presentation.php','imported_factor_measurements.php','service_semantic_matrix.php']]
rows=[]
for i,cmd in enumerate(commands):
 r=subprocess.run(cmd,cwd=root,capture_output=True,text=True,timeout=180);(out/f'gate-{i}.log').write_text(r.stdout+r.stderr);rows.append({'command':cmd,'exit':r.returncode});print(i,r.returncode,' '.join(cmd),flush=True)
 if r.returncode:break
(out/'gates.json').write_text(json.dumps(rows,indent=2)+'\n');raise SystemExit(any(r['exit'] for r in rows))
