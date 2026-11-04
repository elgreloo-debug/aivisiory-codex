from pathlib import Path
from pypdf import PdfReader
import json
folder=Path(__file__).resolve().parents[1]/'verification/attribution-mentions-2026-11-04'
labels={'en':['Supplied revenue allocation','Allocated revenue','Literal entity matches','Listed citations'],'ru':['Распределение предоставленной выручки','Распределённая выручка','Буквальные совпадения названия','Перечисленные ссылки'],'uk':['Розподіл наданого доходу','Розподілений дохід','Буквальні збіги назви','Перелічені посилання']}
rows=[]
for name,alloc in [('first_touch',{'a':101}),('last_touch',{'c':101}),('linear',{'a':34,'b':34,'c':33}),('ai_literal',None)]:
 for lang,t in labels.items():
  p=folder/'pdf'/f'{name}-{lang}.pdf';reader=PdfReader(p);text=' '.join(' '.join(x.extract_text() or '' for x in reader.pages).split())
  if alloc:
   assert t[0] in text,p.name
   for channel,value in alloc.items():
    assert 'https://example.org/'+channel in text,p.name
    assert f'{t[1]}: {value} ' in text,p.name
   assert 'USD' in text and '2026-10-01 - 2026-10-31' in text,p.name
  else:
   assert f'{t[2]}: 1 ' in text and f'{t[3]}: 2 ' in text,p.name
  rows.append({'file':p.name,'pages':len(reader.pages),'status':'PASS'})
(folder/'pdf-text.json').write_text(json.dumps({'status':'PASS','files':rows,'scope':'Numerical allocation, entity/citation summaries and localized labels; not visual or PDF-UA certification'},ensure_ascii=False,indent=2)+'\n')
print('PASS 12 attribution/mention PDF text checks')
