import json
import os
import re
from pathlib import Path
import subprocess
from urllib.parse import urlencode

from playwright.sync_api import sync_playwright

directory = Path(os.environ['AIV_LOCALE_DIR'])
command = ['docker', 'exec', '-i']
for key in ('AIVISIORY_DSN', 'AIVISIORY_DB_USER', 'AIVISIORY_DB_PASSWORD', 'AIVISIORY_DISPOSABLE_DB'):
    command.extend(['-e', key])
fixture = subprocess.Popen(command + ['aivisiory-archive-roundtrip-php','php',str(directory/'fixture.php')],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
try:
    env=json.loads(fixture.stdout.readline())
    with sync_playwright() as playwright:
        public=playwright.request.new_context(base_url=env['base'])
        auth=playwright.request.new_context(base_url=env['base'],extra_http_headers={'Cookie':'PHPSESSID='+env['sid']})
        for lang, html, title, signin, denied in (
            ('en','en','Archived projects','Access denied.','Request rejected.'),
            ('ru','ru','Архив проектов','Доступ запрещён.','Запрос отклонён.'),
            ('ua','uk','Архів проєктів','Доступ заборонено.','Запит відхилено.'),
        ):
            route='/aivisiory/project-archives?'+urlencode({'lang':lang})
            page=auth.get(route)
            assert page.status==200 and f'lang="{html}"' in page.text() and title in page.text()
            rejected=public.get(route)
            assert rejected.status==401 and rejected.text()==signin
            project=env['project']
            dashboard=auth.get('/aivisiory/dashboard?lang='+lang)
            assert dashboard.status==200
            csrf=re.search(r'name="csrf" value="([a-f0-9]{64})"',dashboard.text()).group(1)
            payload={'project_id':project,'lang':lang,'csrf':csrf}
            archived=auth.post('/aivisiory/project-archive',form=payload,max_redirects=0)
            assert archived.status==303 and archived.headers['location'].endswith('?lang='+html)
            page=auth.get(route)
            assert page.status==200 and 'large.example' in page.text()
            assert f'name="lang" value="{html}"' in page.text()
            restored=auth.post('/aivisiory/project-restore',form=payload,max_redirects=0)
            assert restored.status==303 and restored.headers['location'].endswith('?lang='+html)
            page=auth.get(route)
            assert page.status==200 and 'large.example' not in page.text()
            print(json.dumps({'locale':lang,'checks':7,'status':'PASS'}),flush=True)
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20)==0
