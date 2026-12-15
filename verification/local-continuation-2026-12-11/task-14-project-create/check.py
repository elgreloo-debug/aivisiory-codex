import json
import os
from pathlib import Path
import re
import subprocess

from playwright.sync_api import sync_playwright

directory = Path(os.environ['AIV_LOCALE_DIR'])
command = ['docker', 'exec', '-i']
for key in ('AIVISIORY_DSN', 'AIVISIORY_DB_USER', 'AIVISIORY_DB_PASSWORD', 'AIVISIORY_DISPOSABLE_DB'):
    command.extend(['-e', key])
fixture = subprocess.Popen(command + ['aivisiory-create-local-php', 'php', str(directory/'fixture.php')], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
try:
    env = json.loads(fixture.stdout.readline())
    with sync_playwright() as p:
        auth = p.request.new_context(base_url=env['base'], extra_http_headers={'Cookie':'PHPSESSID='+env['sid']})
        for locale, lang, invalid, denied, duplicate in [
            ('en','en','Enter a website domain','Access denied','This website is already'),
            ('ru','ru','Неверный адрес сайта','Доступ запрещён','Этот сайт уже добавлен'),
            ('ua','uk','Укажіть домен сайту','Доступ заборонено','Цей сайт уже є'),
        ]:
            dashboard=auth.get('/aivisiory/dashboard?lang='+locale)
            assert dashboard.status==200
            form=re.search(r'<form[^>]*action="/aivisiory/project-create"[^>]*>(.*?)</form>',dashboard.text(),re.S).group(1)
            assert f'name="lang" value="{lang}"' in form
            csrf=re.search(r'name="csrf" value="([a-f0-9]{64})"',form).group(1)
            route='/aivisiory/project-create'
            for supplied, hostname, expected, body in [
                ('bad','new.example',403,denied),
                (csrf,'example.org/path',422,invalid),
                (csrf,'large.example',409,duplicate),
            ]:
                response=auth.post(route,form={'csrf':supplied,'hostname':hostname,'lang':locale},max_redirects=0)
                assert response.status==expected and response.text().startswith(body),(locale,response.status,response.text())
            success=auth.post(route,form={'csrf':csrf,'hostname':locale+'-new.example','lang':locale},max_redirects=0)
            assert success.status==303 and success.headers['location']=='/aivisiory/dashboard?lang='+lang
            assert locale+'-new.example' in auth.get(success.headers['location']).text()
            print(json.dumps({'locale':locale,'checks':6,'status':'PASS'}),flush=True)
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20)==0
