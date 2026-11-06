"""Targeted independent declaration PDF expectations; does not certify PDF/UA."""
from pathlib import Path
import json,re,subprocess
root=Path(__file__).resolve().parents[1];out=root/'verification/declarations-2026-11-06';folder=out/'final-chain/pdf'
if (out/'pdf-text.json').exists():raise SystemExit('REFUSE_EXISTING_PROOF')
d=json.loads((root/'config/declaration_factor_display_20261106.json').read_text());rows=[]
normalize=lambda s:' '.join(s.split())
for pdf in sorted(folder.glob('*.pdf')):
 case,lang=pdf.stem.split('-');text=subprocess.check_output(['pdftotext',str(pdf),'-'],text=True);flat=normalize(text);status={'conflict':'NEEDS_REVIEW','repaired':'OBSERVED','missing':'NOT_MEASURED'}[case];count=0
 for id in ['A31','A35']:
  assert id+' —' in flat,(pdf,id);count+=1
  assert normalize(d[lang][id]['limitation']) in flat,(pdf,id,'scope');count+=1
  assert normalize(d[lang][id][status]) in flat,(pdf,id,'recommendation');count+=1
 if case=='conflict':
  for field,value in [('canonical declarations',2),('resolved unique targets',2),('conflicting canonical targets',1),('literal opposition count',2)]:
   assert re.search(re.escape(field)+r':\s*'+str(value)+r'\b',flat),(pdf,field);count+=1
 assert '\ufffd' not in text,(pdf,'broken unicode');count+=1
 rows.append({'file':pdf.name,'status':'PASS','checks':count})
assert len(rows)==9
(out/'pdf-text.json').write_text(json.dumps({'status':'PASS','files':rows,'checks':sum(x['checks'] for x in rows),'scope':'Two factor IDs, independent counters and full localized recommendation/scope text in nine PDFs; no PDF/UA claim.'},indent=2)+'\n')
print('PASS',sum(x['checks'] for x in rows),'PDF text checks')
