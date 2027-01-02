"""Open a partial historical network report without hiding the rest of the workspace."""
import http.client
import json
import subprocess
from urllib.parse import urlencode
from disposable_http import serve


def run(php,port):
    with subprocess.Popen(php+['-d','display_errors=stderr','tests/integration/export_scope.php'],
                          stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
        try:
            (a,_),p,*_=json.loads(proc.stdout.readline())
            # A legacy capture may have comparison metadata but no rendered checks.
            for lang,notice in [('ru','В сохранённом отчёте не хватает данных'),
                                ('uk','У збереженому звіті бракує даних'),
                                ('en','This saved report is incomplete')]:
                conn=http.client.HTTPConnection('127.0.0.1',port,timeout=10)
                try:
                    query=urlencode(dict(project_id=p,network_report_id=a['network'],lang=lang))
                    conn.request('GET','/analysis_workspace.php?'+query,headers={'Cookie':'PHPSESSID='+a['sid']})
                    response=conn.getresponse()
                    body=response.read().decode('utf-8')
                    if (response.status!=200 or notice not in body or 'id="report-permalink"' not in body
                            or 'Fatal error' in body or 'Warning:' in body):
                        raise RuntimeError(f'Incomplete network report {lang} HTTP {response.status}, missing notice or truncated workspace')
                finally:
                    conn.close()

            print('PASS incomplete network report RU UK EN')
        finally:
            proc.stdin.close()
            if proc.wait(timeout=10):
                raise RuntimeError('Fixture failed')


serve(run)
