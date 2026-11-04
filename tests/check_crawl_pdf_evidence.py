#!/usr/bin/env python3
"""Independent text/Unicode checks for supplied robots/sitemap evidence in15 PDFs."""
from pathlib import Path
from pypdf import PdfReader
import json,re
root=Path(__file__).resolve().parents[1];folder=root/'verification/crawl-locales-2026-11-03/pdf';checks=[]
for service in ['page_seo','technical_seo','robots_sitemap','indexability','fix_verification']:
 for lang in ['en','ru','uk']:
  name=f'{service}-{lang}.pdf';reader=PdfReader(folder/name,strict=True);text=re.sub(r'\s+',' ',' '.join(page.extract_text() for page in reader.pages))
  ids=['A05'] if service=='indexability' else ['A05','A06','A32']
  for id in ids:assert id+' ' in text,(name,id)
  for expected in ['ALLOWED','https://example.org/robots.txt','content sha256','2026-11-01T00:00:00Z']:assert expected in text,(name,expected)
  if service!='indexability':
   for expected in ['https://example.org/sitemap.xml','invalid lastmod: 0','entries: 1']:assert expected in text,(name,expected)
  fragment={'en':'One supplied robots.txt','ru':'Проверен один предоставленный robots.txt','uk':'Перевірено один наданий robots.txt'}[lang];assert fragment in text,(name,'localized limitation')
  assert 'measurement version: crawl-factor-evidence-20261103' in text,(name,'method version')
  checks.append({'file':name,'factor_ids':ids,'content_binding_and_locale':'PASS'})
(folder/'crawl-pdf-checks.json').write_text(json.dumps({'scope':'15 independently extracted PDFs; not full visual/PDF-UA certification','checks':checks},ensure_ascii=False,indent=2)+'\n');print('PASS',len(checks),'crawl PDF text/source-binding/locale checks')
