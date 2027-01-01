"""Search Console source reports against loopback PHP and disposable MySQL."""
from urllib.parse import urlsplit, parse_qs
import json
import os
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
with subprocess.Popen([os.environ['PHP_BIN'], '-r', fixture], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, _, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = browser.new_page()
            p.set_default_timeout(8500)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda route: route.continue_() if route.request.url.startswith(base+'/') else route.abort())
            errors = []
            p.on('pageerror', lambda err: errors.append(str(err)))
            for lang, width, title in [('ru',1440,'Ссылающиеся хосты'),('uk',390,'Хости з посиланнями'),('en',320,'Referring hosts')]:
                p.set_viewport_size(dict(width=width,height=900))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path+'#gsc-external-links').ok
                panel = p.locator('#gsc-external-links')
                if not panel.evaluate('el=>el.open'):
                    panel.locator('summary').click()
                form = panel.locator('form')
                addresses = [f'https://site-{i:02d}.example/unique-{i:02d}' for i in range(43)]
                latest = 'Linking page,Last crawled\n'+''.join(f'{s},2026-12-{i%28+1:02d}\n' for i,s in enumerate(addresses))
                sample = 'Linking page\n'+addresses[0]+'\nhttps://site-00.example/extra\nhttps://site-00.example/extra2\n'
                sample += 'https://sub.site-00.example/?ref=site-00.example\n'
                for name, kind, body in [('latest','Latest links',latest),('sample','More sample links',sample)]:
                    form.locator(f'[name={name}]').set_input_files(dict(name=f'large.example-{kind}-2026-12-31.csv',
                        mimeType='text/csv',buffer=body.encode()))

                def popup(selector):
                    with p.context.expect_page() as event:
                        form.locator(selector).click()
                    tab = event.value
                    tab.set_viewport_size(dict(width=width,height=900))
                    tab.set_default_timeout(8000)
                    tab.on('pageerror', lambda err:errors.append(str(err)))
                    tab.wait_for_load_state()
                    return tab

                def runs():
                    proc.stdin.write('count\n')
                    proc.stdin.flush()
                    return json.loads(proc.stdout.readline())[2]

                n = runs()
                preview = popup('button[type=submit]')
                expect(preview.locator('[data-link-preview-limit]')).to_have_count(1)
                expect(preview.locator('#ge-links tbody tr')).to_have_count(40)
                assert runs()==n
                preview.close()
                form.locator('[name=full_link_preview]').check()
                form.locator('[name=save_links]').check()
                summary = popup('button[type=submit]')
                expect(summary.locator('#ge-links tbody tr')).to_have_count(90)
                old = summary.locator('#search-history [data-check=backlinks]').get_attribute('href')
                summary.goto(base+old)
                assert 'unique-28' not in summary.content() and runs()==n+1
                summary.close()
                form.locator('[name=full_link_preview]').uncheck()
                form.locator('[name=save_links]').uncheck()
                tab = popup('[name=save_link_sources]')
                link = urlsplit(tab.url)
                assert 'service_report_id' in parse_qs(link.query) and link.fragment=='hosts_rows',tab.url
                assert runs()==n+2
                repeat = popup('[name=save_link_sources]')
                assert repeat.url==tab.url and runs()==n+2
                repeat.close()
                html = tab.content()
                assert 'unique-28' not in html and 'extra2' not in html
                area = tab.locator('#service-content [data-report-detail]')
                expect(area.locator('h4').first).to_have_text(title)
                hosts = area.locator('[data-grid="hosts_"]')
                pages = area.locator('[data-grid="detail_"]')
                for grid in (hosts,pages):
                    expect(grid).to_have_attribute('data-ready','1')
                    expect(grid.locator('tbody tr')).to_have_count(20)
                assert tab.evaluate('document.documentElement.scrollWidth<=innerWidth && innerWidth')==width
                if os.getenv('AIV_GRID_SCREENSHOTS'):
                    folder=Path(os.environ['AIV_GRID_SCREENSHOTS'])
                    folder.mkdir(exist_ok=True,parents=True)
                    area.evaluate('el=>window.scrollTo({top:el.getBoundingClientRect().top+scrollY-75,behavior:"instant"})')
                    tab.mouse.move(1,1)
                    tab.screenshot(path=str(folder/f'{lang}-sources.png'),animations='disabled')
                for grid,total in [(hosts,44),(pages,46)]:
                    more=grid.locator('button[data-grid-more]')
                    for count in (40,total):
                        more.click()
                        expect(grid.locator('tbody tr')).to_have_count(count)
                    expect(more).to_have_count(0)
                    assert len(set(grid.locator('tbody tr').evaluate_all('els=>els.map(x=>x.dataset.rowId)')))==total
                for grid in (hosts,pages):
                    search=grid.locator('input[type=search]')
                    search.fill('site-42')
                    expect(grid.locator('tbody tr')).to_have_count(1)
                    search.fill('')
                    expect(grid.locator('tbody tr')).to_have_count(20)
                hosts.locator('[data-grid-sort=host]').click()
                expect(hosts.locator('[data-grid-result]')).to_have_attribute('data-sort','host')
                hosts.locator('a[data-source-host="@site-00.example"]').click()
                expect(pages.locator('input[type=search]')).to_have_value('@site-00.example')
                expect(pages.locator('tbody tr')).to_have_count(3)
                assert 'sub.site-00' not in pages.inner_text()
                pages.locator('[data-grid-sort=url]').click()
                expect(pages.locator('tbody tr a').first).to_have_attribute('href','https://site-00.example/extra')
                expect(hosts.locator('tbody tr')).to_have_count(20)
                raw = tab.request.get(base+tab.locator('#service-content a[data-full-report]').get_attribute('href')).json()['result']
                assert len(raw['detail']['source_inventory']['pages'])==46
                assert not errors,errors
                assert tab.evaluate('document.documentElement.scrollWidth<=innerWidth && innerWidth')==width
                tab.close()
                print('PASS GSC source browser',lang,width,'preview, consent, saved, replay, 44 hosts, 46 sources, exact host, full JSON',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30)==0
