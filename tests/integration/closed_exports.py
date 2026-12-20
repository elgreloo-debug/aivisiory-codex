"""Exercise retained reports before and after a member closes their account."""
import http.client
import json
import re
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

    def support(user, status, lang='en', csrf=None, message='Additional test message'):
        conn = http.client.HTTPConnection('127.0.0.1', port, timeout=10)
        try:
            path = '/support.php?' + urlencode(dict(ticket_id=ticket, lang=lang))
            headers = {'Cookie': 'PHPSESSID='+user['sid']}
            body = None
            if csrf:
                headers['Content-Type'] = 'application/x-www-form-urlencoded'
                body = urlencode(dict(action='reply', ticket_id=ticket, message=message, csrf=csrf))
            conn.request('POST' if csrf else 'GET', path, body, headers)
            res = conn.getresponse()
            content = res.read()
            if res.status != status or 'no-store' not in res.getheader('Cache-Control', ''):
                raise RuntimeError(f'Support expected {status} got {res.status}')
            if status != 200 and (marker in content or b'Additional test message' in content or ('я'*50).encode() in content):
                raise RuntimeError('Support thread disclosed')
            return content.decode()
        finally:
            conn.close()

    with fixture('export_scope') as seed:
        (owner, member), project, *_ = json.loads(seed.stdout.readline())
        with fixture('closed_exports') as close:
            send(close, json.dumps([member['sid'], member['network']]))
            note, ticket = json.loads(close.stdout.readline())
            marker = note.encode()
            if len(marker) != 40:
                raise RuntimeError('Marker unavailable')
            formats = dict(service=['json','pdf','csv'], page_set=['json','pdf'], local=['json'], network=['json'])
            for kind, variants in formats.items():
                for fmt in variants:
                    data = read(member, kind, fmt, member[kind], 200)
                    if kind == 'network' and marker not in data:
                        raise RuntimeError('Missing positive control')
            def token(page):
                return re.search(r'name="csrf" value="([a-f0-9]{64})"', page).group(1)
            page = support(member, 200)
            if '&lt;test&gt;'+note not in page or '<test>' in page:
                raise RuntimeError('Unescaped or missing support body')
            csrf = token(page)
            support(member, 403, csrf='invalid')
            support(member, 422, csrf=csrf, message='я'*9)
            support(member, 422, csrf=csrf, message='я'*4999+'🙂')
            support(member, 303, csrf=csrf, message='я'*4997+'\r\n🙂')
            if 'я'*4997 not in support(member, 200):
                raise RuntimeError('Unicode reply truncated')
            support(owner, 404)
            conn = http.client.HTTPConnection('127.0.0.1', port, timeout=10)
            try:
                conn.request('GET','/support.php',headers={'Cookie':'PHPSESSID='+owner['sid']})
                inbox = conn.getresponse().read().decode()
                if note in inbox:
                    raise RuntimeError('Support inbox leaked to peer')
                support(owner, 404, csrf=token(inbox))
            finally:
                conn.close()
            send(close, 'resolve')
            if close.stdout.readline()!='resolved\n':
                raise RuntimeError('Ticket not closed')
            for locale,label,notice in [('en','You','This request is closed'),('ru','Вы','Обращение закрыто'),
                                        ('ua','Ви','Звернення закрито')]:
                thread = support(member, 200, locale)
                if 'value="reply"' in thread or '<strong>'+label+'</strong>' not in thread:
                    raise RuntimeError('Unexpected closed ticket controls or author')
                if notice not in support(member, 409, locale, csrf):
                    raise RuntimeError('Missing stale form explanation')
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
            support(member, 401)
            support(member, 401, csrf=csrf)
            support(owner, 404)
            send(close, 'verify')
        if close.returncode:
            raise RuntimeError('Retention verification failed')
    if seed.returncode:
        raise RuntimeError('Seed cleanup failed')
    print(f'PASS {count} report requests plus private support, closed sessions and peer downloads')


serve(run)
