#!/usr/bin/env python3
"""Independent extraction of case-specific counts and localized states from metadata PDFs."""
from pathlib import Path
from pypdf import PdfReader
import json,re,subprocess,xml.etree.ElementTree as ET
root=Path(__file__).resolve().parents[1];folder=root/'verification/metadata-acceptance-2026-11-03/metadata-pdf';fixture=json.loads((root/'tests/fixtures/metadata_acceptance_20261103/cases.json').read_text());rows=[]
states={'en':{'OBSERVED':'Observed','NEEDS_REVIEW':'Needs review','NOT_MEASURED':'Not measured'},'ru':{'OBSERVED':'Наблюдение','NEEDS_REVIEW':'Требует проверки','NOT_MEASURED':'Не измерено'},'uk':{'OBSERVED':'Спостереження','NEEDS_REVIEW':'Потребує перевірки','NOT_MEASURED':'Не виміряно'}}
for path in sorted(folder.glob('*.pdf')):
 service,name,lang=path.stem.split('-',2);case=fixture['cases'][name];reader=PdfReader(path,strict=True);text=re.sub(r'\s+',' ',' '.join(page.extract_text() for page in reader.pages));ids=['B01','B02'] if service=='metadata' else ['B01','B02','B03','B04']
 for id in ids:
  expected=case['expected'][id];pattern=re.escape(id)+r' — [^:]+: '+re.escape(states[lang][expected['status']]);assert re.search(pattern,text),(path.name,id,'state')
  start=text.index(id+' — ');next_codes=[text.find(other+' — ',start+4) for other in ids if text.find(other+' — ',start+4)>=0];end=min(next_codes) if next_codes else len(text);block=text[start:end]
  for field,value in expected.items():
   if field=='status':continue
   label=field.replace('_',' ');assert f'{label}: {value}' in block,(path.name,id,field,value)
 assert '<script>alert(1)</script>' not in text or name=='escaped_markup_title'
 raw=subprocess.run(['pdftotext','-bbox-layout',str(path),'-'],check=True,capture_output=True).stdout
 tree=ET.fromstring(raw)
 for page in tree.iter('{http://www.w3.org/1999/xhtml}page'):
  width,height=float(page.attrib['width']),float(page.attrib['height'])
  for word in page.iter('{http://www.w3.org/1999/xhtml}word'):
   a=word.attrib;assert float(a['xMin'])>=-.5 and float(a['yMin'])>=-.5 and float(a['xMax'])<=width+.5 and float(a['yMax'])<=height+.5,(path.name,word.text)
 rows.append({'file':path.name,'factor_ids':ids,'states_and_counts':'PASS','page_bounds':'PASS','pages':len(reader.pages)})
assert len(rows)==87,len(rows)
(folder/'metadata-value-checks.json').write_text(json.dumps({'scope':'Independent pypdf/Poppler extraction of87 case PDFs, not PDF/UA or full visual acceptance','results':rows},ensure_ascii=False,indent=2)+'\n');print('PASS',len(rows),'metadata PDF state/count/bounds checks,',sum(r['pages'] for r in rows),'pages')
