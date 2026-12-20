"""Verify private service and page-set downloads using two members of the same project."""
import http.client
import json
import subprocess
from urllib.parse import urlencode
from disposable_http import serve


def run(php,port):
    with subprocess.Popen(php+['-d','display_errors=stderr','tests/integration/export_scope.php'],
                          stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
        try:
            (a,b),p,other,latest,latest_local,outside,workspace_project=json.loads(proc.stdout.readline())
            if len({u['sid'] for u in [a,b,*outside]})!=4:
                raise RuntimeError('Independent sessions required')
            count=0
            def change(action):
                proc.stdin.write(action+'\n')
                proc.stdin.flush()
                if proc.stdout.readline()!='ok\n':
                    raise RuntimeError('Fixture did not apply '+action)

            def request(user,kind,rid=None,fmt='json',expected=200,project=p):
                nonlocal count
                query=dict(project_id=project,report_kind=kind,format=fmt,lang='en')
                if rid is not None:
                    query['report_id']=rid
                conn=http.client.HTTPConnection('127.0.0.1',port,timeout=10)
                try:
                    conn.request('GET','/api/local_reports.php?'+urlencode(query),
                                 headers={'Cookie':'PHPSESSID='+user['sid']})
                    response=conn.getresponse()
                    data=response.read()
                    count+=1
                    if response.status!=expected:
                        raise RuntimeError(f'{kind} {fmt} expected {expected} got {response.status}')
                    attachment=response.getheader('Content-Disposition','')
                    if expected!=200:
                        if attachment or set(json.loads(data))!={'error'}:
                            raise RuntimeError('Unexpected content on denial')
                        return
                    if fmt=='json':
                        return json.loads(data)
                    if 'attachment' not in attachment or f'-{rid}.{fmt}' not in attachment:
                        raise RuntimeError('Missing download identity')
                    if fmt=='pdf' and not (data.startswith(b'%PDF-') and data.rstrip().endswith(b'%%EOF')):
                        raise RuntimeError('Invalid PDF framing')
                    if fmt=='csv' and (len(data)<100 or b'\n' not in data or b'decline_detection' not in data):
                        raise RuntimeError('Invalid CSV')
                    return data
                finally:
                    conn.close()

            for kind,formats in [('service',['json','csv','pdf']),('page_set',['pdf','json']),('local',['json']),('network',['json'])]:
                for stranger in outside:
                    for fmt in formats:
                        request(stranger,kind,a[kind],fmt,403)
                        request(stranger,kind,a[kind],fmt,404,workspace_project)
                    if kind!='service':
                        request(stranger,kind,expected=403)
                        if request(stranger,kind,project=workspace_project)['items']:
                            raise RuntimeError('Unexpected report in empty workspace')
                for user,peer in [(a,b),(b,a)]:
                    for fmt in formats:
                        request(user,kind,user[kind],fmt)
                        request(peer,kind,user[kind],fmt,404)
                        request(user,kind,user[kind],fmt,404,other)
                    if kind!='service':
                        listing=request(user,kind)
                        ids={int(row['id']) for row in listing['items']}
                        expected={user[kind]}
                        if user is a and kind!='network':
                            expected.add(latest if kind=='page_set' else latest_local)
                        if ids!=expected or listing['total']!=len(ids):
                            raise RuntimeError('Mixed '+kind+' history')
                change('archive')
                for fmt in formats:
                    request(a,kind,a[kind],fmt,403)
                change('restore')
                for fmt in formats:
                    request(a,kind,a[kind],fmt)
            def comparison(user,rid):
                return request(user,'page_set',rid)['result']['comparison']
            if comparison(b,b['page_set'])!={'status':'NO_BASELINE'}:
                raise RuntimeError('First comparison used another member')
            if comparison(a,latest).get('baseline_report_id')!=a['page_set']:
                raise RuntimeError('Expected own prior page set')
            def diagnostic(user,kind,rid):
                return request(user,kind,rid)['result']['diagnostics']['comparison']
            for kind in ['local','network']:
                if diagnostic(b,kind,b[kind])!={'status':'NO_BASELINE'}:
                    raise RuntimeError('Foreign comparison in '+kind)
            if diagnostic(a,'local',latest_local).get('baseline_report_id')!=a['local']:
                raise RuntimeError('Missing private HTML baseline')
            change('legacy')
            if diagnostic(a,'local',latest_local)!={'status':'NO_BASELINE'}:
                raise RuntimeError('Foreign HTML baseline')
            if comparison(a,latest)!={'status':'NO_BASELINE'}:
                raise RuntimeError('Historical comparison leaked a private baseline')
            request(a,'page_set',latest,'pdf')
            change('revoke')
            for kind,fmt in [('page_set','pdf'),('service','pdf'),('service','csv'),('local','json'),('network','json')]:
                request(a,kind,a[kind],fmt,403)
                request(b,kind,b[kind],fmt)
            print(f'PASS {count} report requests, two workspaces, private baselines, archive, restore and revocation')
        finally:
            proc.stdin.close()
            if proc.wait(timeout=10):
                raise RuntimeError('Fixture failed')


serve(run)
