"""Authored HTML-factor PDF integer expectations; not full visual certification."""
from pathlib import Path
import json,re,subprocess
base=Path(__file__).resolve().parents[1];root=base/'verification/html-factors-2026-11-05/pdf';fixture=json.loads((base/'tests/fixtures/html_factors_20261105/cases.json').read_text());rows=[]
for pdf in root.glob('*.pdf'):
 text=' '.join(subprocess.check_output(['pdftotext',str(pdf),'-'],text=True).split());n=0
 for id,expected in fixture['expected'].items():
  assert re.search(r'\b'+id+r'\s+—',text),(pdf,id);n+=1
  if pdf.name.startswith('full-'):
   for key,value in expected['evidence'].items():
    if type(value) is int:assert re.search(re.escape(key.replace('_',' '))+r':\s*'+str(value)+r'\b',text),(pdf,id,key);n+=1
 rows.append({'file':pdf.name,'checks':n,'status':'PASS'})
assert len(rows)==12;(root/'semantic-values.json').write_text(json.dumps({'files':rows,'scope':'All21 IDs and independent integer counters; not complete visual review'},indent=2)+'\n');print('PASS HTML PDF text',sum(r['checks'] for r in rows))
