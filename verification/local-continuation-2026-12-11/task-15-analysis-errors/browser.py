import json
from pathlib import Path
from playwright.sync_api import expect, sync_playwright

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-background-networking'])
    for lang, expired in [('en','Your session expired.'),('ru','Сеанс завершён.'),('ua','Сеанс завершено.')]:
        page = browser.new_page()
        cfg = dict(project=1,lang=lang,text=dict(loading='Loading',save_failed='Save failed'),report_errors=dict(unauthenticated=expired))
        page.set_content(f'''<script id="workspace-config" type="application/json">{json.dumps(cfg)}</script>
        <p id="workflow-message"></p><form id="url-filter"></form><form id="report-filter"></form>
        <form id="intake-form"></form><button id="save-urls"></button>
        <input id="selected-url-id" value="1"><form id="saved-analysis-form">
        <textarea id="analysis-html">example</textarea><button id="analyze-save">Save</button></form>
        <button id="copy-saved-plan"></button><button id="other">Outside</button>''')
        page.evaluate("""() => {window.fetch=()=>new Promise(resolve=>window.reply=()=>resolve({ok:false,status:401,json:async()=>({})}));}""")
        page.add_script_tag(path=str(Path('public/assets/js/analysis-workspace.js')))
        button=page.locator('#analyze-save')
        message=page.locator('#workflow-message')
        for leave in (False,True):
            button.focus()
            page.keyboard.press('Enter')
            expect(message).to_have_attribute('role','status')
            if leave:
                page.locator('#other').focus()
            page.evaluate('reply()')
            expect(message).to_have_text(expired)
            expect(message).to_have_attribute('role','alert')
            expect(message).to_have_attribute('aria-live','assertive')
            expect(page.locator('#other') if leave else message).to_be_focused()
            expect(button).to_be_enabled()
        print(json.dumps({'locale':lang,'status':'PASS','profiles':2}),flush=True)
        page.close()
