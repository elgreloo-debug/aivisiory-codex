"""Independent semantic text/geometry checks of the changed report branches."""
from pathlib import Path
import json,subprocess,xml.etree.ElementTree as ET
from pypdf import PdfReader
root=Path(__file__).resolve().parents[1];folder=root/'verification/report-detail-acceptance-2026-11-04/pdf';rows=[]
t={'en':['Imported SERP snapshot','Supplied AI observations','Supplied entity: Acme','Literal entity match: Yes','Literal entity match: No','Only part of the evidence is shown','Supplied series summary','First supplied value: 100','Last supplied value: 79','Change: -21','Change, %: -21 %','Change, %: Not measured'],'ru':['Снимок SERP из импорта','Предоставленные ответы ИИ','Предоставленное название: Acme','Буквальное совпадение названия: Да','Буквальное совпадение названия: Нет','Показана часть свидетельств','Динамика предоставленных значений','Первое предоставленное значение: 100','Последнее предоставленное значение: 79','Изменение: -21','Изменение, %: -21 %','Изменение, %: Не измерено'],'uk':['Імпортований знімок SERP','Надані відповіді ШІ','Надана назва: Acme','Буквальний збіг назви: Так','Буквальний збіг назви: Ні','Показано частину свідчень','Динаміка наданих значень','Перше надане значення: 100','Останнє надане значення: 79','Зміна: -21','Зміна, %: -21 %','Зміна, %: Не виміряно']}
for p in sorted(folder.glob('*.pdf')):
 case,lang=p.stem.rsplit('-',1);labels=t[lang];reader=PdfReader(p);text=' '.join(' '.join(page.extract_text() or '' for page in reader.pages).split())
 assert (labels[0] in text)==(case=='rank'),p.name
 if case.startswith('ai_'):
  assert labels[1] in text and labels[2] in text,p.name
  assert labels[4 if case=='ai_nonmatch' else 3] in text,p.name
  if case=='ai_many':assert labels[5] in text and 'https://extra.example/4/9' in text and 'https://extra.example/5/0' not in text,p.name
  else:assert 'https://other.example/x' in text,p.name
 if case=='growth':
  for value in labels[6:11]:assert value in text,(p.name,value)
 if case=='growth_zero':assert labels[11] in text,p.name
 bbox=ET.fromstring(subprocess.check_output(['pdftotext','-bbox-layout',str(p),'-']))
 for page in bbox.iter('{http://www.w3.org/1999/xhtml}page'):
  width,height=float(page.attrib['width']),float(page.attrib['height'])
  for word in page.iter('{http://www.w3.org/1999/xhtml}word'):
   x0,y0,x1,y1=[float(word.attrib[k]) for k in ['xMin','yMin','xMax','yMax']];assert x0>=-.5 and y0>=-.5 and x1<=width+.5 and y1<=height+.5,(p.name,word.text)
 rows.append({'file':p.name,'pages':len(reader.pages),'text_and_bounds':'PASS'})
assert len(rows)==21
(folder/'semantic-text-bounds.json').write_text(json.dumps({'status':'PASS','scope':'Changed branch values,source identity,citations,omission and text geometry; not full visual acceptance','results':rows},ensure_ascii=False,indent=2)+'\n');print('PASS 21 semantic PDF text/geometry checks')
