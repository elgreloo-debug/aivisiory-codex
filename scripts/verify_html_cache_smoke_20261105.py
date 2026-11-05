"""Only the changed page bootstrap/cache URL, using one real imported report."""
from pathlib import Path
import shutil,hashlib
root=Path(__file__).resolve().parents[1];out=root/'verification/html-factors-2026-11-05/cache-smoke';out.mkdir(parents=True,exist_ok=True);shutil.copy2(root/'verification/html-factors-2026-11-05/browser-fixtures.json',out/'browser-fixtures.json')
test=root/'tests/browser_html_factors_20261105.py';source=test.read_text()
for old,new in [('verification/html-factors-2026-11-05','verification/html-factors-2026-11-05/cache-smoke'),('fixtures=source',"fixtures={'full':source['full']}"),("for lang in ['en','ru','uk']:","for lang in ['en']:")]:
 assert source.count(old)==1,old;source=source.replace(old,new)
needle="   driver.find_element(By.ID,'service-data-file').send_keys(case['path'])";assert source.count(needle)==1
injected="   scripts=driver.execute_script(\"return [...document.scripts].map(s=>s.src).filter(s=>s.includes('/service-workbench.js'));\")\n   check('content hash busts cached JS',scripts==[base+'/assets/js/service-workbench.js?v='+expected_asset])\n"+needle
source=source.replace(needle,injected);expected=hashlib.sha256((root/'public/assets/js/service-workbench.js').read_bytes()).hexdigest()[:12]
exec(compile(source,str(test),'exec'),{'__name__':'__main__','__file__':str(test),'expected_asset':expected})
