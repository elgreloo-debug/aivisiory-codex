"""Check project warnings without manual page comparison."""
import json
import os
import subprocess
from urllib.parse import parse_qs, quote, urlsplit
from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/page_language.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,target,news=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_context(viewport={'width':375,'height':667}).new_page()
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            saved={}
            def verify_report(href,lang,path,archived=False):
                query=parse_qs(urlsplit(href).query)
                assert query['lang']==[lang] and query['project_id']==[str(project)]
                assert page.url==href
                expect(page.locator('#snapshot > strong')).to_have_text('https://large.example'+path)
                assert page.locator('#snapshot > small').inner_text().endswith('#'+query['check_id'][0])
                assert page.locator('html').get_attribute('lang')==lang
                assert page.locator('#latest-report').count()==int(archived)
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                assert not errors,errors
            for lang,label,hint in [('ru','Дубль текста','Проверьте перевод'),('uk','Дубль тексту','Перевірте переклад'),('en','Duplicate text','Check translation')]:
                url=f'{base}/aivisiory/dashboard?project_id={project}&lang={lang}'
                assert page.goto(url).ok
                page.locator('.av-language').wait_for(state='attached')
                row=page.locator(f'.av-url[data-page-id="{target}"]')
                assert row.locator('a.page-warning').inner_text()==label+' · /contacts/ →'
                assert hint in row.locator('span.page-warning').inner_text()
                declared=page.locator(f'.av-url[data-page-id="{news}"]')
                assert declared.locator('span.page-warning').count()==1,(lang,declared.inner_text())
                assert hint in declared.locator('span.page-warning').inner_text()
                mismatch=page.locator('a.page-language-conflict')
                expect(mismatch).to_have_count(1)
                assert '/ru/' in mismatch.inner_text() and 'uk-UA' in mismatch.inner_text()
                assert {'ru':'Язык','uk':'Мова','en':'Language'}[lang] in mismatch.inner_text()
                language_href=mismatch.evaluate('a=>a.href')
                assert language_href.endswith('#factor-N11')
                assert page.locator('.av-url .page-warning').count()==5
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                saved[lang]=page.locator('a.page-warning',has_text='/ru/contacts/').evaluate('a=>a.href')
                assert parse_qs(urlsplit(saved[lang]).query)['url_id']==[str(target)]
                page.locator('#av-page-query').fill('ru/contacts')
                expect(page.locator('.av-url')).to_have_count(1)
                with page.expect_response(lambda r:'queue_fragment=1' in r.url) as sorted_rows:
                    page.locator('[data-queue-nav=sort][data-key=date]').click()
                assert sorted_rows.value.json()['query']['queue_sort']=='date'
                expect(page.locator('#av-page-results')).to_have_attribute('aria-busy','false')
                assert page.locator('.av-url').count()==1 and row.locator('.page-warning').count()==2
                assert not errors,errors
                sort=page.locator('[data-queue-nav=sort][data-key=issues]')
                sort.focus()
                with page.expect_response(lambda r:'queue_fragment=1' in r.url) as ordered:
                    sort.press('Enter')
                assert ordered.value.json()['query']['queue_sort']=='issues'
                expect(page.locator('#av-page-results')).to_have_attribute('aria-busy','false')
                assert sort.evaluate('e=>e===document.activeElement'),page.evaluate('document.activeElement.outerHTML.slice(0,230)')
                clear=page.locator('[data-queue-nav=filter][data-key=clear]')
                with page.expect_response(lambda r:'queue_fragment=1' in r.url) as filtered:
                    clear.press('Enter')
                assert filtered.value.json()['query']['queue']=='clear'
                expect(clear).to_have_attribute('aria-current','true')
                assert 'HTML' in clear.inner_text(),clear.inner_text()
                assert row.locator('.page-warning').count()==2
                assert page.locator('#av-page-results .av-check-scope').is_visible()
                assert row.locator('a.av-clear').inner_text()=='HTML · 100/100'
                assert clear.evaluate('e=>document.activeElement===e')
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                picker=page.locator('#active-project')
                other=picker.locator('option',has_text='second.example').get_attribute('value')
                with page.expect_navigation() as switched:
                    picker.select_option(other)
                assert switched.value.ok and picker.input_value()==other
                expect(page.locator('.av-url .page-warning')).to_have_count(0)
                assert 'queue_search' not in page.url
                with page.expect_navigation() as switched:
                    picker.select_option(str(project))
                assert switched.value.ok and picker.input_value()==str(project)
                expect(row.locator('.page-warning')).to_have_count(2)
                print('PASS',engine,lang,'project switch resets search and warnings',flush=True)
                peer=row.locator('a.page-warning')
                href=peer.evaluate('a=>a.href')
                with page.expect_navigation() as jump:
                    peer.click()
                assert jump.value.ok
                verify_report(href,lang,'/contacts/')
                assert page.goto(language_href).ok
                verify_report(language_href,lang,'/ru/empty/')
                page.locator('#factor-N11[open]').wait_for()
                assert 'uk-UA' in page.locator('#factor-N11').text_content()
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                print('PASS',engine,lang,'automatic duplicate and language warnings, filtered URL',flush=True)
            proc.stdin.write('partial\n')
            proc.stdin.flush()
            assert proc.stdout.readline().strip()=='ok'
            assert page.goto(url).ok
            assert row.locator('span.page-warning').count()==1 and not page.locator('a.page-warning').count()
            for locale,href in saved.items():
                assert page.goto(href).ok
                verify_report(href,locale,'/ru/contacts/',archived=True)
                current=page.locator('#latest-report').evaluate('a=>a.href')
                assert parse_qs(urlsplit(current).query)['check_id']!=parse_qs(urlsplit(href).query)['check_id']
                with page.expect_navigation() as jump:
                    page.locator('#latest-report').click()
                assert jump.value.ok
                verify_report(current,locale,'/ru/contacts/')
                print('PASS',engine,locale,'pinned duplicate, archived and current report',flush=True)
            for cmd in ['stale','fixed','delayed-text','fixed']:
                proc.stdin.write(cmd+'\n')
                proc.stdin.flush()
                assert proc.stdout.readline().strip()=='ok'
                assert page.goto(url).ok
                assert page.locator('.av-url').count()==4
                assert not page.locator('.page-warning').count(),(cmd,page.locator('.page-warning').all_text_contents())
            proc.stdin.write('regional\n')
            proc.stdin.flush()
            assert proc.stdout.readline().strip()=='ok'
            assert page.goto(url+'&queue_search=offers').ok
            assert page.locator('.av-url').count()==2
            assert page.locator('a.page-warning:not(.page-language-conflict)').count()==2
            assert page.locator('a.page-language-conflict').count()==1
            assert page.locator('span.page-warning').count()==1
            assert '/ru-UA/offers/' in page.locator('.av-url:has(span.page-warning)').inner_text()
            for term in ['mixed','unknown']:
                assert page.goto(url+'&queue_search='+term).ok
                assert page.locator('.av-url').count()==1 and not page.locator('.page-warning').count()
            assert not errors,errors
            print('PASS',engine,'regional routes, copied lang tag, mixed text and absent language',flush=True)
            for command in ('alternates','wrong-address','translated'):
                proc.stdin.write(command+'\n')
                proc.stdin.flush()
                assert proc.stdout.readline().strip()=='ok'
                for path,peer in [('/catalog/','/ru/catalog'),('/ru/catalog','/catalog/'),('/','/ru'),('/ru','/'),('/catalog/?type=oil',None)]:
                    assert page.goto(url+'&queue_sort=url&queue_dir=asc&queue_search='+quote('large.example'+path,safe='')).ok
                    addresses=page.locator('.av-url > a:first-child').evaluate_all('links=>links.map(a=>a.firstChild.textContent)')
                    row=page.locator('.av-url').nth(addresses.index('https://large.example'+path))
                    if command=='translated' or peer is None or (command=='wrong-address' and 'catalog' in path):
                        expect(row.locator('.page-warning')).to_have_count(0)
                    else:
                        link=row.locator('a.page-warning')
                        expect(link).to_have_text('Duplicate text · '+peer+' →')
                        own=parse_qs(urlsplit(row.locator('a').first.get_attribute('href')).query)
                        linked=parse_qs(urlsplit(link.get_attribute('href')).query)
                        assert own['check_id']!=linked['check_id'] and own['url_id']!=linked['url_id']
                        expect(row.locator('span.page-warning')).to_have_count(int(path.startswith('/ru')))
                print('PASS',engine,command,'slash variants, home pages and query isolation',flush=True)
            proc.stdin.write('english\n')
            proc.stdin.flush()
            assert proc.stdout.readline().strip()=='ok'
            for locale,marker in [('ru','Проверьте перевод'),('uk','Перевірте переклад'),('en','Check translation')]:
                for term,count in [('parts',1),('shipping',1),('delivery',2),('correct',0),('brands',0),('bilingual',0)]:
                    assert page.goto(f'{base}/aivisiory/dashboard?project_id={project}&lang={locale}&queue_search={term}').ok
                    expect(page.locator('.av-url')).to_have_count(2 if term in ('parts','delivery') else 1)
                    flags=page.locator('span.page-warning')
                    assert flags.count()==count,(locale,term,flags.all_text_contents())
                    observed={'parts':0,'shipping':1,'delivery':2}.get(term)
                    if count:
                        names={'ru':['украинский','русский','английский'],
                               'uk':['українську','російську','англійську'],
                               'en':['Ukrainian','Russian','English']}
                        assert all(text.startswith(marker+' · ') and text.endswith(names[locale][observed])
                                   for text in flags.all_text_contents())
                    if term=='parts':
                        expect(page.locator('a.page-warning')).to_have_count(2)
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                print('PASS',engine,locale,'English, Ukrainian and Russian content, mixed pages and brand names',flush=True)
            proc.stdin.write('instructions\n')
            proc.stdin.flush()
            assert proc.stdout.readline().strip()=='ok'
            for locale,uk,ru in [('ru','украинский','русский'),('uk','українську','російську'),('en','Ukrainian','Russian')]:
                route=f'{base}/aivisiory/dashboard?project_id={project}&lang={locale}&queue_search='
                assert page.goto(route+'instructions-').ok
                rows=page.locator('.av-url')
                expect(rows).to_have_count(4)
                for row in rows.all():
                    path=urlsplit(row.locator('a').first.evaluate('a=>a.firstChild.textContent')).path
                    flag=row.locator('span.page-warning')
                    assert flag.count()==1 and flag.inner_text().endswith(uk if path.startswith('/ru/') else ru),path
                assert page.goto(route+'neutral-').ok
                expect(rows).to_have_count(4)
                expect(rows.locator('.page-warning')).to_have_count(0)
                assert page.goto(route+'nav-').ok
                expect(rows).to_have_count(4)
                for row in rows.all():
                    path=urlsplit(row.locator('a').first.evaluate('a=>a.firstChild.textContent')).path
                    flag=row.locator('span.page-warning')
                    if path.endswith('/nav-order/'):
                        assert flag.count()==1 and flag.inner_text().endswith(uk if path.startswith('/ru/') else ru),path
                    else:
                        assert flag.count()==0,path
                print('PASS',engine,locale,'language selector, menu and mixed copy',flush=True)
                print('PASS',engine,locale,'order instructions, repeated words, mixed and translated text',flush=True)
            assert not errors,errors
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
