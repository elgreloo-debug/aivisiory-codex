"""Exercise retained reports before and after a member closes their account."""
import http.client
import json
import subprocess
from urllib.parse import urlencode
from disposable_http import serve


def run(php, port):
    count = 0

    def fixture(name):
        return subprocess.Popen(php + ['-d', 'display_errors=stderr', 'tests/integration/'+name+'.php'],
                                stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)

    def send(proc, line):
        proc.stdin.write(line+'\n')
        proc.stdin.flush()

    def read(user, kind, fmt, rid, status):
        nonlocal count
        args = dict(project_id=project, report_kind=kind, format=fmt, lang='en')
        if rid:
            args['report_id'] = rid
        conn = http.client.HTTPConnection('127.0.0.1', port, timeout=10)
        try:
            conn.request('GET', '/api/local_reports.php?'+urlencode(args),
                         headers={'Cookie': 'PHPSESSID='+user['sid']})
            res = conn.getresponse()
            body = res.read()
            count += 1
            if res.status != status or 'no-store' not in res.getheader('Cache-Control', ''):
                raise RuntimeError(f'{kind} {fmt}: expected {status}, received {res.status}, check cache')
            if status != 200 and (res.getheader('Content-Disposition') or set(json.loads(body)) != {'error'}):
                raise RuntimeError('Unexpected denial response')
            if status == 200 and fmt != 'json' and 'attachment' not in res.getheader('Content-Disposition', ''):
                raise RuntimeError('Download missing')
            if marker in body and not (user is member and status == 200):
                raise RuntimeError('Retained private field disclosed')
            return body
        finally:
            conn.close()

    with fixture('export_scope') as seed:
        (owner, member), project, *_ = json.loads(seed.stdout.readline())
        with fixture('closed_exports') as close:
            send(close, json.dumps([member['sid'], member['network']]))
            marker = close.stdout.readline().strip().encode()
            if len(marker) != 40:
                raise RuntimeError('Marker unavailable')
            formats = dict(service=['json','pdf','csv'], page_set=['json','pdf'], local=['json'], network=['json'])
            for kind, variants in formats.items():
                for fmt in variants:
                    data = read(member, kind, fmt, member[kind], 200)
                    if kind == 'network' and marker not in data:
                        raise RuntimeError('Missing positive control')
            send(close, 'close')
            if close.stdout.readline() != 'closed\n':
                raise RuntimeError('Account still open')
            for kind, variants in formats.items():
                for fmt in variants:
                    read(member, kind, fmt, member[kind], 401)
                    read(owner, kind, fmt, member[kind], 404)
                    read(owner, kind, fmt, owner[kind], 200)
                if kind != 'service':
                    read(member, kind, 'json', None, 401)
                    listing = json.loads(read(owner, kind, 'json', None, 200))
                    if member[kind] in [int(row['id']) for row in listing['items']]:
                        raise RuntimeError('Closed member in history')
            send(close, 'verify')
        if close.returncode:
            raise RuntimeError('Retention verification failed')
    if seed.returncode:
        raise RuntimeError('Seed cleanup failed')
    print(f'PASS {count} requests, retained private JSON, closed sessions and peer downloads')


serve(run)
