"""The regression must fail on real differences and must not overwrite a reviewed reference."""
from pathlib import Path
import sys,json,copy,subprocess,hashlib
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from pilot_pdf_regression_20261116 import compare
path=ROOT/'verification/pilot-pdf-regression-2026-11-16/reference-v2/baseline.json';baseline=json.loads(path.read_text());checks=0
for locale in ['en','ru','ua']:
    for field in ['pdf_sha256','text_sha256','page_sha256']:
        changed=copy.deepcopy(baseline)
        if field=='page_sha256':changed['profiles'][locale][field][-1]='0'*64
        else:changed['profiles'][locale][field]='0'*64
        try:compare(baseline,changed);raise AssertionError('DIFFERENCE_ACCEPTED')
        except ValueError as e:assert str(e)=='PDF_TEXT_OR_LAYOUT_CHANGED:'+locale;checks+=1
changed=copy.deepcopy(baseline);changed['toolchain']['dpi']=72
try:compare(baseline,changed);raise AssertionError('TOOLCHAIN_CHANGE_ACCEPTED')
except ValueError as e:assert str(e)=='TOOLCHAIN_CHANGED_REVIEW_REQUIRED';checks+=1
before=hashlib.sha256(path.read_bytes()).hexdigest();r=subprocess.run([sys.executable,str(ROOT/'scripts/pilot_pdf_regression_20261116.py'),'--capture','verification/pilot-pdf-regression-2026-11-16/reference-v2'],capture_output=True,text=True,cwd=ROOT)
assert r.returncode!=0 and 'NEW_REFERENCE_REQUIRED' in r.stderr and hashlib.sha256(path.read_bytes()).hexdigest()==before;checks+=1
print(json.dumps({'status':'PASS','checks':checks,'scope':'Each locale PDF/text/last-page raster mutation rejected,toolchain change requires review,reference overwrite refused'}))
