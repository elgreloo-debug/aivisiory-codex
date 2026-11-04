"""Independent localized summary text checks; not visual/PDF-UA acceptance."""
from pathlib import Path
from pypdf import PdfReader
import json
folder=Path(__file__).resolve().parents[1]/'verification/keyword-gap-acceptance-2026-11-04'
labels={'en':['Keywords','Lexical groups','Pages','Comparison pages','Missing terms in supplied sets'],'ru':['Ключевые фразы','Лексические группы','Страницы','Страницы для сравнения','Отсутствующие фразы в предоставленных наборах'],'uk':['Ключові фрази','Лексичні групи','Сторінки','Сторінки для порівняння','Відсутні фрази в наданих наборах']}
rows=[]
for service in ['keyword_research','keyword_recommendations','competitor_analysis','content_gaps']:
 for lang,t in labels.items():
  path=folder/'pdf'/f'{service}-{lang}.pdf';reader=PdfReader(path)
  text=' '.join(' '.join(p.extract_text() or '' for p in reader.pages).split())
  expected=[(t[0],4),(t[1],2)] if service.startswith('keyword') else [(t[2],3),(t[3],2),(t[4],3)]
  for label,value in expected:assert f'{label}: {value}' in text,(path.name,label)
  assert '2026-10-01 - 2026-10-31' in text,path.name
  rows.append({'file':path.name,'pages':len(reader.pages),'status':'PASS'})
(folder/'pdf-text.json').write_text(json.dumps({'status':'PASS','files':rows,'scope':'Localized numerical summaries and supplied period; no visual/PDF-UA certification'},ensure_ascii=False,indent=2)+'\n')
print('PASS localized summaries in 12 keyword/gap PDFs')
