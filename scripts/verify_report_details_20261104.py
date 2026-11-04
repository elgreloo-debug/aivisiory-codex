"""Targeted renderer regression preserving the single legacy pipeline receipt byte-for-byte."""
from pathlib import Path
import subprocess,json,os
root=Path(__file__).resolve().parents[1];out=root/'verification/report-detail-acceptance-2026-11-04'
legacy=root/'verification/v422/service_pipeline.json';before=legacy.read_bytes() if legacy.exists() else None
commands=[['php','tests/report_detail_acceptance_20261104.php'],['php','tests/service_semantics_v278.php'],['php','tests/imported_factor_measurements.php'],['php','tests/tagged_pdf_structure.php'],['php','tests/test_service_pipeline_v422.php'],['php','tests/export_service_pdfs_20261104.php']];results=[]
try:
 env=os.environ.copy()
 for k in ['AIVISIORY_SEMANTIC_OUT','AIVISIORY_PDF_SAMPLE_OUT']:env.pop(k,None)
 env['AIVISIORY_SERVICE_PDFS_OUT']='verification/report-detail-acceptance-2026-11-04/service-suite'
 for i,cmd in enumerate(commands):
  r=subprocess.run(cmd,cwd=root,env=env,text=True,capture_output=True,timeout=180);(out/f'gate-{i}.log').write_text(r.stdout+r.stderr);results.append({'command':cmd,'exit_code':r.returncode});print(i,r.returncode,flush=True)
  if r.returncode:break
finally:
 if legacy.exists() and legacy.read_bytes()!=before:
  (out/'service-pipeline-current.json').write_bytes(legacy.read_bytes())
  if before is not None:legacy.write_bytes(before)
  else:legacy.unlink()
 (out/'gates.json').write_text(json.dumps(results,indent=2)+'\n')
raise SystemExit(any(r['exit_code'] for r in results))
