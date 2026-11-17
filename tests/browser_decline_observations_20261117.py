"""Isolated actual observation renderer; no network or paid services."""
from pathlib import Path
import argparse, json
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
p = argparse.ArgumentParser(); p.add_argument('--out', required=True); args = p.parse_args()
out = (root / args.out).resolve()
if not out.is_relative_to(root / 'verification') or (out/'browser.json').exists():
    raise RuntimeError('NEW_VERIFICATION_OUTPUT_REQUIRED')
fixtures = json.loads((out/'fixtures.json').read_text())
source = (root/'public/assets/js/service-workbench.js').read_text()
helper = next(line for line in source.splitlines() if line.startswith(' const add='))
renderer = next(line for line in source.splitlines() if line.startswith(' function renderDeclineObservations('))
checks = 0
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox'])
    page = browser.new_page(); errors=[]; page.on('pageerror', lambda e: errors.append(str(e)))
    for fixture in fixtures:
        page.set_content('<main id="result"></main>')
        page.evaluate('''([f,script])=>{const c={service_decline_labels:f.labels};eval(script+';renderDeclineObservations(document.getElementById("result"),f.result);');}''', [fixture, helper+'\n'+renderer])
        expected = fixture['result']['metrics']['alerts']
        assert page.locator('table').count() == int(expected > 0); checks += 1
        if expected:
            assert page.locator('caption').inner_text() == fixture['labels']['caption']; checks += 1
            assert page.locator('th[scope="col"]').count() == 6; checks += 1
            assert page.locator('tbody tr').count() == expected; checks += 1
            assert page.locator('tbody td').all_inner_texts() == ['2026-01-01','2026-01-02','100','80','-20','1']; checks += 1
            assert page.locator('table').is_visible(); checks += 1
        assert page.locator('button,a').count() == 0; checks += 1
    fixture = fixtures[0]
    fixture['result']['detail']['alerts'][0]['date'] = '<img src=x onerror="window.injected=true">'
    page.set_content('<main id="result"></main>')
    page.evaluate('''([f,script])=>{const c={service_decline_labels:f.labels};eval(script+';renderDeclineObservations(document.getElementById("result"),f.result);');}''', [fixture, helper+'\n'+renderer])
    assert page.locator('img').count()==0 and page.evaluate('window.injected') is None; checks += 1
    assert not errors, errors; checks += 1
    browser.close()
report={'status':'PASS','checks':checks,'profiles':len(fixtures),'scope':'Actual isolated client renderer with production results/labels,EN/RU/UA,normal/sampled/no-alert,visible values and escaping;not full browser HTTP/mobile/manual/PDFUA acceptance'}
(out/'browser.json').write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
