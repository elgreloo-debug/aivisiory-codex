#!/usr/bin/env python3
"""Independently extract typed counts/rank identity and bounds from27 focused PDFs."""
from pathlib import Path
from pypdf import PdfReader
import json,re,subprocess,xml.etree.ElementTree as ET
root=Path(__file__).resolve().parents[1];folder=root/'verification/service-boundaries-2026-11-04/pdf';rows=[]
labels={'en':{'follow_links':'Explicit nofollow=false links','nofollow_links':'Explicit nofollow=true links','unknown_relation_links':'Unknown relation links','empty_anchor_links':'Explicitly empty anchor links','unknown_anchor_links':'Unknown anchor links','observations':'Observations','ranked_urls':'Unique URLs in snapshot'},'ru':{'follow_links':'Ссылки с явным nofollow=false','nofollow_links':'Ссылки с явным nofollow=true','unknown_relation_links':'Ссылки с неизвестным типом','empty_anchor_links':'Ссылки с явно пустым анкором','unknown_anchor_links':'Ссылки с неизвестным анкором','observations':'Наблюдения','ranked_urls':'Уникальные URL в снимке'},'uk':{'follow_links':'Посилання з явним nofollow=false','nofollow_links':'Посилання з явним nofollow=true','unknown_relation_links':'Посилання з невідомим типом','empty_anchor_links':'Посилання з явно порожнім анкором','unknown_anchor_links':'Посилання з невідомим анкором','observations':'Спостереження','ranked_urls':'Унікальні URL у знімку'}}
expect={'mixed_relations':{'follow_links':1,'nofollow_links':1,'unknown_relation_links':2},'mixed_anchors':{'empty_anchor_links':1,'unknown_anchor_links':2},'missing_anchor':{'empty_anchor_links':0,'unknown_anchor_links':1},'unicode_whitespace_anchor':{'empty_anchor_links':1,'unknown_anchor_links':0},'rank_same_url_twice':{'observations':2,'ranked_urls':1}}
for pdf in sorted(folder.glob('*.pdf')):
 name,lang=pdf.stem.rsplit('-',1);reader=PdfReader(pdf,strict=True);text=re.sub(r'\s+',' ',' '.join(page.extract_text() for page in reader.pages))
 for key,value in expect.get(name,{}).items():assert re.search(re.escape(labels[lang][key])+r': '+str(value)+r'(?:\s|$)',text),(pdf.name,key,value)
 if name=='missing_anchor':assert 'anchor counts[""]: 1' not in text and 'F05' in text
 if name=='mixed_anchors':assert 'anchor counts[""]: 1' in text and 'anchor counts["atlas"]: 2' in text
 if name=='fractional_overflow':assert '390.25' in text
 if name=='lab_half':assert '0.5' in text and 'C06' in text
 if name=='lcp_ms_needs_improvement':assert '4000' in text and 'needs_improvement' in text
 xml=subprocess.run(['pdftotext','-bbox-layout',str(pdf),'-'],capture_output=True,check=True).stdout
 for page in ET.fromstring(xml).iter('{http://www.w3.org/1999/xhtml}page'):
  width,height=float(page.attrib['width']),float(page.attrib['height'])
  for word in page.iter('{http://www.w3.org/1999/xhtml}word'):
   a=word.attrib;assert float(a['xMin'])>=-.5 and float(a['yMin'])>=-.5 and float(a['xMax'])<=width+.5 and float(a['yMax'])<=height+.5,(pdf.name,word.text)
 rows.append({'file':pdf.name,'independent_values':'PASS','page_bounds':'PASS','pages':len(reader.pages)})
assert len(rows)==27,len(rows)
(folder/'numeric-pdf-checks.json').write_text(json.dumps({'scope':'27 focused supplied-data PDF value/bounds checks; not full visual/PDF-UA acceptance','results':rows},ensure_ascii=False,indent=2)+'\n');print('PASS',len(rows),'boundary PDF value/bounds checks,',sum(row['pages'] for row in rows),'pages')
