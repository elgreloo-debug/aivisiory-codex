import json
import os
from pathlib import Path
import subprocess
import socket
import time
from urllib.parse import urlsplit
from urllib.parse import urlencode
from urllib.request import Request, build_opener, ProxyHandler
from urllib.error import HTTPError

directory = Path(os.environ['AIV_TABLE_DIR'])
command = ['docker', 'exec', '-i']
for key in ('AIVISIORY_DSN', 'AIVISIORY_DB_USER', 'AIVISIORY_DB_PASSWORD', 'AIVISIORY_DISPOSABLE_DB'):
    command.extend(['-e', key])
fixture = subprocess.Popen(command + ['aivisiory-dec15-next-local-php', 'php', str(directory / 'fixture.php')],
                           stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
try:
    env = json.loads(fixture.stdout.readline())
    endpoint = env['base'] + '/aivisiory/api/tables/projects'
    client = build_opener(ProxyHandler({}))
    for _ in range(60):
        try:
            with socket.create_connection(("127.0.0.1", urlsplit(endpoint).port), timeout=1):
                break
        except OSError:
            time.sleep(.1)
    else:
        raise RuntimeError("PHP server unavailable")
    def table(params, authenticated=True):
        headers = {'Cookie': 'PHPSESSID='+env['sid']} if authenticated else {}
        try:
            with client.open(Request(endpoint+'?'+urlencode(params), headers=headers), timeout=10) as response:
                return response.status, json.load(response)
        except HTTPError as error:
            with error:
                return error.code, json.load(error)

    for order in ['newest','oldest','id_asc','id_desc','hostname_asc','hostname_desc']:
        expected = ['large.example','second.example']
        if order in ['newest','id_desc','hostname_desc']:
            expected.reverse()
        for page in (1,2):
            status, data = table({'q':'example','page':page,'size':1,'sort':order})
            assert status == 200
            assert data['total'] == 2 and data['q'] == 'example' and data['size'] == 1 and data['sort'] == order
            assert data['has_more'] == (page == 1)
            assert [row['hostname'] for row in data['rows']] == [expected[page-1]], data
    assert table({'q':'not-present'})[1]['rows'] == []
    for query in ({'sort':'unknown'},{'q[]':'wrong shape'},{'q':'я'*201},{'page':0},{'size':101}):
        assert table(query)[0] == 400
    status, data = table({'q':'example','tenant_id':999999,'user_id':999999})
    assert status == 200 and data['total'] == 2
    assert table({}, authenticated=False)[0] == 401
    print(json.dumps({'status':'PASS','profiles':20,'scope':'project sorting, filters, pagination, empty, malformed inputs, authenticated identity'},ensure_ascii=False))
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20) == 0
