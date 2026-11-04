"""Independent extracted summary values and fractional deltas; not visual/PDF-UA acceptance."""
from pathlib import Path
from pypdf import PdfReader
import json
folder=Path(__file__).resolve().parents[1]/'verification/series-acceptance-2026-11-04'
labels={'en':['Observations checked','Distinct supplied keywords','Supplied findings','Review actions','Alerts','Conversion events','Change','Change, %'],'ru':['Проверенные наблюдения','Уникальные предоставленные фразы','Предоставленные замечания','Действия для проверки','Предупреждения','События конверсии','Изменение','Изменение, %'],'uk':['Перевірені спостереження','Унікальні надані фрази','Надані зауваження','Дії для перевірки','Попередження','Події конверсії','Зміна','Зміна, %']}
rows=[]
for case in ['decline_boundary','growth_normalized','action_priority','postfix_fractional']:
 for lang,t in labels.items():
  p=folder/'pdf'/f'{case}-{lang}.pdf';r=PdfReader(p);text=' '.join(' '.join(x.extract_text() or '' for x in r.pages).split())
  expected={'decline_boundary':[f'{t[0]}: 3 ',f'{t[4]}: 1 '],'growth_normalized':[f'{t[0]}: 3 ',f'{t[1]}: 2 '],'action_priority':[f'{t[2]}: 4 ',f'{t[3]}: 4 '],'postfix_fractional':[f'ga4 · {t[5]} · {t[6]}: 0.2 ',f'ga4 · {t[5]} · {t[7]}: 200 %','2026-09-01 - 2026-09-30','2026-10-01 - 2026-10-30']}[case]
  for value in expected:assert value in text,(p.name,value)
  rows.append({'file':p.name,'pages':len(r.pages),'status':'PASS'})
(folder/'pdf-text.json').write_text(json.dumps({'status':'PASS','files':rows,'scope':'Text values,locales and fractional delta periods; not full recommendation/visual/PDF-UA acceptance'},ensure_ascii=False,indent=2)+'\n')
print('PASS 12 series/action PDF text checks')
