"""Authored PDF count expectations; structure, geometry and PDF/UA checked separately."""
from pathlib import Path
import json,re,subprocess
root=Path(__file__).resolve().parents[1];folder=root/'verification/commerce-factors-2026-11-04/pdf';fixture=json.loads((root/'tests/fixtures/commerce_factors_20261104/cases.json').read_text());rows=[]
for pdf in sorted(folder.glob('*.pdf')):
 text=' '.join(subprocess.check_output(['pdftotext',str(pdf),'-'],text=True).split());checks=0
 for id,expected in fixture['expected'].items():
  assert re.search(r'\b'+id+r'\s+—',text),(pdf.name,id,'missing factor');checks+=1
  if pdf.name.startswith('full-'):
   for key,value in expected['evidence'].items():
    if type(value) is int:
     assert re.search(re.escape(key.replace('_',' '))+r':\s*'+str(value)+r'\b',text),(pdf.name,id,key,value)
     checks+=1
 rows.append({'file':pdf.name,'checks':checks,'status':'PASS'})
assert len(rows)==9
(folder/'semantic-values.json').write_text(json.dumps({'scope':'All34 factor IDs and authored counts in9 PDFs; not full visual/semantic certification','files':rows},indent=2)+'\n');print('PASS',len(rows),'PDF text cases',sum(r['checks'] for r in rows),'assertions')
