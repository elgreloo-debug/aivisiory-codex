"""HTTP wiring check only. This does not start or certify a browser."""
from http.cookiejar import CookieJar
from urllib.request import build_opener, HTTPCookieProcessor
from urllib.parse import urlencode
from iphone import fixture, BASE, PORT, require
import re,json
local=f'http://127.0.0.1:{PORT}/aivisiory'
with fixture() as ((email,password),paths):
    client=build_opener(HTTPCookieProcessor(CookieJar()))
    for lang,expected in [('ua','uk'),('uk','uk'),('ru','ru'),('en','en'),('xx','en')]:
        with client.open(local+'/dashboard?lang='+lang+'&project_id=12345') as response:
            require('/login' in response.geturl() and 'project_id' not in response.geturl(),'guest redirect')
            require(('<html lang="'+expected+'"').encode() in response.read(),'login language '+lang)
    with client.open(local+'/login') as response:
        csrf=re.search(rb'name="csrf" value="([^"]+)"',response.read())[1].decode()
    with client.open(local+'/login',urlencode(dict(email=email,password=password,csrf=csrf,lang='ru')).encode()) as response:
        require('/login' not in response.geturl(),'form login')
    for key,url in paths:
        with client.open(url.replace(BASE,local)+'&lang=ru') as response:
            page=response.read()
            if key in ('project-effectiveness','page-check-history'):
                require(isinstance(json.loads(page),dict),key)
            else:
                require(b'<h1' in page,key)
    print('PASS HTTP login, 27 HTML and 2 JSON routes')
