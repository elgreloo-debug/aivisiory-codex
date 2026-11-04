"""Independent numerical text checks for 12 PDFs; no visual/PDF-UA claim."""
from pathlib import Path
from pypdf import PdfReader
import json
folder=Path(__file__).resolve().parents[1]/'verification/analytics-acceptance-2026-11-04'
labels={'en':['Clicks','Impressions','Position','Sessions','Converted sessions','Conversion events','Revenue','Session conversion rate','Not measured'], 'ru':['Клики','Показы','Позиция','Сеансы','Сеансы с конверсией','События конверсии','Выручка','Доля сеансов с конверсией','Не измерено'], 'uk':['Кліки','Покази','Позиція','Сеанси','Сеанси з конверсією','Події конверсії','Дохід','Частка сеансів з конверсією','Не виміряно']}
rows=[]
for case in ['gsc_weighted','gsc_queries_weighted','ga4_fractional_signed','ga4_zero_sessions']:
    for lang,t in labels.items():
        path=folder/'pdf'/f'{case}-{lang}.pdf'
        reader=PdfReader(path)
        text=' '.join(' '.join(p.extract_text() or '' for p in reader.pages).split())
        expected=['2026-10-01 - 2026-10-31']
        if case.startswith('gsc'):
            expected += [f'{t[0]}: 8',f'{t[1]}: 80',f'{t[2]}: 4.25','CTR: 10%']
        elif case.endswith('signed'):
            expected += [f'{t[3]}: 50',f'{t[4]}: 5',f'{t[5]}: 1.375',f'{t[6]}: 875',f'{t[7]}: 10%','USD']
        else:
            expected += [f'{t[3]}: 0',f'{t[5]}: 1.25',f'{t[6]}: -100',f'{t[7]}: {t[8]}','USD']
        for value in expected:
            assert value in text,(path.name,value)
        rows.append({'file':path.name,'pages':len(reader.pages),'assertions':len(expected),'status':'PASS'})
(folder/'pdf-numeric-text.json').write_text(json.dumps({'status':'PASS','files':rows,'scope':'Extracted numerical/locale/period evidence only; not visual, reading-order or PDF-UA certification'},ensure_ascii=False,indent=2)+'\n')
print('PASS independent numeric text in 12 PDFs')
