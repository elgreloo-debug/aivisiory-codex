"""Read-only HTTP checks on disposable local PHP and MySQL. No redirects or provider calls."""
import html
import http.client
from pathlib import Path
import json
import os
import socket
import subprocess
import tempfile
import time
import urllib.parse

if os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable environment required')
seed=r"""
require 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
use AIVisiory\Security\Security;
$f=new LargeDatasetFixture();
$db=$f->db;
$p=$f->projects[0];
try {
    session_start(Security::sessionOptions(false));
    $sid=session_id();
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'credentials_version'=>1,
        'authenticated_at'=>time(),'last_seen_at'=>time(),'csrf'=>bin2hex(random_bytes(32))];
    session_write_close();
    $url='https://large.example/access';
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
       ->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
    fwrite(STDOUT,json_encode([$sid,$_SESSION['csrf'],$p,$f->projects[1],(int)$db->lastInsertId()]).PHP_EOL);
    foreach (['UTC_TIMESTAMP()','NULL'] as $value) {
        if (fgets(STDIN)===false) break;
        $db->prepare("UPDATE projects SET archived_at=$value WHERE tenant_id=? AND id=?")->execute([$f->tenant,$p]);
        fwrite(STDOUT,"ok\n");
    }
    fgets(STDIN);
} finally {
    session_id($sid); session_start(Security::sessionOptions(false)); session_destroy();
    $db->prepare('DELETE FROM project_urls WHERE tenant_id=? AND project_id=?')->execute([$f->tenant,$p]);
    $f->cleanup();
}
"""

def run(php,port):
    with subprocess.Popen(php+['-r',seed],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as process:
        try:
            sid,csrf,p,other,url=json.loads(process.stdout.readline())
            def status(name):
                headers={'Cookie':'PHPSESSID='+sid}
                data={'project_id':p,'url_id':url,'report_id':1,'job_id':'1'}
                path='/'+name+'.php'
                body=None
                if name=='growth_actions':
                    headers['Content-Type']='application/x-www-form-urlencoded'
                    body=urllib.parse.urlencode(dict(project_id=p,operation='list',csrf=csrf))
                elif name=='api/job-billing':
                    headers['Content-Type']='application/json'
                    body=json.dumps(dict(project_id=p,action='quote',job_id='absent',csrf=csrf))
                else:
                    path+='?'+urllib.parse.urlencode(data)
                client=http.client.HTTPConnection('127.0.0.1',port,timeout=10)
                try:
                    client.request('POST' if body else 'GET',path,body,headers)
                    response=client.getresponse()
                    response.read()
                    return response.status
                finally:
                    client.close()
            routes=['page_check_history','page_check_diff','page_check_job','seo_queue_summary',
                    'project_effectiveness','seo_reports','batch_imports','growth_actions',
                    'project_seo_comparison_report','api/job-billing','api/offline-jobs']
            catalog=json.loads(Path('config/research_services.json').read_text())
            def workspace(project,host,lang,number,archived):
                params=dict(project_id=project,lang=lang)
                if number:
                    params['research']=number
                client=http.client.HTTPConnection('127.0.0.1',port,timeout=10)
                try:
                    client.request('GET','/analysis_workspace.php?'+urllib.parse.urlencode(params),
                                   headers={'Cookie':'PHPSESSID='+sid})
                    response=client.getresponse()
                    body=response.read().decode()
                finally:
                    client.close()
                if archived:
                    if response.status!=403 or host in body or 'data-file="demo-' in body:
                        raise RuntimeError(f'Archive denial failed {lang}/{number}: {response.status}')
                    return
                locale='uk' if lang=='ua' else lang
                expected=[f'id="project-audit" data-host="{host}" data-project="{project}"']
                if number:
                    title=html.escape(catalog[str(number)][locale]).replace('&#x27;','&#039;')
                    expected=[f'<h1>{title}</h1>',f'data-file="demo-{number}"',f'<b>{host}</b>',
                              'DEMO ·',f'<html lang="{locale}"']
                if response.status!=200 or not all(text in body for text in expected):
                    raise RuntimeError(f'Workspace mismatch {lang}/{number}: {response.status}, missing '+
                                       repr([item for item in expected if item not in body]))
            failures=[]
            for stage in ['active','archived','restored']:
                if stage!='active':
                    process.stdin.write('next\n')
                    process.stdin.flush()
                    if process.stdout.readline()!='ok\n':
                        raise RuntimeError('Fixture update failed')
                for lang in ['ru','ua','en']:
                    for number in [None,*range(44,93)]:
                        workspace(p,'large.example',lang,number,stage=='archived')
                        if stage=='archived':
                            workspace(other,'second.example',lang,number,False)
                actual={name:status(name) for name in routes}
                if stage=='active':
                    initial=dict.fromkeys(routes,200)
                    # The fixture deliberately has no jobs or saved comparison to retrieve.
                    initial.update({'page_check_job':404,'project_seo_comparison_report':404,
                                    'api/job-billing':409,'api/offline-jobs':404})
                if stage=='archived':
                    failures.extend((stage,k,v) for k,v in actual.items() if v!=403)
                else:
                    failures.extend((stage,k,v) for k,v in actual.items() if v!=initial[k])
            if failures:
                raise RuntimeError(str(failures))
        finally:
            process.stdin.close()
            if process.wait(timeout=10)!=0:
                raise RuntimeError('Fixture failed')
    print('PASS 600 workspace responses, audit and 49 services, three locales, archive and unaffected second project')
    print('PASS HTTP checks for 11 routes in active, archived and restored states')

with tempfile.TemporaryDirectory() as directory:
    php=['php','-d','session.save_path='+directory]
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        port=sock.getsockname()[1]
    with subprocess.Popen(php+['-S',f'127.0.0.1:{port}','-t','public'],stderr=subprocess.DEVNULL) as server:
        try:
            for attempt in range(100):
                try:
                    with socket.create_connection(('127.0.0.1',port),timeout=1):
                        break
                except OSError:
                    time.sleep(.05)
            if server.poll() is not None:
                raise RuntimeError('Server failed to start')
            run(php,port)
        finally:
            server.terminate()
