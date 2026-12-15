import json
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox', '--disable-background-networking'])
    for locale, select, empty, file_error in (
        ('en', 'Select a page.', 'Enter two pages.', 'Invalid file.'),
        ('ru', 'Выберите страницу.', 'Введите две страницы.', 'Некорректный файл.'),
        ('ua', 'Виберіть сторінку.', 'Введіть дві сторінки.', 'Некоректний файл.'),
    ):
        page = browser.new_page()
        cfg = dict(project=1, lang=locale, text={}, set_text=dict(select=select, empty=empty, csv_error=file_error))
        page.set_content(f'''<script id="workspace-config" type="application/json">{json.dumps(cfg)}</script>
          <section id="page-set-panel"><form id="page-set-form">
          <div id="page-set-inputs"></div><button id="set-run">Run</button></form>
          <input id="selected-url-id" value=""><span id="selected-url"></span>
          <button id="set-add-page">Add</button><input id="set-csv-file" type="file">
          <button id="set-csv-template">Template</button><p id="set-message"></p>
          <ul id="set-report-list"></ul><nav id="set-pages"></nav><form id="set-filter"></form></section>
          <button id="elsewhere">Outside</button>''')
        page.add_script_tag(path=str(Path('public/assets/js/page-set.js')))
        message = page.locator('#set-message')
        for button, expected in [('#set-add-page', select), ('#set-run', empty)]:
            page.locator(button).focus()
            page.keyboard.press('Enter')
            expect(message).to_have_text(expected)
            expect(message).to_have_attribute('role', 'alert')
            expect(message).to_have_attribute('aria-live', 'assertive')
            expect(message).to_be_focused()
        page.locator('#elsewhere').focus()
        page.locator('#set-csv-file').set_input_files({'name':'invalid.json','mimeType':'application/json','buffer':b'{"wrong":true}'})
        expect(message).to_have_text(file_error)
        expect(page.locator('#elsewhere')).to_be_focused()
        print(json.dumps({'locale':locale,'checks':10,'status':'PASS'}),flush=True)
        page.close()
