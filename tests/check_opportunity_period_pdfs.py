"""Focused extracted-text checks, not visual/PDF-UA certification."""
from pathlib import Path
import json
from pypdf import PdfReader
folder=Path(__file__).resolve().parents[1]/'verification/opportunity-periods-2026-11-04'
labels={'en':('Rows checked','Candidates for review'),'ru':('Проверенные строки','Кандидаты для проверки'),'uk':('Перевірені рядки','Кандидати для перевірки')}
rows=[]
for service in ['ctr_opportunities','ranking_opportunities']:
    for lang,names in labels.items():
        path=folder/f'{service}-{lang}.pdf'
        reader=PdfReader(path)
        text=' '.join(' '.join(page.extract_text() or '' for page in reader.pages).split())
        for name in names:
            assert f'{name}: 1' in text,(path.name,name)
        assert '2026-10-01 - 2026-10-31' in text,path.name
        rows.append({'file':path.name,'pages':len(reader.pages),'status':'PASS'})
(folder/'pdf-text.json').write_text(json.dumps({'status':'PASS','files':rows,'scope':'Extracted localized summary counts and source period only'},ensure_ascii=False,indent=2)+'\n')
print('PASS 6 PDF summary and period checks')
