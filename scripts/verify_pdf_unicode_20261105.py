"""Targeted common-PDF regression into a fresh directory; no historical receipts overwritten."""
from pathlib import Path
import subprocess,json,os,argparse,re
root=Path(__file__).resolve().parents[1];parser=argparse.ArgumentParser();parser.add_argument('--out',default='verification/unicode-pdf-2026-11-05');args=parser.parse_args();assert re.fullmatch(r'verification/[a-zA-Z0-9_/-]+',args.out) and '..' not in args.out;out=root/args.out
if (out/'receipt.json').exists():raise SystemExit('REFUSE_FINALIZED_SNAPSHOT')
out.mkdir(parents=True,exist_ok=True);env=os.environ.copy();env['AIVISIORY_UNICODE_PDF_OUT']=args.out;env['AIVISIORY_SERVICE_PDFS_OUT']=args.out+'/service-suite'
commands=[['php','-l','src/ServiceWorkbench/PdfUnicodeFont.php'],['php','-l','src/ServiceWorkbench/Pdf.php']]+[['php','tests/'+name] for name in ['pdf_unicode_20261105.php','service_semantics_v278.php','imported_factor_measurements.php','tagged_pdf_structure.php','export_service_pdfs_20261104.php']];rows=[]
for i,cmd in enumerate(commands):
 r=subprocess.run(cmd,cwd=root,env=env,text=True,capture_output=True,timeout=180);(out/f'gate-{i}.log').write_text(r.stdout+r.stderr);rows.append({'command':cmd,'exit':r.returncode});print(i,r.returncode,flush=True)
 if r.returncode:break
(out/'gates.json').write_text(json.dumps(rows,indent=2)+'\n');raise SystemExit(any(r['exit'] for r in rows))
