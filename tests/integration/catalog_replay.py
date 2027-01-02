"""Check unchanged requests and deliberate new runs through the disposable report API."""
import http.client
import json
from pathlib import Path
import re
import secrets
import subprocess
from disposable_http import serve

if not __debug__:
    raise RuntimeError('Assertions required')


def run(php, port):
    inputs=json.loads(Path('tests/fixtures/service_inputs_v276.json').read_text())['inputs']
    services=[row['id'] for row in json.loads(Path('config/services.json').read_text())]
    assert len(set(services))==len(services)==35
    for lang in ('ru','uk','en'):
        for offset in range(0,len(services),10):
            # Stay below the ordinary limit with fresh test accounts.
            with subprocess.Popen(php+['-d','display_errors=stderr','tests/integration/catalog_saved.php'],
                                  stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
                try:
                    (sid,peer),project,reports=json.loads(proc.stdout.readline())
                    def request(path,account=sid,payload=None):
                        conn=http.client.HTTPConnection('127.0.0.1',port,timeout=20)
                        try:
                            headers={'Cookie':'PHPSESSID='+account}
                            if payload is None:
                                conn.request('GET',path,headers=headers)
                            else:
                                headers['Content-Type']='application/json'
                                conn.request('POST',path,body=json.dumps(payload),headers=headers)
                            response=conn.getresponse()
                            return response.status,response.read().decode()
                        finally:
                            conn.close()
                    status,body=request(f'/analysis_workspace.php?project_id={project}&lang={lang}')
                    assert status==200,status
                    cfg=json.loads(re.search(r'id="workspace-config">(.+?)</script>',body,re.S)[1])
                    url_id=int(re.search(r'id="selected-url-id"[^>]*value="(\d+)"',body)[1])
                    assert url_id>0
                    api='/api/local_reports.php'
                    for service in services[offset:offset+10]:
                        data=inputs[service].copy()
                        if service in ('reports','seo_copilot','fix_verification'):
                            data['report_id']=reports['page_seo']['id']
                        payload=dict(csrf=cfg['csrf'],project_id=project,report_kind='service',
                                     service=service,url_id=url_id,lang=lang,data=data,request_key=secrets.token_hex(16))
                        def submit(expected):
                            status,raw=request(api,payload=payload)
                            assert status==expected,(lang,service,status)
                            row=json.loads(raw)
                            assert row['billing_status']=='NOT_BILLABLE' and row['charged_cents']==0
                            assert row['replayed'] is (expected==200)
                            assert row['report_id']==row['saved']['id'] and row['saved']['result']['status']=='PARTIAL'
                            return row
                        first=submit(201)
                        again=submit(200)
                        assert again['report_id']==first['report_id']
                        assert again['saved']['result']==first['saved']['result'],(lang,service)
                        payload['request_key']=secrets.token_hex(16)
                        fresh=submit(201)
                        assert fresh['report_id']!=first['report_id']
                        link=f"{api}?project_id={project}&report_kind=service&report_id={first['report_id']}"
                        assert request(link,peer)[0]==404
                        code,raw=request(link)
                        assert code==200 and json.loads(raw)['result']==first['saved']['result']
                        print('PASS',lang,service,'201 200 201 404 200',flush=True)
                finally:
                    proc.stdin.close()
                    assert proc.wait(timeout=12)==0


serve(run)
