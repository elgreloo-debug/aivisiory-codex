from pathlib import Path
from pypdf import PdfReader
import json
folder=Path(__file__).resolve().parents[1]/'verification/monitoring-acceptance-2026-11-04'
labels={'en':['Configured rules','Evaluated rules','Alerts','Not measured','Some rules were not evaluated'],'ru':['Настроенные правила','Проверенные правила','Предупреждения','Не измерено','Есть непроверенные правила'],'uk':['Налаштовані правила','Перевірені правила','Попередження','Не виміряно','Є неперевірені правила']};rows=[]
for name in ['triggered','partial','no_readings']:
 for lang,t in labels.items():
  p=folder/'pdf'/f'{name}-{lang}.pdf';reader=PdfReader(p);text=' '.join(' '.join(x.extract_text() or '' for x in reader.pages).split())
  for expected in [f'{t[0]}: '+('2' if name=='partial' else '1'),f'{t[1]}: '+('0' if name=='no_readings' else '1'),f'{t[2]}: '+(t[3] if name=='no_readings' else '1')]:assert expected in text,(p.name,expected)
  if name!='triggered':assert t[4] in text,p.name
  rows.append({'file':p.name,'pages':len(reader.pages),'status':'PASS'})
(folder/'pdf-text.json').write_text(json.dumps({'status':'PASS','files':rows,'scope':'Localized counts and no-data limitations; not visual/PDF-UA certification'},ensure_ascii=False,indent=2)+'\n');print('PASS 9 monitoring PDF text checks')
