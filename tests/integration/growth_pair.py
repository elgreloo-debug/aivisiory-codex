"""Run against migrated disposable MySQL with PHP_BIN, CHROME_BIN and VERAPDF_BIN."""
import json, os, re, subprocess, tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright

if not __debug__:
    raise RuntimeError('Assertions required')
with tempfile.TemporaryDirectory() as directory, sync_playwright() as pw:
    root = Path(directory)
    cases = json.loads(subprocess.check_output([os.environ['PHP_BIN'], Path(__file__).with_suffix('.php'), root]))
    assert len(cases) == 8
    browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
    page = browser.new_page()
    page.route('**/*', lambda route: route.abort())
    page.set_default_timeout(3000)
    for case, (status, count) in cases.items():
        factor, phase = case.split('-')
        for lang, terms in {
            'en': ('Low CTR', 'Ranking range', 'incomplete or sampled', 'Recommendation'),
            'ru': ('Низкий CTR', 'Диапазон позиций', 'неполные или выборочные', 'Рекомендация'),
            'uk': ('Низький CTR', 'Діапазон позицій', 'неповні або вибіркові', 'Рекомендація')
        }.items():
            pdf = root / f'{case}-{lang}.pdf'
            text = subprocess.check_output(['pdftotext', '-raw', pdf, '-'], text=True)
            page.set_content(pdf.with_suffix('.html').read_text())
            for surface in (page.locator('body').inner_text(), text):
                flat = ' '.join(surface.split())
                assert factor in flat and terms[3] in flat and '2026-10-01' in flat and '2026-10-02' in flat
                assert (terms[int(factor == 'P02')] in flat) == (phase == 'before'), (case, lang, 'advice')
                assert (terms[2] in flat) == (status == 'NOT_MEASURED'), (case, lang, 'quality')
            assert ('Blue chair' in text) == bool(count)
            assert re.search(r'candidate count: '+str(count)+r'\b', text)
            card = page.locator('.evidence-item').filter(has=page.get_by_role('heading', name=factor, exact=True))
            for width in (360, 1366):
                page.set_viewport_size({'width':width,'height':800})
                toggle = card.locator('summary')
                toggle.press('Enter')
                assert card.locator('pre').is_visible()
                assert json.loads(card.locator('pre').inner_text())['candidate_count'] == count
                toggle.press('Enter')
                assert toggle.evaluate('e=>e===document.activeElement')
            if phase == 'before':
                page.locator('.recommendation summary').press('Enter')
                for surface in (text, page.locator('.recommendation').inner_text()):
                    assert 'Blue chair' in surface and 'Review evidence, date range' not in surface
                    assert 'NOT_ESTIMATED' not in surface
    browser.close()
    files = sorted(root.glob('*.pdf'))
    report = subprocess.check_output([os.environ['VERAPDF_BIN'],'-f','ua1','--format','json',*files])
    jobs = json.loads(report)['report']['jobs']
    assert len(jobs) == 24 and all(j['validationResult'][0]['compliant'] for j in jobs)
    print(json.dumps(dict(cases=cases, locales=['en','ru','uk'], widths=[360,1366], pdf_ua1=24, history_replay_revocation='PASS')))
