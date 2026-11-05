"""Recheck the disk-blocked browser matrix in a new proof directory."""
from pathlib import Path
import hashlib,json,shutil
root=Path(__file__).resolve().parents[1];out=root/'verification/disk-cleanup-2026-11-05/browser';out.mkdir(parents=True,exist_ok=True)
source_fixture=root/'verification/commerce-factors-2026-11-04/browser-fixtures.json';shutil.copy2(source_fixture,out/'browser-fixtures.json')
test=root/'tests/browser_commerce_factors_20261104.py';source=test.read_text();old='verification/commerce-factors-2026-11-04';assert source.count(old)==1
source=source.replace(old,'verification/disk-cleanup-2026-11-05/browser')
(out/'run-scope.json').write_text(json.dumps({'original_test':str(test.relative_to(root)),'test_sha256':hashlib.sha256(test.read_bytes()).hexdigest(),'fixture_sha256':hashlib.sha256(source_fixture.read_bytes()).hexdigest(),'change':'Only output directory redirected; historical artifacts preserved'},indent=2)+'\n')
exec(compile(source,str(test),'exec'),{'__name__':'__main__','__file__':str(test)})
