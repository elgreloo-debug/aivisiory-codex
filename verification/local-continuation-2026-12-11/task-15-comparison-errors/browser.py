import json
from pathlib import Path
from playwright.sync_api import expect, sync_playwright

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-background-networking'])
    for locale, error in [('en','Comparison failed.'),('ru','Не удалось выполнить сравнение.'),('ua','Не вдалося виконати порівняння.')]:
        page=browser.new_page()
        config=json.dumps({'project':1,'lang':locale})
        labels=json.dumps({'error':error,'loading':'Loading','title':'Comparison','states':{'COMPARABLE':'Comparable'},'page':'Page','groups':'Groups'})
        filters=''.join(f'<label><input name="filter_{key}"></label>' for key in ['query','url','device','country','channel'])
        page.set_content(f'''<script type="application/json" id="workspace-config">{config}</script>
          <script type="application/json" id="dataset-comparison-text">{labels}</script>
          <form id="dataset-comparison-form"><input name="compare_baseline" value="1">
          <input name="compare_current" value="2"><select name="group_by"><option value="query">Query</option></select>
          {filters}<label id="dataset-metric-filter"><input name="filter_metric"></label><button id="run">Compare</button></form>
          <p id="dataset-comparison-message"></p><div id="dataset-comparison-result" tabindex="-1"></div>
          <nav id="dataset-comparison-pages"></nav><a id="dataset-comparison-pdf" hidden></a><button id="outside">Outside</button>''')
        page.evaluate("""() => {window.fetch=()=>new Promise(resolve=>window.reply=ok=>resolve({ok,json:async()=>({
            comparison:{baseline:{id:1},current:{id:2},page:1,total_pages:1,total_groups:1},
            display:{status:'COMPARABLE'}
        })}));}""")
        page.add_script_tag(path=str(Path('public/assets/js/dataset-comparison.js')))
        run=page.locator('#run')
        message=page.locator('#dataset-comparison-message')
        for outside, success in [(False,False),(True,False),(False,True),(True,True)]:
            run.focus()
            page.keyboard.press('Enter')
            expect(message).to_have_attribute('role','status')
            if outside:
                page.locator('#outside').focus()
            page.evaluate('(ok)=>reply(ok)',success)
            if success:
                expect(message).to_be_empty()
                expect(page.locator('#dataset-comparison-pdf')).to_have_attribute('href',__import__('re').compile('format=pdf'))
            else:
                expect(message).to_have_text(error)
                expect(message).to_have_attribute('role','alert')
                expect(message).to_have_attribute('aria-live','assertive')
            target='#outside' if outside else '#dataset-comparison-result' if success else '#dataset-comparison-message'
            expect(page.locator(target)).to_be_focused()
            expect(run).to_be_enabled()
        print(json.dumps({'locale':locale,'profiles':4,'status':'PASS'}),flush=True)
        page.close()
