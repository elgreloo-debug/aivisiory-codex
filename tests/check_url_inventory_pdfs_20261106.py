"""Independent PDF checks for the bounded A14 inventory observation."""
from pathlib import Path
import json,re,subprocess
root=Path(__file__).resolve().parents[1];out=root/'verification/url-inventory-2026-11-06'
if (out/'pdf-text.json').exists():raise SystemExit('NEW_PROOF_REQUIRED')
d=json.loads((root/'config/url_inventory_display_20261106.json').read_text());rows=[]
normalize=lambda s:' '.join(s.split())
for p in sorted((out/'final-chain/pdf').glob('*.pdf')):
 name,lang=p.stem.split('-');text=normalize(subprocess.check_output(['pdftotext',str(p),'-'],text=True));status={'duplicate':'NEEDS_REVIEW','unique':'OBSERVED','incomplete':'NOT_MEASURED'}[name];n=0
 for item in ['A14 —',normalize(d[lang]['limitation']),normalize(d[lang][status])]:assert item in text,(p,item);n+=1
 if name=='duplicate':
  for key,value in [('provided records',8),('unique normalized urls',6),('duplicate occurrences',2),('duplicate url groups',1)]:assert re.search(re.escape(key)+r':\s*'+str(value)+r'\b',text),(p,key);n+=1
 assert '\ufffd' not in text;n+=1;rows.append({'file':p.name,'status':'PASS','checks':n})
assert len(rows)==9
(out/'pdf-text.json').write_text(json.dumps({'status':'PASS','checks':sum(x['checks'] for x in rows),'files':rows,'scope':'A14 counter, localization and Unicode checks; no whole-document visual or PDF-UA certification.'},indent=2)+'\n');print('PASS',sum(x['checks'] for x in rows),'PDF checks')
