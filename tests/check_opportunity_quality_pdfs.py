"""Check extracted warnings in three local PDFs; not visual or PDF/UA certification."""
from pathlib import Path
import json
from pypdf import PdfReader
root=Path(__file__).resolve().parents[1]
folder=root/'verification/opportunity-quality-2026-11-04'
phrases={'en':('Data is declared incomplete or sampled.','CTR/ranking recommendations are disabled;'), 'ru':('Данные отмечены как неполные или выборочные.','Рекомендации CTR/позиций отключены;'), 'uk':('Дані позначено як неповні або вибіркові.','Рекомендації CTR/позицій вимкнено;')}
rows=[]
for service in ['ctr_opportunities','ranking_opportunities']:
    for lang,expected in phrases.items():
        path=folder/'pdf'/f'{service}-{lang}.pdf'
        reader=PdfReader(path)
        text=' '.join(' '.join((page.extract_text() or '') for page in reader.pages).split())
        for phrase in expected:
            assert phrase in text, (lang,phrase)
        assert '2026-10-01 - 2026-10-31' in text,path.name
        assert len(reader.pages)>0
        rows.append({'file':path.name,'pages':len(reader.pages),'warning_text':'PASS'})
(folder/'pdf-text-checks.json').write_text(json.dumps({'status':'PASS','files':rows,'scope':'Text extraction only; no visual, reading-order or PDF/UA certification'},ensure_ascii=False,indent=2)+'\n')
print('PASS warnings extracted from 6 locale PDFs')
