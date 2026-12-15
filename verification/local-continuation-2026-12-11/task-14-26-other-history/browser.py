import json
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox', '--disable-background-networking'])
    for prefix, source in [('network', 'network-history'), ('set', 'page-set')]:
        for locale, error in [('en', 'Could not load'), ('ru', 'Не удалось загрузить'), ('ua', 'Не вдалося завантажити')]:
            page = browser.new_page()
            cfg = dict(project=1, lang=locale, text=dict(error=error, total='Total', empty='Empty'),
                       network_text=dict(open='Open'), set_text=dict(error=error, open='Open', empty='Empty'))
            page.set_content(f'''<script id="workspace-config" type="application/json">{json.dumps(cfg)}</script>
            <form id="{prefix}-filter"><input name="q"><button>Apply</button></form>
            <ul id="{prefix}-report-list"><li data-row="1">First</li></ul>
            <nav id="{prefix}-pages"><button data-page="2" data-append="1">More</button></nav>
            <div id="workflow-message"></div><div id="set-message"></div>
            <form id="page-set-form"></form><div id="page-set-inputs"></div>
            <button id="set-run"></button><button id="set-add-page"></button>
            <input id="set-csv-file"><button id="set-csv-template"></button>''')
            page.evaluate('''() => {
                window.calls=[]; window.requests=[];
                window.fetch=url=>{calls.push(new URL(url, 'https://example.invalid').searchParams.get('q'));
                    return new Promise(resolve=>requests.push(resolve));};
                window.reply=(ok,items=[],page=1)=>requests.shift()({ok,json:async()=>({items,page,pages:2,total:2})});
            }''')
            page.add_script_tag(path=str(Path('public/assets/js') / (source+'.js')))
            form = page.locator(f'#{prefix}-filter')
            rows = page.locator(f'#{prefix}-report-list [data-row]')
            form.locator('input').fill('draft')
            page.locator(f'#{prefix}-pages button').click()
            assert page.evaluate('calls') == ['']
            page.evaluate("reply(true,[{id:2,url:'https://example.org/',created_at:'2026-12-15',issues:0}],2)")
            expect(rows).to_have_count(2)
            form.locator('button').click()
            form.locator('input').fill('latest')
            form.locator('button').click()
            page.evaluate('reply(true,[])')
            page.wait_for_function('calls.length === 3')
            assert page.evaluate('calls') == ['', 'draft', 'latest']
            expect(rows).to_have_count(2)
            page.evaluate('reply(false)')
            status = page.locator(f'#{prefix}-history-message')
            expect(status).to_have_text(error)
            expect(status).to_have_attribute('role','alert')
            expect(rows).to_have_count(2)
            expect(page.locator('#workflow-message')).to_be_empty()
            expect(page.locator('#set-message')).to_be_empty()
            form.locator('button').click()
            page.evaluate('reply(true,[])')
            expect(status).to_be_empty()
            expect(page.locator(f'#{prefix}-report-list .empty')).to_be_visible()
            print(json.dumps({'history':prefix,'locale':locale,'status':'PASS'}))
            page.close()
