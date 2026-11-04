#!/usr/bin/env python3
"""Independent PDF extraction: factor IDs, numeric values and nested page evidence."""
from pathlib import Path
import json,re,argparse
from pypdf import PdfReader
root=Path(__file__).resolve().parents[1];parser=argparse.ArgumentParser();parser.add_argument('--folder',default='verification/semantic-acceptance-2026-11-03/pdf');args=parser.parse_args();folder=(root/args.folder).resolve();assert (root/'verification').resolve() in folder.parents;rows=[]
expected={
 'ga4':(['H25','H27','H31','O11','O13'],['["conversions"]: 1.375','["revenue_cents"]: 875','["session_conversion_rate"]: 0.1','17.5','landingPagePlusQueryString']),
 'backlinks':(['F01','F02','F05'],['links.example','sub.links.example','shop','anchor counts[""]: 1']),
 'keyword_recommendations':(['J15','J18'],['keyword volumes["unknown"]','keyword volumes["zero"]: 0','keyword difficulties["full"]: 100']),
 'ai_mentions':(['G20','G21'],['50','3','2']),
 'cannibalization':(['B26','E12','P07'],['https://example.org/a','https://example.org/b','["device"]: mobile','["country"]: ukr']),
 'ctr_opportunities':(['P01'],['["query"]: below','["impressions"]: 100']),
 'ranking_opportunities':(['P02'],['["query"]: four','["query"]: twenty','["position"]: 20']),
 'mobile':(['I01'],['390','391']),
}
for service,(ids,values) in expected.items():
 for lang in ['en','ru','uk']:
  path=folder/f'{service}-{lang}.pdf';reader=PdfReader(path,strict=True);text='\n'.join(page.extract_text() for page in reader.pages);flat=re.sub(r'\s+',' ',text)
  for value in ids+values:assert value in flat,(path.name,value)
  assert '…' not in flat,(path.name,'silent nested ellipsis')
  rows.append({'file':path.name,'factor_ids':ids,'independent_values':values,'unicode_and_values':'PASS'})
(folder/'numeric-evidence-checks.json').write_text(json.dumps({'scope':'Independent pypdf text extraction of24 supplied-data factor PDFs, not visual or PDF/UA certification','results':rows},ensure_ascii=False,indent=2)+'\n');print('PASS',len(rows),'PDF numeric/nested evidence checks')
