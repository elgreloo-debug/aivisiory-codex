import json, os, subprocess, sys
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect
d=Path(os.environ['AIV_CONTRAST_DIR'])
command=['docker','exec','-i','-e','PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/workspace/work/aivisiory-checks/bin']
for key in ('AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD','AIVISIORY_DISPOSABLE_DB'):
    command+=['-e',key]
fixture=subprocess.Popen(command+['aivisiory-dec14-rules-php','php',str(d/'fixture.php'),'--http'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
try:
    for line in fixture.stdout:
        if line.startswith('{'):
            ids=json.loads(line)
            break
        print(line.strip(),flush=True)
    else:
        raise RuntimeError('Fixture did not start')
    with sync_playwright() as p:
        browser=p.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-background-networking','--no-proxy-server'])
        for width in (390,):
            context=browser.new_context(viewport={'width':width,'height':900})
            context.add_cookies([dict(name='PHPSESSID',value=ids['sid'],url=ids['base'],httpOnly=True)])
            context.route('**/*',lambda r:r.continue_() if urlsplit(r.request.url).netloc==urlsplit(ids['base']).netloc else r.abort())
            page=context.new_page()
            for index,rid in enumerate(ids['reports']):
                locale=('en','ru','ua')[index//5]
                response=page.goto(f"{ids['base']}/aivisiory/analysis-workspace?project_id={ids['project']}&lang={locale}&service_report_id={rid}")
                assert response.status==200
                report=page.locator('#service-content')
                for factor in ('A28','G27','H16','I05'):
                    expect(report).to_contain_text(factor)
                pdf=page.locator('#service-pdf').get_attribute('href')
                assert pdf and 'format=pdf' in pdf
                reply=context.request.get(ids['base']+pdf)
                assert reply.status==200 and reply.body().startswith(b'%PDF-')
                print(json.dumps(dict(locale=locale,case=index%5,factors=['A28','G27','H16','I05'],cabinet_and_pdf='PASS')),flush=True)
            context.close()
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20)==0
