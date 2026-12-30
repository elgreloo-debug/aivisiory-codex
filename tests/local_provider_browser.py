"""Offline browser test of the isolated localhost operator check. No provider traffic."""
import os, pathlib, subprocess, time, urllib.request, urllib.error
from playwright.sync_api import sync_playwright

root=pathlib.Path(__file__).resolve().parents[1]
origin='http://localhost:8787'
proc=subprocess.Popen([os.getenv('PHP_BINARY','php'),'-S','127.0.0.1:8787','scripts/local_provider_check.php'],
                      cwd=root,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
try:
    time.sleep(.5)
    assert proc.poll() is None
    for path,headers,expected in [('/',{'Host':'invalid.example'},403),('/.env',{},404),
        ('/scripts/api_auth_check.php',{},404),('/verify',{'Origin':'https://invalid.example','Content-Type':'application/json'},403)]:
        try:
            urllib.request.urlopen(urllib.request.Request(origin+path,b'{}' if path=='/verify' else None,headers),timeout=3)
            raise AssertionError(path)
        except urllib.error.HTTPError as e:
            assert e.code==expected
    with sync_playwright() as p:
        browser=p.chromium.launch(executable_path=os.environ.get('CHROMIUM_PATH'),args=['--no-sandbox'])
        page=browser.new_page()
        page.set_default_timeout(5000)
        requests=[]
        def intercept(route):
            url=route.request.url
            if url.startswith(origin+'/'):
                return route.continue_()
            if url=='https://accounts.google.com/gsi/client':
                return route.fulfill(content_type='application/javascript',body="""window.google={accounts:{oauth2:{
                    hasGrantedAllScopes:()=>true,initTokenClient:o=>({requestAccessToken:()=>o.callback(
                      window.deny?{error:'denied'}:{access_token:'dummy-test'})})
                    }}}""")
            assert route.request.method in ['OPTIONS','GET']
            h={'Access-Control-Allow-Origin':origin,'Access-Control-Allow-Headers':'Authorization'}
            if route.request.method=='OPTIONS':
                return route.fulfill(headers=h,status=204)
            assert route.request.headers.get('authorization')=='Bearer dummy-test'
            requests.append(url)
            result={'sub':'private-id','accounts':[{}],'siteEntry':[{'permissionLevel':'siteOwner'},{'permissionLevel':'siteUnverifiedUser'}],
                    'accountSummaries':[{'propertySummaries':[{}]}]}
            route.fulfill(headers=h,json=result)
        page.route('**/*',intercept)
        page.goto(origin)
        page.fill('#groq','invalid-test-only')
        page.click('button')
        page.locator('output').filter(has_text='groq').wait_for()
        assert not page.input_value('#groq') and 'invalid-test-only' not in page.inner_text('body')
        assert not requests
        page.goto(origin+'/google')
        page.fill('#client','123-test.apps.googleusercontent.com')
        page.evaluate('window.deny=true')
        page.locator('button').first.click()
        assert 'не получено' in page.locator('output').first.inner_text() and not requests
        page.evaluate('window.deny=false')
        for i in range(4):
            page.locator('button').nth(i).click()
            page.locator('#client:enabled').wait_for()
            assert ('Вход подтверждён' if i==0 else 'ресурсов — 1') in page.locator('output').nth(i).inner_text()
        assert len(set(requests))==4
        assert all(x not in page.inner_text('body') for x in ['private-id','dummy-test'])
        assert page.evaluate('localStorage.length+sessionStorage.length')==0
        browser.close()
        print('PASS localhost boundaries, cleared form, OAuth denial, 4 simulated Google reads and privacy')
finally:
    proc.terminate()
    proc.wait(timeout=5)
