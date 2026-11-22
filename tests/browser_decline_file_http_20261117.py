"""Actual source builder→HTTP Store→comparison UI;own local disposable fixture."""
from pathlib import Path
from io import BytesIO
from datetime import date, timedelta
import json, os, secrets, subprocess, sys, time, urllib.request
from playwright.sync_api import sync_playwright

if not __debug__:
    raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'scripts'))
from proof_output_guard import output_directory
OUT = output_directory(ROOT, os.getenv('AIVISIORY_FILE_HTTP_OUT', 'verification/decline-file-http-2026-11-17'))
if any(OUT.iterdir()):
    raise RuntimeError('NEW_PROOF_REQUIRED')
ENV = os.environ.copy()
for key in ['DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH']:
    ENV.pop(key, None)
D = ['docker', '--host=unix:///var/run/docker.sock']
C = 'aivisiory-audit-20261103-scheduler-1'
tag = secrets.token_hex(8)
state = '/tmp/aivisiory-browser-upload-max-' + tag + '.json'
EXEC = ['exec', '-e', 'AIVISIORY_DISPOSABLE_DB=YES', '-e', 'AIVISIORY_BROWSER_FIXTURE_PATH=' + state, C]
checks, details, cleanup_errors, page_errors = [], {}, [], []
readable = os.getenv('AIVISIORY_DECLINE_READABLE') == 'YES'
specific = os.getenv('AIVISIORY_DECLINE_SPECIFIC') == 'YES'
ids = pid = browser = None
completed = False
log = '/tmp/decline-max-' + tag + '.log'

def command(args):
    r = subprocess.run(D + args, cwd=ROOT, env=ENV, text=True, capture_output=True, timeout=60)
    if r.returncode:
        raise RuntimeError('LOCAL_COMMAND_FAILED: ' + r.stderr[-700:])
    return r.stdout.strip()

def check(name, ok):
    checks.append({'name': name, 'status': 'PASS' if ok else 'FAIL'})
    assert ok, name

def fixture(action):
    return json.loads(command(EXEC + ['php', 'tests/support/BrowserUploadFixture.php', action]))

try:
    networks = json.loads(command(['inspect', '--format', '{{json .NetworkSettings.Networks}}', C]))
    addresses = [x['IPAddress'] for x in networks.values() if x.get('IPAddress')]
    if len(addresses) != 1:
        raise RuntimeError('ONE_LOCAL_ADDRESS_REQUIRED')
    address = addresses[0]
    port = command(EXEC + ['php', '-r', '$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);'])
    if not port.isdigit():
        raise RuntimeError('INVALID_PORT')
    pid = command(EXEC + ['sh', '-c', 'php -S 0.0.0.0:' + port + ' -t public scripts/dev_router.php >' + log + ' 2>&1 & echo $!'])
    if not pid.isdigit() or int(pid) < 2:
        raise RuntimeError('INVALID_OWN_PID')
    base = 'http://' + address + ':' + port + '/aivisiory'
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    for _ in range(40):
        try:
            opener.open(base + '/login?lang=en', timeout=1).close()
            break
        except OSError:
            time.sleep(.1)
    else:
        raise RuntimeError('LOCAL_SERVER_UNAVAILABLE')
    ids = fixture('create')
    t, u, project = (int(ids['tenant']), int(ids['user']), int(ids['projects'][0]))
    with sync_playwright() as p:
        options={'executable_path':'/usr/bin/chromium','args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
        if ENV.get('HTTP_PROXY'):options['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
        browser=p.chromium.launch(**options);context=browser.new_context(viewport={'width':1280,'height':900})
        context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}])
        page=context.new_page();page.set_default_timeout(15000);page.on('pageerror',lambda e:page_errors.append(str(e)));bodies=[]
        page.on('request',lambda req:bodies.append(req.post_data_json) if req.method=='POST' and '/api/local-reports' in req.url else None)
        history=[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':80}]
        content={'page_url':'https://example.com/file-path','metric':'clicks','unit':'count','timezone':'UTC','period':'day','complete':True,'source':'USER_DECLARED'}
        def prepare(lang,branch,url=None):
            page.goto(url or base+'/analysis-workspace?project_id='+str(project)+'&lang='+lang)
            page.locator('#service-workbench > details').evaluate('(e)=>e.open=true')
            page.select_option('#service-select','decline_detection');page.select_option('#service-input-branch',str(branch))
        def upload(kind,branch):
            data={'history':history}
            if branch:data['content_context']=content
            payload=json.dumps(data) if kind=='json' else 'date,value\n2026-01-01,100\n2026-01-02,80\n'
            page.locator('#service-data-file').set_input_files({'name':'decline.'+kind,'mimeType':'application/json' if kind=='json' else 'text/csv','buffer':payload.encode()})
            page.wait_for_function('()=>document.getElementById("service-field-history").value.includes("2026-01-02") && !document.getElementById("service-run").disabled')
            if branch and kind=='csv':
                page.fill('#service-content-page_url',content['page_url']);page.select_option('#service-content-metric','clicks');page.fill('#service-content-timezone','UTC');page.check('#service-content-complete')
        def save():
            with page.expect_response(lambda r:r.request.method=='POST' and '/api/local-reports' in r.url) as pending:page.click('#service-run')
            response=pending.value;check('file HTTP201',response.status==201);r=response.json();page.wait_for_function('()=>!document.getElementById("service-run").disabled');return r
        for lang in ([] if os.getenv('AIVISIORY_SHARED_FILES_ONLY')=='YES' else ['en','ru','ua']):
            for branch in [0,1]:
                for kind in ['json','csv']:
                    name=lang+'/'+str(branch)+'/'+kind;prepare(lang,branch);upload(kind,branch);r=save();report=r['report_id'];original=r['saved']['result']
                    check('file origin '+name,original['source']=='USER_IMPORTED' and bodies[-1]['data']['_input_origin']=='USER_IMPORTED')
                    check('literal result '+name,original['metrics']['alerts']==1)
                    if branch:check('content identity '+name,original['detail']['content_context']==content)
                    link=page.locator('#service-permalink').get_attribute('href');url='http://'+address+':'+port+link
                    page.goto(url);check('reopened imported origin '+name,'USER_IMPORTED' in page.locator('#service-content').inner_text())
                    prepare(lang,branch,url);upload(kind,branch);again=save()
                    check('explicit reanalysis new report '+name,again['report_id']!=report and again['saved']['result']['source']=='USER_IMPORTED' and again['saved']['result']['metrics']==original['metrics'])
                    stored=context.request.get(base+'/api/local-reports?report_kind=service&project_id='+str(project)+'&report_id='+str(report))
                    check('prior report immutable '+name,stored.status==200 and stored.json()['result']==original)
            prepare(lang,0);upload('json',0)
            # Reproduce delayed byte read: old selection must never overwrite a newer file.
            page.evaluate("()=>{const original=File.prototype.arrayBuffer;File.prototype.arrayBuffer=function(){if(this.name==='slow.json')return new Promise(resolve=>window.finishSlow=()=>resolve(new TextEncoder().encode(JSON.stringify({history:[{date:'2026-01-01',value:999},{date:'2026-01-02',value:1}]})).buffer));return original.call(this)}}")
            page.locator('#service-data-file').set_input_files({'name':'slow.json','mimeType':'application/json','buffer':b'{}'})
            page.wait_for_function('()=>typeof window.finishSlow==="function"')
            check('read in progress disables run '+lang,page.locator('#service-run').is_disabled())
            before=len(bodies);page.evaluate("()=>document.getElementById('service-form').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}))");page.wait_for_timeout(100)
            check('pending read sends no POST '+lang,len(bodies)==before)
            fast_history=[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':81}]
            page.locator('#service-data-file').set_input_files({'name':'fast.json','mimeType':'application/json','buffer':json.dumps({'history':fast_history}).encode()})
            page.wait_for_function('()=>JSON.parse(document.getElementById("service-data").value).history[1].value===81 && !document.getElementById("service-run").disabled')
            page.evaluate('window.finishSlow()');page.wait_for_timeout(100)
            check('latest file wins '+lang,json.loads(page.locator('#service-data').input_value())['history']==fast_history)
            snapshot=page.locator('#service-data').input_value()
            page.locator('#service-data-file').set_input_files({'name':'slow.json','mimeType':'application/json','buffer':b'{}'})
            page.select_option('#service-select','growth_opportunities');page.evaluate('window.finishSlow()');page.wait_for_timeout(100)
            check('service change cancels old read '+lang,page.locator('#service-data').input_value()==snapshot and not page.locator('#service-run').is_disabled())
            page.select_option('#service-select','decline_detection');page.select_option('#service-input-branch','0')
            snapshot=page.locator('#service-data').input_value()
            page.locator('#service-data-file').set_input_files({'name':'slow.json','mimeType':'application/json','buffer':b'{}'})
            page.select_option('#service-input-branch','1');page.evaluate('window.finishSlow()');page.wait_for_timeout(100)
            check('branch change cancels old read '+lang,page.locator('#service-data').input_value()==snapshot and not page.locator('#service-run').is_disabled())
            page.select_option('#service-input-branch','0')
            for name,raw in [('broken.json',b'{'),('oversize.json',b'x'*1048577)]:
                before=len(bodies);page.locator('#service-data-file').set_input_files({'name':name,'mimeType':'application/json','buffer':raw});page.wait_for_function('()=>document.getElementById("service-message").getAttribute("role")==="alert"')
                check('invalid file blocks form '+lang+'/'+name,not page.locator('#service-data-file').evaluate('(e)=>e.checkValidity()'))
                page.click('#service-run');page.wait_for_timeout(100);check('invalid file sends no POST '+lang+'/'+name,len(bodies)==before)
                upload('json',0);check('valid file clears failure '+lang,page.locator('#service-data-file').evaluate('(e)=>e.checkValidity()'))
        analytics=json.loads((ROOT/'tests/fixtures/analytics_acceptance_20261104/cases.json').read_text())['cases']
        for service,key in [('gsc','gsc_weighted'),('ga4','ga4_fractional_signed')]:
            sample=analytics[key];data=sample['input'];rows=data['rows'];period={k:data[k] for k in ['start','end']}
            declared={'property':'sc-domain:example.org' if service=='gsc' else 'properties/123','timezone':'Europe/Kyiv','complete':True,'sampled':False}
            if service=='gsc':
                declared['dimensions']=['query','page','date','device','country']
                native={'provider':'google_gsc','period':period,'request_context':declared,'response':{'rowCount':len(rows),'rows':[{'keys':[r['query'],r['url'],r['date'],r['device'],r['country']],'clicks':r['clicks'],'impressions':r['impressions'],'position':r['position']} for r in rows]}}
            else:
                native={'provider':'google_ga4','period':period,'request_context':declared,'response':{'rowCount':len(rows),'metadata':{'currencyCode':'USD','timeZone':'Europe/Kyiv'},'dimensionHeaders':[{'name':k} for k in ['date','pageLocation','sessionDefaultChannelGroup']],'metricHeaders':[{'name':k} for k in ['sessions','sessionsWithKeyEvents','keyEvents','totalRevenue']],'rows':[{'dimensionValues':[{'value':r['date']},{'value':r['url']},{'value':r['channel']}],'metricValues':[{'value':str(r['sessions'])},{'value':str(r['converted_sessions'])},{'value':str(r['conversions'])},{'value':format(r['revenue_cents']/100,'.2f')}]} for r in rows]}}
            page.goto(base+'/analysis-workspace?project_id='+str(project)+'&lang=en');page.locator('#service-workbench > details').evaluate('(e)=>e.open=true');page.select_option('#service-select',service)
            page.locator('#service-data-file').set_input_files({'name':service+'.json','mimeType':'application/json','buffer':json.dumps(native).encode()})
            page.wait_for_function('()=>document.getElementById("service-data").value.includes("google_") && !document.getElementById("service-run").disabled')
            check('native wrapper retained '+service,json.loads(page.locator('#service-data').input_value())==native)
            result=save()['saved']['result'];check('native source retained '+service,result['source']=='USER_IMPORTED')
            for path,want in sample['expected'].items():
                actual=result
                for part in path.split('.'):actual=actual[part]
                check('native independent oracle '+service+'/'+path,abs(actual-want)<1e-9 if isinstance(want,(int,float)) else actual==want)
        check('no page errors',not page_errors);browser.close();browser=None
    completed=True
finally:
    # sync_playwright already closes its browser on exception; do not abort
    # fixture cleanup by calling into its now-closed event loop.
    browser = None
    if ids:
        try:
            command(EXEC + ['php', '-r', "require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([" + str(int(ids['tenant'])) + ']);'])
            fixture('cleanup')
        except Exception as e:
            cleanup_errors.append(type(e).__name__)
    if pid and pid.isdigit():
        try:
            command(['exec', C, 'kill', pid])
            command(['exec', C, 'rm', '-f', log])
        except Exception as e:
            cleanup_errors.append(type(e).__name__)
    (OUT / 'browser.json').write_text(json.dumps({'completed': completed, 'execution_profile':'shared_native_only' if os.getenv('AIVISIORY_SHARED_FILES_ONLY')=='YES' else 'decline_and_shared_native', 'checks': checks, 'details': details, 'cleanup_errors': cleanup_errors,
        'scope': 'Actual JSON/CSV file selection→HTTP save→reopen→explicit reimport/reanalysis,read races and invalid-file rejection EN/RU/UA;own fixtures;not production/provider/manual acceptance'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
