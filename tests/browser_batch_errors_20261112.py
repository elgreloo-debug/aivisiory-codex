"""Actual batch-import JS in Chromium; isolated HTTP responses, no provider/DB calls."""
from pathlib import Path
import json, os, sys
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright

if not __debug__:
    raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'scripts'))
from proof_output_guard import output_directory
OUT = output_directory(ROOT, os.getenv('AIVISIORY_BATCH_ERRORS_OUT', 'verification/batch-client-errors-2026-11-12/browser'))
if any(OUT.iterdir()):
    raise RuntimeError('NEW_PROOF_REQUIRED')
checks, requests, failures = [], [], []

def check(name, ok):
    assert ok, name
    checks.append(name)

def fixture(lang, completed):
    config = json.dumps({'user': 1, 'project': 2, 'csrf': 'a' * 64, 'lang': lang})
    return f'''<!doctype html><html lang="{lang}"><body>
<script id="batch-config" type="application/json">{config}</script>
<form id="batch-import-form"><input id="import-file" type="file">
<select id="import-service"><option value="gsc">GSC</option></select>
<input id="import-start"><input id="import-end"><input id="import-currency"><textarea id="import-context"></textarea>
<button id="import-new" type="submit">Import</button></form>
<select id="import-sessions"><option value="">Select</option></select>
<button id="import-resume">Resume</button><button id="import-pause">Pause</button><button id="import-cancel">Cancel</button>
<button id="import-delete-report">Delete</button><div id="import-progress" role="status" aria-live="polite"></div>
<a id="import-report" hidden>Report</a>
<script src="/reader.js"></script><script src="/client.js"></script></body></html>'''

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path='/usr/bin/chromium', headless=True, args=['--no-sandbox'])
    try:
        for lang, sentence in [('en', 'This temporary import has expired.'), ('ru', 'Срок временного импорта истёк.'), ('uk', 'Термін тимчасового імпорту минув.')]:
            for completed in [False, True]:
                context = browser.new_context()
                if completed:
                    context.add_init_script('sessionStorage.setItem("aivisiory:import:1:2", "' + 'b' * 32 + '")')
                page = context.new_page()
                page.set_default_timeout(5000)
                page.on('pageerror', lambda e: failures.append(str(e)))
                seen = []
                message = sentence + ' <img src=x onerror="window.UNSAFE=1">'
                item = {'id': 'b' * 32, 'service': 'gsc', 'state': 'COMPLETED' if completed else 'OPEN', 'rows': 1,
                        'report_id': 7 if completed else None, 'metadata': {'start': '2026-10-01', 'end': '2026-10-31'}}

                def route(r):
                    u = urlparse(r.request.url)
                    if u.path == '/':
                        r.fulfill(status=200, content_type='text/html', body=fixture(lang, completed))
                    elif u.path in ['/reader.js', '/client.js']:
                        name = 'batch-import-reader.js' if u.path == '/reader.js' else 'batch-imports.js'
                        r.fulfill(status=200, content_type='text/javascript', body=(ROOT / 'public/assets/js' / name).read_text())
                    elif u.path == '/aivisiory/api/batch-imports':
                        body = json.loads(r.request.post_data) if r.request.method == 'POST' else {k: v[0] for k, v in parse_qs(u.query).items()}
                        seen.append(body)
                        if body.get('action') == 'list':
                            r.fulfill(status=200, json={'items': [item]})
                        else:
                            r.fulfill(status=409, json={'error': 'IMPORT_EXPIRED', 'message': message, 'language': lang})
                    else:
                        r.abort()

                page.route('**/*', route)
                page.goto('http://aivisiory.test/')
                page.wait_for_function('document.querySelector("#import-sessions").options.length===2')
                if completed:
                    page.on('dialog', lambda d: d.accept())
                    page.click('#import-delete-report')
                    page.wait_for_function('document.querySelector("#import-progress").textContent.includes("<img")')
                    check('delete message ' + lang, message in page.locator('#import-progress').inner_text())
                    check('delete can retry ' + lang, page.locator('#import-delete-report').is_enabled())
                else:
                    page.click('#import-cancel')
                    page.wait_for_function('document.querySelector("#import-progress").textContent.includes("<img")')
                    check('cancel message ' + lang, message in page.locator('#import-progress').inner_text())
                    check('cancel can retry ' + lang, page.locator('#import-cancel').is_enabled())
                    page.locator('#import-progress').evaluate('(e)=>e.textContent=""')
                    page.set_input_files('#import-file', {'name': 'fixture.csv', 'mimeType': 'text/csv', 'buffer': b'date,query\n'})
                    page.click('#import-resume')
                    page.wait_for_function('document.querySelector("#import-progress").textContent.includes("<img")')
                    check('resume message ' + lang, message in page.locator('#import-progress').inner_text())
                    check('resume can retry ' + lang, page.locator('#import-resume').is_enabled())
                    page.locator('#import-progress').evaluate('(e)=>e.textContent=""')
                    page.select_option('#import-sessions', item['id'])
                    page.wait_for_function('document.querySelector("#import-progress").textContent.includes("<img")')
                    check('selection message ' + lang, message in page.locator('#import-progress').inner_text())
                check('message is plain text ' + lang + str(completed), page.locator('#import-progress img').count() == 0 and page.evaluate('window.UNSAFE===undefined'))
                check('all requests carry UI locale ' + lang + str(completed), bool(seen) and all(x.get('lang') == lang for x in seen))
                requests.extend(seen)
                context.close()
        check('no browser exceptions', not failures)
    finally:
        browser.close()
(OUT / 'report.json').write_text(json.dumps({'status': 'PASS', 'count': len(checks), 'checks': checks, 'requests': len(requests),
    'scope': 'Actual JS/Chromium with intercepted synthetic API responses, no backend/provider acceptance'}, ensure_ascii=False, indent=2) + '\n')
print(json.dumps({'status': 'PASS', 'checks': len(checks)}))
