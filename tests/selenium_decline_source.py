"""Independent GeckoDriver reproduction using a stock Firefox and real pointer events."""
import json
import os
from pathlib import Path
import shutil
import tempfile
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.common.keys import Keys
from selenium.webdriver.common.action_chains import ActionChains
from selenium.webdriver.support.ui import Select
from decline_source_fixture import FORM, INIT, schema, functions, collector

if not __debug__:
    raise RuntimeError('ASSERTIONS_REQUIRED')
out = Path(os.environ.get('DECLINE_ARTIFACTS') or tempfile.mkdtemp()) / 'selenium'
out.mkdir(parents=True, exist_ok=True)
options = webdriver.FirefoxOptions()
options.add_argument('-headless')
options.binary_location = os.environ.get('FIREFOX_BIN') or shutil.which('firefox') or shutil.which('firefox-esr')
driver = os.environ.get('GECKODRIVER') or shutil.which('geckodriver')
if not driver or not options.binary_location:
    raise RuntimeError('Firefox and GeckoDriver required on PATH')
service = webdriver.FirefoxService(executable_path=driver, log_output=str(out/'gecko.log'))
profiles = []
with webdriver.Firefox(service=service, options=options) as browser:
    js = browser.execute_script
    def field(key):
        return browser.find_element(By.ID, 'service-'+key)

    def apply():
        button = field('source-apply')
        js("arguments[0].scrollIntoView({block:'center'});window.clicked=false;"
           "arguments[0].addEventListener('click',e=>window.clicked=e.isTrusted&&e.detail>0,{once:true})", button)
        ActionChains(browser).move_to_element(button).click().perform()
        assert js('return window.clicked'), 'Trusted mouse click required'

    def filters():
        return js("return collectProfileData({})._source_context.filters")

    browser.set_window_size(1440, 1100)
    for lang in ('en','ru','ua'):
        for width in (390,1280):
            name = f'{lang}-{width}'
            print('start', name, flush=True)
            browser.get('about:blank')
            frame = js("let f=document.createElement('iframe');f.width=arguments[0];f.height=844;document.body.append(f);return f", width)
            browser.switch_to.frame(frame)
            try:
                assert js('return innerWidth') == width
                js('document.body.innerHTML=arguments[0];('+INIT+')(arguments[1])', FORM, [schema,lang,functions,collector])
                Select(field('input-branch')).select_by_value('1')
                field('field-history').send_keys('[{"date":"2026-01-01","value":100},{"date":"2026-01-02","value":50}]')
                field('content-page_url').send_keys('https://example.com/article')
                Select(field('content-metric')).select_by_value('clicks')
                field('content-timezone').send_keys('UTC')
                field('content-complete').click()
                apply()
                assert not field('field-_source_context').get_property('value')
                field('source-property').send_keys('example.com')
                field('source-timezone').send_keys('UTC')
                box = field('source-filters')
                box.send_keys('device=mobile')
                field('source-complete').click()
                Select(field('source-sampled')).select_by_value('false')
                apply()
                assert filters() == {'device':'mobile'}
                box.send_keys(Keys.END,Keys.ENTER,'device=desktop')
                apply()
                assert js('return arguments[0].validity.customError && document.activeElement===arguments[0]',box)
                assert filters() == {'device':'mobile'}
                browser.save_screenshot(str(out/f'{name}-rejected.png'))
                assert field('source-error').text == box.get_property('validationMessage')
                assert box.get_attribute('aria-invalid') == 'true'
                box.click()
                box.clear()
                box.send_keys('country=UA',Keys.ENTER,'device=mobile')
                assert box.get_property('value') == 'country=UA\ndevice=mobile', box.get_property('value')
                apply()
                assert js('return arguments[0].checkValidity()',box)
                assert not field('source-error').text and box.get_attribute('aria-invalid') is None
                assert filters() == {'country':'UA','device':'mobile'}
                browser.save_screenshot(str(out/f'{name}-corrected.png'))
                profiles.append(name)
            except Exception:
                browser.save_screenshot(str(out/f'{name}-failure.png'))
                raise
            finally:
                browser.switch_to.default_content()
    result = dict(status='PASS', profiles=profiles, browser=browser.capabilities['browserVersion'],
                  driver=browser.capabilities['moz:geckodriverVersion'], scope='isolated source metadata, native pointer')
    (out/'result.json').write_text(json.dumps(result, indent=2))
    print(json.dumps(result))
