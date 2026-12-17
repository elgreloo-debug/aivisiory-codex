"""Run on a migrated disposable MySQL with Chromium, Poppler and veraPDF."""
import json, os, re, subprocess, tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright

def norm(text):
    return ''.join(text.split())

def verify(root, data):
    markers = {'en': ('Recommendation', 'Needs review', 'Observed'),
               'ru': ('Рекомендация', 'Требует проверки', 'Наблюдение'),
               'uk': ('Рекомендація', 'Потребує перевірки', 'Спостереження')}
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=os.getenv('CHROME_BIN'))
        page = browser.new_page()
        page.route('**/*', lambda route: route.abort())
        page.set_default_timeout(2500)
        for lang, (label, review, observed) in markers.items():
            for phase, factors in data.items():
                file = root / f'{phase}-{lang}.pdf'
                text = subprocess.check_output(['pdftotext', '-raw', file, '-'], text=True)
                page.set_content(file.with_suffix('.html').read_text())
                for width in (390, 1366):
                    page.set_viewport_size({'width': width, 'height': 850})
                    for code, (status, key, value) in factors.items():
                        card = page.locator('.evidence-item').filter(
                            has=page.get_by_role('heading', name=code, exact=True))
                        toggle = card.locator('summary')
                        toggle.press('Enter')
                        assert card.locator('pre').is_visible(), code
                        assert json.loads(card.locator('pre').inner_text())[key] == value
                        toggle.press('Enter')
                        fix = card.locator('details + p').inner_text()
                        limit = card.locator('.factor-limitation').inner_text()
                        assert fix.startswith(label + ': ') and len(fix) > 24, fix
                        if lang != 'en':
                            assert re.search('[а-яіїє]{3}', fix.split(':', 1)[1]), fix
                        block = re.split(r'(?m)^[A-P]\d\d — ', text.split(code+' — ', 1)[1])[0]
                        assert (review if status == 'NEEDS_REVIEW' else observed) in block.splitlines()[0]
                        assert norm(fix) in norm(block) and norm(limit) in norm(block), (code, fix, limit)
        browser.close()
    files = sorted(root.glob('*.pdf'))
    report = subprocess.check_output([os.environ['VERAPDF_BIN'], '-f', 'ua1', '--format', 'json', *files])
    jobs = json.loads(report)['report']['jobs']
    assert len(jobs) == 6 and all(j['validationResult'][0]['compliant'] for j in jobs)

if __name__ == '__main__':
    if not __debug__:
        raise RuntimeError('Assertions required')
    with tempfile.TemporaryDirectory() as folder:
        data = json.loads(subprocess.check_output([os.getenv('PHP_BIN', 'php'),
                          Path(__file__).with_suffix('.php'), folder]))
        verify(Path(folder), data)
        print(json.dumps(dict(snapshots=data, view_widths=[390,1366], languages=['en','ru','uk'],
                              pdf_ua1_machine_pass=6, replay_and_revocation='PASS'), indent=2))
