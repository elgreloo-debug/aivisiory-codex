"""Run from project root with PHP, Poppler and PyMuPDF. No external providers."""
import json
import re
from pathlib import Path
import subprocess
import tempfile
import fitz

LABELS = {
    'en': ('Service report', 'Metrics', 'Recommendations', 'Page', 'Clicks: 3', 'Impressions: 150', 'Position: 9.33'),
    'ru': ('Отчёт сервиса', 'Данные', 'Рекомендации', 'Страница', 'Клики: 3', 'Показы: 150', 'Позиция: 9.33'),
    'uk': ('Звіт сервісу', 'Дані', 'Рекомендації', 'Сторінка', 'Кліки: 3', 'Покази: 150', 'Позиція: 9.33')
}


def check(path, expected):
    lang, mode = path.stem.split('-', 1)
    title, metrics, advice, footer, *numbers = LABELS[lang]
    with fitz.open(path) as doc:
        root = doc.pdf_catalog()
        assert doc.xref_get_key(root, 'Lang') == ('string', lang)
        assert doc.xref_get_key(root, 'StructTreeRoot')[0] == 'xref'
        assert '/Marked true' in doc.xref_get_key(root, 'MarkInfo')[1]
        body = []
        for page in doc:
            ids = re.findall(rb'/MCID (\d+)', page.read_contents())
            assert ids and list(map(int, ids)) == list(range(len(ids)))
            lines = page.get_text().strip().splitlines()
            assert lines[0] == 'AIVisiory.com'
            assert lines[-1] == f'{footer} {page.number+1} / {len(doc)}'
            assert any(x.strip() for x in lines[1:-1])
            assert all(page.rect.contains(fitz.Rect(*word[:4])) for word in page.get_text('words'))
            body.extend(lines[1:-1])
        text = '\n'.join(body)
        assert text.startswith(title+' #') and '\ufffd' not in text
        if mode == 'decline_detection':
            advice = {'en':'Shared recommendation terms','ru':'Общие условия рекомендаций','uk':'Спільні умови рекомендацій'}[lang]
        elif mode in {'keyword_recommendations','keyword_research','schema','internal_links',
                      'gsc_queries','geo_readiness','gsc','ga4','ai_mentions'}:
            # These fixtures put advice immediately after the evidence for each check.
            advice, label = {
                'en': ('Evidence and checks', 'Recommendation'),
                'ru': ('Доказательства и результаты проверок', 'Рекомендация'),
                'uk': ('Докази та результати перевірок', 'Рекомендація')
            }[lang]
            assert any(line.startswith(label + ': ') and line[len(label)+2:].strip()
                       for line in body[body.index(advice)+1:]), (path.stem, 'inline advice')
        assert body.index(metrics) < body.index(advice)
        compact = ''.join(text.split())
        for field in expected:
            assert ''.join(field.split()) in compact, (path.stem, field[:50])
        if mode == 'gsc':
            extracted = subprocess.check_output(['pdftotext', path, '-'], text=True)
            for value in [*numbers, 'CTR: 2%']:
                assert value in extracted, value
        if mode == 'monitoring':
            for field in expected:
                if field.startswith(('Внесите изменение', 'Зберіть нові дані')):
                    assert any(''.join(field.split()) in ''.join(p.get_text().split()) for p in doc)
        return len(doc)


if __name__ == '__main__':
    if not __debug__:
        raise SystemExit('Assertions required')
    with tempfile.TemporaryDirectory() as folder:
        manifest = json.loads(subprocess.check_output(['php','tests/support/catalog_pdf_matrix.php',folder]))
        catalog = json.loads(Path('config/services.json').read_text())
        modes = {item['id'] for root in catalog for item in [root, *root.get('features', [])]}
        assert len(modes) == 39
        assert set(manifest) == {lang+'-'+mode for lang in LABELS for mode in modes}
        pages = 0
        for key, fields in manifest.items():
            try:
                pages += check(Path(folder)/(key+'.pdf'), fields)
            except Exception:
                print('FAILED', key)
                raise
        for bad in ('Clicks: 9999999', 'MISSING SECTION'):
            try:
                check(Path(folder)/'en-gsc.pdf', [bad])
            except AssertionError as error:
                assert error.args[0] == ('en-gsc', bad)
            else:
                raise AssertionError('Missing field accepted')
        print('PASS', len(manifest), 'reports', pages, 'pages', sum(map(len, manifest.values())), 'fields')
