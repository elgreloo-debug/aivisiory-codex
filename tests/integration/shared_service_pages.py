"""Shared inventory must never enqueue an analysis or debit a wallet."""
import json
import re
from pathlib import Path
from playwright.sync_api import expect
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_,page_id=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_context(viewport={'width':375,'height':667}).new_page()
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            services=[x['id'] for x in json.loads(Path('config/services.json').read_text())]
            assert len(services)==35
            def counts():
                code="""require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();
                foreach(['service_runs','seo_jobs','local_page_reports','groq_execution_jobs','page_set_reports','wallet_ledger','seo_page_checks'] as $table)
                    echo $db->query("SELECT COUNT(*) FROM $table")->fetchColumn().';';"""
                return subprocess.check_output([os.environ['PHP_BIN'],'-r',code])
            before=counts()
            for lang,waiting in [('ru','Ожидает анализа'),('ua','Очікує аналізу'),('en','Awaiting analysis')]:
                assert page.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&focus_service=schema').ok
                panel=page.locator('#service-pages-shared')
                summary=panel.locator('summary')
                summary.focus()
                page.keyboard.press('Enter')
                page.keyboard.press('Tab')
                expect(panel.locator('form input')).to_be_focused()
                field=panel.locator('form input')
                submit=panel.locator('form button')
                note=panel.locator('form + [role=status]')
                def send():
                    field.press('Tab')
                    expect(submit).to_be_focused()
                    submit.press('Enter')
                    expect(submit).to_be_enabled()
                    expect(field).to_be_focused()
                def damaged(route):
                    if 'mode=save_page' not in (route.request.post_data or ''):
                        return route.continue_()
                    route.fulfill(status=200,json={})
                page.route('**/url-intake',damaged)
                field.fill('/unconfirmed')
                send()
                page.unroute('**/url-intake',damaged)
                expect(note).to_contain_text({'ru':'Нет подтверждения','ua':'Немає підтвердження','en':'Save not confirmed'}[lang])
                expect(field).to_have_value('/unconfirmed')
                expect(field).to_have_attribute('placeholder','https://large.example/')
                field.fill('https://other.example/')
                send()
                expect(field).to_have_attribute('aria-invalid','true')
                expect(field).to_have_accessible_description(note.inner_text())
                expect(note).to_contain_text('large.example')
                field.fill('/broken path')
                expect(field).not_to_have_attribute('aria-invalid','true')
                expect(note).to_be_empty()
                send()
                expect(field).to_have_attribute('aria-invalid','true')
                expect(note).to_contain_text({'ru':'пробел','ua':'пробіл','en':'space'}[lang])
                # A refusal for a previously submitted URL cannot invalidate a newer edit.
                def late(route):
                    if 'mode=save_page' not in (route.request.post_data or ''):
                        return route.continue_()
                    refusal=route.fetch()
                    assert refusal.status==422
                    field.fill('/corrected')
                    route.fulfill(response=refusal)
                page.route('**/url-intake',late)
                send()
                page.unroute('**/url-intake',late)
                expect(field).to_have_value('/corrected')
                expect(field).not_to_have_attribute('aria-invalid','true')
                expect(note).to_be_empty()
                print('PASS',engine,lang,'unconfirmed draft retained, domain and format errors linked, keyboard correction',flush=True)
                item=panel.locator('li').filter(has_text='/shared-product')
                panel.locator('form input').fill('/shared-product')
                with page.expect_response(lambda r:r.url.endswith('/url-intake') and 'mode=save_page' in (r.request.post_data or '')) as res:
                    page.keyboard.press('Tab')
                    expect(panel.locator('form button')).to_be_focused()
                    page.keyboard.press('Enter')
                assert res.value.ok,res.value.status
                assert res.value.json()['added']==(lang=='ru')
                expect(item).to_have_count(1)
                expect(item.locator('small')).to_have_text(waiting)
                expect(panel.locator('form input')).to_be_focused()
                item.locator('button').press('Enter')
                expect(item.locator('button')).to_have_attribute('aria-pressed','true')
                expect(page.locator('#selected-url')).to_have_text('https://large.example/shared-product')
                page.select_option('#service-select','metadata')
                expect(item.locator('small')).to_have_text(waiting)
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                csrf=page.locator('#intake-form [name=csrf]').input_value()
                print('PASS',engine,lang,'shared selector and duplicate prevention',flush=True)
            def call(**data):
                return page.request.post(base+'/aivisiory/url-intake',form={'project_id':project,'csrf':csrf,**data})
            assert call(mode='save_page',url='https://other.example/').status==422
            assert call(mode='service_pages',service='schema',project_id=99999999).status==403
            assert call(mode='service_pages',service='missing').status==422
            assert call(mode='save_page',url='/denied',csrf='invalid').status==403
            for invalid in ('2','invalid',''):
                assert call(mode='service_pages',service='schema',exact=invalid,q='/shared-product').status==422
            assert call(mode='service_pages',service='schema',exact='1',q='').status==422
            assert not call(mode='service_pages',service='schema',exact='1',q='https://large.example/SHARED-product').json()['rows']
            batch=call(mode='save',urls='\n'.join('/batch-'+str(i) for i in range(14)))
            assert batch.json()['saved_count']==14
            for invalid in (0,-1,101,'1.5','invalid'):
                assert call(mode='service_pages',service='schema',limit=invalid).status==422
            for service in services:
                entries=call(mode='service_pages',q='shared-product',service=service).json()['rows']
                assert len(entries)==1 and entries[0]['report_id'] is None,service
                assert call(mode='service_pages',q='batch-',service=service).json()['next']
            search=panel.locator('input[type=search]')
            search.fill('batch-')
            expect(panel.locator('li')).to_have_count(10)
            panel.get_by_text('Show more',exact=False).press('Enter')
            expect(panel.locator('li')).to_have_count(14)
            first_new=panel.locator('li button').nth(10)
            expect(first_new).to_be_focused()
            expect(first_new).to_be_in_viewport()
            page.keyboard.press('Shift+Tab')
            expect(panel.locator('li button').nth(9)).to_be_focused()
            panel.locator('select').select_option('old')
            expect(panel.locator('li').first.locator('button')).to_have_text('https://large.example/batch-0')
            assert counts()==before
            print('PASS 35/35 shared URLs, MySQL search, order, pagination, access, no jobs, reports or debits')
            # Only an explicit run may replace the waiting label, and only for that service.
            # The other tab has an expanded result set and an unsaved draft.
            other=page.context.new_page()
            other.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            other.set_default_timeout(7000)
            assert other.goto(f'{base}/aivisiory/analysis-workspace?lang=en&project_id={project}&focus_service=metadata').ok
            inventory=other.locator('#service-pages-shared')
            inventory.locator('summary').click()
            expect(inventory.locator('li')).to_have_count(10)
            inventory.get_by_text('Show more',exact=False).click()
            expect(inventory.locator('li')).to_have_count(16)
            draft=inventory.locator('form input')
            draft.fill('/still-editing')
            watched=inventory.locator('li').filter(has_text='/shared-product')
            watched.locator('button').click()
            expect(watched.locator('button')).to_have_attribute('aria-pressed','true')
            page.bring_to_front()
            panel.locator('form input').fill('/new-in-tab')
            panel.locator('form button').click()
            expect(panel.locator('li').first).to_contain_text('/new-in-tab')
            other.bring_to_front()
            expect(inventory.locator('li').first).to_contain_text('/new-in-tab')
            expect(inventory.locator('li')).to_have_count(17)
            expect(watched.locator('button')).to_have_attribute('aria-pressed','true')
            expect(draft).to_have_value('/still-editing')
            assert counts()==before
            print('PASS cross-tab add keeps expanded pages, selection and draft',flush=True)
            page.bring_to_front()
            search.fill('shared-product')
            expect(item.locator('small')).to_have_text('Awaiting analysis')
            page.fill('#service-html','<html><head><title>Example</title></head><body>Item</body></html>')
            page.locator('#service-run').click()
            expect(item.locator('a')).to_have_text('View report')
            ident=parse_qs(urlsplit(item.locator('a').get_attribute('href')).query)['service_report_id'][0]
            expect(item.locator('a')).to_have_accessible_name('View report · https://large.example/shared-product')
            other.bring_to_front()
            watched.locator('a').focus()
            expect(watched.locator('a')).to_be_focused()
            page.bring_to_front()
            for service in services:
                rows=call(mode='service_pages',q='shared-product',service=service).json()['rows']
                assert len(rows)==1 and (str(rows[0]['report_id'])==ident if service=='metadata' else rows[0]['report_id'] is None)
            print('PASS explicit run leaves 34 other services waiting')
            # Adding the same URL again cannot reset a report. Reanalysis is an explicit action.
            assert call(mode='save_page',url='/shared-product').json()['added'] is False
            assert str(call(mode='service_pages',service='metadata',q='shared-product').json()['rows'][0]['report_id'])==ident
            page.fill('#service-html','<html><head><title>Changed</title></head><body>Updated</body></html>')
            page.locator('#service-run').click()
            page.wait_for_url(lambda address: parse_qs(urlsplit(address).query).get('service_report_id',[ident])[0]!=ident)
            latest=parse_qs(urlsplit(page.url).query)['service_report_id'][0]
            expect(item.locator('a')).to_have_attribute('href',re.compile('service_report_id='+latest+r'(?:&|#|$)'))
            other.bring_to_front()
            expect(watched.locator('a')).to_have_attribute('href',re.compile('service_report_id='+latest+r'(?:&|#|$)'))
            expect(draft).to_have_value('/still-editing')
            expect(inventory.locator('li')).to_have_count(17)
            expect(watched.locator('a')).to_be_focused()
            # Revalidate an expanded inventory beyond one MySQL window.
            unchanged=counts()
            assert call(mode='save',urls='\n'.join('/bulk-'+str(i) for i in range(103))).json()['saved_count']==103
            inventory.locator('input[type=search]').fill('bulk-')
            expect(inventory.locator('li')).to_have_count(10)
            for size in range(20,111,10):
                inventory.get_by_text('Show more',exact=False).click()
                expect(inventory.locator('li')).to_have_count(min(size,103))
            assert call(mode='save_page',url='/bulk-103').json()['added']
            other.evaluate("window.dispatchEvent(new Event('focus'))")
            expect(inventory.locator('li')).to_have_count(104)
            assert len(set(inventory.locator('li button').all_text_contents()))==104
            expect(draft).to_have_value('/still-editing')
            assert counts()==unchanged
            print('PASS 104 filtered pages refreshed without duplicates or charges',flush=True)
            # A denial after access has changed must not leave the old links on screen.
            other.route('**/url-intake',lambda route:route.fulfill(status=403,body='{}'))
            other.evaluate("window.dispatchEvent(new Event('focus'))")
            expect(inventory.locator('li')).to_have_count(0)
            expect(inventory.get_by_text('Access to the page list was denied.')).to_be_visible()
            other.close()
            page.bring_to_front()
            # The exact URL may be older than every subpage matching its prefix.
            assert call(mode='save',urls='\n'.join('/shared-product/'+str(i) for i in range(12))).json()['saved_count']==12
            search.fill('batch-')
            expect(panel.locator('li')).to_have_count(10)
            unchanged=counts()
            panel.locator('form input').fill('/shared-product')
            panel.locator('form button').click()
            expect(search).to_have_value('https://large.example/shared-product')
            expect(panel.locator('li')).to_have_count(1)
            expect(item.locator('a')).to_have_attribute('href',re.compile('service_report_id='+latest+r'(?:&|#|$)'))
            expect(item.locator('button')).to_have_attribute('aria-pressed','true')
            assert counts()==unchanged
            print('PASS existing URL and its exact report stay visible among 12 similar paths',flush=True)
            panel.get_by_role('button',name='All pages',exact=True).press('Enter')
            expect(search).to_be_focused()
            expect(search).to_have_value('')
            expect(panel.locator('li')).to_have_count(10)
            search.fill('shared-product')
            expect(panel.locator('li').first).to_contain_text('/shared-product/11')
            panel.get_by_text('Show more',exact=False).click()
            expect(panel.locator('li')).to_have_count(13)
            item=panel.locator('li').filter(has=page.get_by_role('button',name='https://large.example/shared-product',exact=True))
            item.locator('a').press('Enter')
            page.wait_for_url('**/*#service-heading')
            expect(page.locator('#service-content h3').first).to_be_focused()
            assert parse_qs(urlsplit(page.url).query)['service_report_id']==[latest]
            print('PASS keyboard navigation to latest report heading',flush=True)
            print('PASS duplicate preserves result, repeat links to latest report')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
