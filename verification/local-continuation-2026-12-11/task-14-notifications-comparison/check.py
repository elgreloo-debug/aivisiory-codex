import json
import os
from pathlib import Path
import subprocess
from urllib.parse import urlencode

from playwright.sync_api import sync_playwright

directory = Path(os.environ['AIV_LOCALE_DIR'])
command = ['docker', 'exec', '-i']
for key in ('AIVISIORY_DSN', 'AIVISIORY_DB_USER', 'AIVISIORY_DB_PASSWORD', 'AIVISIORY_DISPOSABLE_DB'):
    command.extend(['-e', key])
fixture = subprocess.Popen(command + ['aivisiory-locale-errors-php','php',str(directory/'fixture.php')],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
try:
    env=json.loads(fixture.stdout.readline())
    with sync_playwright() as playwright:
        public=playwright.request.new_context(base_url=env['base'])
        auth=playwright.request.new_context(base_url=env['base'],extra_http_headers={'Cookie':'PHPSESSID='+env['sid']})
        for lang, html, title, signin, denied in (
            ('en','en','Notifications','Sign in required.','Request rejected.'),
            ('ru','ru','Уведомления','Войдите, чтобы открыть уведомления.','Запрос отклонён.'),
            ('ua','uk','Сповіщення','Увійдіть, щоб відкрити сповіщення.','Запит відхилено.'),
        ):
            notifications='/aivisiory/dashboard/notifications?'+urlencode({'lang':lang})
            page=auth.get(notifications)
            assert page.status==200 and f'lang="{html}"' in page.text() and title in page.text()
            rejected=public.get(notifications)
            assert rejected.status==401 and rejected.text()==signin
            rejected=auth.post(notifications,form={'lang':lang,'action':'read','notification_id':'1'})
            assert rejected.status==403 and rejected.text()==denied
            comparison='/aivisiory/project-seo-comparison?'+urlencode({'lang':lang,'project_id':env['project']})
            page=auth.get(comparison)
            assert page.status==200 and f'lang="{html}"' in page.text()
            print(json.dumps({'locale':lang,'checks':4,'status':'PASS'}),flush=True)
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20)==0
