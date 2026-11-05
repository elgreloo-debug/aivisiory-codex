"""Verify ordinary unit runs preserve proof trees; explicit exports use a disposable folder."""
from pathlib import Path
import subprocess,hashlib,json,os,shutil,secrets
root=Path(__file__).resolve().parents[1];out=root/'verification/html-factors-2026-11-05';folders=[root/'verification/commerce-factors-2026-11-04',out,root/'verification/unicode-pdf-2026-11-05']
def snapshot():return {str(p.relative_to(root)):hashlib.sha256(p.read_bytes()).hexdigest() for folder in folders for p in folder.rglob('*') if p.is_file()}
before=snapshot();env=os.environ.copy()
for key in ['AIVISIORY_HTML_FACTOR_OUT','AIVISIORY_COMMERCE_FACTOR_OUT','AIVISIORY_UNICODE_PDF_OUT']:env.pop(key,None)
names=['pdf_unicode_20261105.php','html_factor_oracles_20261105.php','html_factor_chain_20261105.php','commerce_factor_oracles_20261104.php','commerce_factor_chain_20261104.php'];rows=[]
for name in names:
 r=subprocess.run(['php','tests/'+name],cwd=root,env=env,capture_output=True,text=True,timeout=180);assert r.returncode==0 and 'Warning' not in r.stderr,(name,r.stderr);rows.append({'test':name,'default_no_write':'PASS'})
assert before==snapshot(),'DEFAULT_UNIT_RUN_CHANGED_PROOF'
relative='verification/proof-output-probe-'+secrets.token_hex(6);probe=root/relative
try:
 for name,key,subdir in [('pdf_unicode_20261105.php','AIVISIORY_UNICODE_PDF_OUT','font'),('html_factor_oracles_20261105.php','AIVISIORY_HTML_FACTOR_OUT','html'),('commerce_factor_oracles_20261104.php','AIVISIORY_COMMERCE_FACTOR_OUT','commerce')]:
  local=env.copy();local[key]=relative+'/'+subdir;r=subprocess.run(['php','tests/'+name],cwd=root,env=local,capture_output=True,text=True,timeout=180);assert r.returncode==0 and 'Warning' not in r.stderr,(name,r.stderr)
 assert len(list((probe/'font/pdf').glob('*.pdf')))==9 and (probe/'html/oracles.json').is_file() and (probe/'commerce/oracles.json').is_file()
 sealed=probe/'html/receipt.json';sealed.write_text('{"sealed":true}');local=env.copy();local['AIVISIORY_HTML_FACTOR_OUT']=relative+'/html';r=subprocess.run(['php','tests/html_factor_oracles_20261105.php'],cwd=root,env=local,capture_output=True,text=True);assert r.returncode!=0 and 'REFUSE_FINALIZED_SNAPSHOT' in r.stderr and sealed.read_text()=='{"sealed":true}'
finally:
 if probe.exists():shutil.rmtree(probe)
(out/'proof-output-safety.json').write_text(json.dumps({'status':'PASS','unit_tests':rows,'historical_files_hash_checked':len(before),'explicit_export':'PASS','finalized_snapshot_rejected':'PASS','temporary_probe_removed':not probe.exists()},indent=2)+'\n');print('PASS5 no-write unit runs,3 explicit exports and finalized snapshot guard')
