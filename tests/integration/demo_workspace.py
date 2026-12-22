"""Interaction checks for the isolated HTML preview, no connected accounts."""
import os
from playwright.sync_api import sync_playwright

def exercise(page):
    page.set_default_timeout(4000)
    errors=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto('http://127.0.0.1:'+str(int(os.getenv('PUBLIC_TEST_PORT','3000')))+'/aivisiory/demo')
    nav=page.locator('.client-rail')
    def visit(key):
        if not nav.is_visible():page.click('.v-toggle')
        nav.locator(f'a[href="#{key}"]').first.click()
        page.wait_for_function('k=>document.querySelector("main").dataset.screen===k',arg=key)
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),key
    for key in nav.locator('a').evaluate_all("links=>links.map(a=>a.hash.slice(1))"):
        visit(key)
    visit('pages')
    page.select_option('#demo-page-picker','/catalog')
    page.wait_for_selector('#gauge')
    assert page.inner_text('.url').endswith('/catalog')
    page.click('a[href="#technical"]')
    page.wait_for_selector('.results')
    page.select_option('#demo-page-picker','/delivery')
    assert page.url.endswith('#technical') and '/delivery' in page.inner_text('.ux-scope')
    page.fill('.results input','no-matching-rows-here')
    assert page.locator('.ux-empty').is_visible()
    page.locator('.ux-empty button').press('Enter')
    assert page.locator('tbody tr').count()>0
    visit('new')
    page.fill('[name=domain]','https://demo.example/catalog')
    page.click('#create button')
    page.wait_for_selector('#latest')
    assert 'demo.example' in page.inner_text('#latest')
    visit('pages')
    page.fill('[name=url]','https://other.example/')
    page.click('#add-url button')
    assert page.inner_text('output')
    page.fill('[name=url]','/new-catalog')
    page.click('#add-url button')
    page.wait_for_selector('#gauge')
    assert page.inner_text('.url')=='https://demo.example/new-catalog'
    page.click('a[href="#factors"]')
    page.wait_for_selector('.results')
    assert '349' in page.inner_text('.results')
    page.fill('.results input','B02')
    assert page.locator('tbody tr').count()==1
    visit('advice')
    page.locator('.task input').first.check()
    page.reload()
    assert page.locator('.task input').first.is_checked()
    visit('google')
    page.select_option('#service0 select','1')
    page.click('#service0 button')
    assert page.locator('[data-disconnect]').count()==1
    if not nav.is_visible():page.click('.v-toggle')
    nav.locator('select').select_option('0')
    assert page.locator('[data-disconnect]').count()==0
    visit('pages')
    assert 'demo.example' not in page.inner_text('main')
    visit('44')
    page.locator('.tool-row:last-child button').click()
    assert page.locator('tbody tr').count()>8
    assert not errors,errors

if __name__=='__main__':
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=os.getenv('CHROME_BIN','/usr/bin/chromium'))
        for width in (1536,390,320):
            exercise(browser.new_page(viewport={'width':width,'height':900}))
            print('PASS',width)
        browser.close()
