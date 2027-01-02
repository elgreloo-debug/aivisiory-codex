"""Replay saved links against disposable local projects before and after revocation."""
import csv
from http.client import HTTPConnection
import io
import json
import os
import subprocess
from urllib.parse import urlencode

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable environment required')
PORT = int(os.environ['PUBLIC_TEST_PORT'])


def paths(project, report, lang):
    base = dict(project_id=project, lang=lang)
    yield 'html', '/aivisiory/analysis-workspace?' + urlencode(base) + '&service_report_id=' + str(report)
    for kind in ('json', 'pdf', 'csv'):
        query = dict(base, report_kind='service', report_id=report)
        if kind != 'json':
            query['format'] = kind
        yield kind, '/aivisiory/api/local-reports?' + urlencode(query)


def request(session, path):
    connection = HTTPConnection('127.0.0.1', PORT, timeout=15)
    try:
        connection.request('GET', path, headers={'Cookie': 'PHPSESSID=' + session})
        response = connection.getresponse()
        body = response.read()
        assert 'no-store' in response.getheader('Cache-Control', ''), 'cache'
        return response, body
    finally:
        connection.close()


def workspace(session, project, host, status, other_project=None):
    for service in [None, *range(44, 93)]:
        query = dict(project_id=project, lang='ru')
        if service:
            query.update(research=service, market=1, device=1)
        response, body = request(session, '/aivisiory/analysis-workspace?' + urlencode(query))
        assert response.status == status, (service, status, response.status)
        if status == 200:
            assert f'data-project="{project}"'.encode() in body
            if service:
                assert b'id="report-context"' in body and f'<b>{host}</b>'.encode() in body
                assert b'id="report-results"' in body
            else:
                assert b'id="project-audit"' in body and f'data-host="{host}"'.encode() in body
            unrelated = 'second.example' if host == 'example.org' else 'example.org'
            if service:
                # Both fixture users initially have two memberships. A second domain
                # belongs only in its own unselected option, never in report content.
                prefix,marker,rest=body.partition(b'<header class="project-bar">')
                assert marker and marker not in rest
                header,marker,rest=rest.partition(b'</header>')
                assert marker
                before,marker,options=header.partition(b'<select name="project_id">')
                assert marker
                options,marker,after=options.partition(b'</select>')
                assert marker
                selected=f'<option value="{project}" selected>{host}</option>'.encode()
                alternative=(f'<option value="{other_project}">{unrelated}</option>'.encode()
                             if other_project is not None else b'')
                assert options in (selected+alternative,alternative+selected),(service,project)
                assert unrelated.encode() not in prefix+before+after+rest,(service,project)
        else:
            assert all(marker not in body for marker in (
                b'example.org', b'second.example', b'id="project-audit"', b'id="report-context"', b'id="report-results"'))


def check(session, links, rid, service, status):
    for kind, path in links:
        response, body = request(session, path)
        assert response.status == status, (service, kind, status, response.status)
        if status != 200:
            assert not response.getheader('Content-Disposition')
            assert all(marker not in body for marker in (
                b'example.org', b'%PDF-', b'field,value', b'id="service-content"', b'"metrics"'))
            if kind != 'html':
                assert json.loads(body)['error'] == {403:'FORBIDDEN', 404:'NOT_FOUND'}[status]
        elif kind == 'html':
            assert b'id="service-content"' in body and f'#{rid} · '.encode() in body
        elif kind == 'json':
            record = json.loads(body)
            assert int(record['id']) == rid and record['result']['service'] == service
        elif kind == 'csv':
            entries = dict(csv.reader(io.StringIO(body.decode('utf-8-sig'))))
            assert entries['id'] == str(rid) and entries['result.service'] == service
        else:
            assert body.startswith(b'%PDF-') and f'report-{rid}.pdf' in response.getheader('Content-Disposition', '')


def command(proc, value):
    proc.stdin.write(value + '\n')
    proc.stdin.flush()
    return proc.stdout.readline().strip()


with subprocess.Popen([os.environ['PHP_BIN'], '-d', 'display_errors=stderr', 'tests/integration/catalog_saved.php'],
                      stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as proc:
    try:
        (owner, peer), first, reports = json.loads(proc.stdout.readline())
        assert len(reports) == 35
        second, control = json.loads(command(proc, 'control'))
        assert first != second
        other = list(paths(second, control, 'en'))
        check(owner, other, control, 'history', 200)
        workspace(owner, first, 'example.org', 200, second)
        saved = []
        for service, record in reports.items():
            rid = record['id']
            urls = list(paths(first, rid, 'en'))
            check(owner, urls, rid, service, 200)
            check(peer, urls, rid, service, 404)
            check(owner, paths(second, rid, 'en'), rid, service, 404)
            saved.append((urls, rid, service))
        assert command(proc, 'revoke') == 'revoked'
        workspace(owner, first, 'example.org', 403)
        workspace(owner, second, 'second.example', 200)
        workspace(peer, first, 'example.org', 200, second)
        for urls, rid, service in saved:
            check(owner, urls, rid, service, 403)
        check(owner, other, control, 'history', 200)
    finally:
        proc.stdin.close()
        if proc.wait(timeout=15):
            raise RuntimeError('Fixture cleanup failed')
print('PASS 35 services, 140 private links, 280 peer or project refusals, 140 revoked links, second project preserved')
print('PASS audit and 49 demo routes before and after revocation, second project and remaining member preserved')
