"""Local read-only scalar comparison HTTP/UI/PDF acceptance; no external API."""
from pathlib import Path
import hashlib, json, os, secrets, subprocess, tempfile, time, urllib.request
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/os.getenv('AIVISIORY_BROWSER_GROQ_UI_OUT','verification/groq-import-ui-2026-11-11/browser')
if not OUT.resolve().is_relative_to((ROOT/'verification').resolve()) or OUT.exists():
    raise SystemExit('NEW_PROOF_REQUIRED')
for parent in OUT.parents:
    if parent==ROOT: break
    if parent.is_symlink() or (parent/'receipt.json').exists(): raise SystemExit('REFUSE_SEALED_OUTPUT')
OUT.mkdir(parents=True)
ENV=os.environ.copy()
for key in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']: ENV.pop(key,None)
DOCKER=['docker','--host=unix:///var/run/docker.sock']
CONTAINER='aivisiory-audit-20261103-scheduler-1'
fixture_path='/tmp/aivisiory-browser-upload-native-'+secrets.token_hex(8)+'.json'
EXEC=['exec','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_LARGE_DATASET_ENABLED=YES','-e','AIVISIORY_ENV=test','-e','AIVISIORY_BROWSER_FIXTURE_PATH='+fixture_path,CONTAINER]
texts=json.loads((ROOT/'config/large_dataset_text_20261106.json').read_text())
checks=[];ids=None;pid=None;browser=None;completed=False;lost=False;lose_next=False;pause_next=False;writes=0
small_regression=os.getenv('AIVISIORY_BROWSER_NATIVE_SMALL')=='YES';source_rows=1001 if small_regression else 7000
temporary=tempfile.TemporaryDirectory(prefix='aivisiory-browser-native-')
temp=Path(temporary.name);details={};cleanup_errors=[]

def command(args):
    run=subprocess.run(DOCKER+args,env=ENV,text=True,capture_output=True,timeout=45)
    if run.returncode: raise RuntimeError('LOCAL_TEST_COMMAND_FAILED: '+run.stderr[-600:])
    return run.stdout.strip()
def fixture(action): return json.loads(command(EXEC+['php','tests/support/BrowserUploadFixture.php',action]))
def check(name,ok):
    checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
    if not ok: raise AssertionError(name)

try:
    networks=json.loads(command(['inspect','--format','{{json .NetworkSettings.Networks}}',CONTAINER]))
    addresses=[item['IPAddress'] for item in networks.values() if item.get('IPAddress')]
    if len(addresses)!=1: raise RuntimeError('ONE_LOCAL_CONTAINER_ADDRESS_REQUIRED')
    address=addresses[0]
    port=command(EXEC+['php','-r','$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);'])
    if not port.isdigit(): raise RuntimeError('INVALID_LOCAL_PORT')
    log='/tmp/aivisiory-browser-native-'+secrets.token_hex(8)+'.log'
    pid=command(EXEC+['sh','-c','php -S 0.0.0.0:'+port+' -t public scripts/dev_router.php >'+log+' 2>&1 & echo $!'])
    if not pid.isdigit() or int(pid)<2: raise RuntimeError('INVALID_OWN_SERVER_PID')
    base='http://'+address+':'+port+'/aivisiory'
    opener=urllib.request.build_opener(urllib.request.ProxyHandler({}))
    for _ in range(40):
        try: opener.open(base+'/login?lang=en',timeout=1).close();break
        except OSError: time.sleep(.1)
    else: raise RuntimeError('LOCAL_SERVER_UNAVAILABLE')
    ids=fixture('create')
    from pypdf import PdfReader
    from io import BytesIO
    recommendations={'en':'Review the title','ru':'Проверьте заголовок','uk':'Перевірте заголовок','ua':'Перевірте заголовок'}
    verifications={'en':'Repeat the check','ru':'Повторите проверку','uk':'Повторіть перевірку','ua':'Повторіть перевірку'}
    with sync_playwright() as playwright:
        launch={'executable_path':'/usr/bin/chromium','args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
        if ENV.get('HTTP_PROXY'):launch['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
        browser=playwright.chromium.launch(**launch);context=browser.new_context(viewport={'width':1280,'height':900});context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);page=context.new_page();page.set_default_timeout(20000)
        facts=[{'source':'USER_INPUT','observed_at':'2026-11-11T00:00:00Z','field':'page_title','value':'Atlas parts'}]
        csrf=None
        for service in json.loads(os.getenv('AIVISIORY_GROQ_UI_SERVICES','["search_intent","ai_page_analysis"]')):
            for lang in ['en','ru','uk','ua']:
                page.goto(base+'/analysis-workspace?project_id='+str(ids['projects'][0])+'&lang='+lang)
                page.locator('#groq-import').evaluate('(x)=>x.open=true')
                page.select_option('#groq-service',service);page.fill('#groq-facts',json.dumps(facts));page.fill('#groq-observed','2026-11-11T01:00:00Z')
                config=json.loads(page.locator('#workspace-config').text_content());csrf=config['csrf']
                check('save disabled before snapshot '+service+' '+lang,page.locator('#groq-save').is_disabled())
                page.click('#groq-prepare');page.wait_for_function('()=>!document.getElementById("groq-save").disabled')
                page.fill('#groq-facts',json.dumps(facts,indent=2));check('editing facts invalidates snapshot '+service+' '+lang,page.locator('#groq-save').is_disabled())
                page.click('#groq-prepare');page.wait_for_function('()=>!document.getElementById("groq-save").disabled')
                page.fill('#groq-response','{"invalid":true}');page.click('#groq-save');page.wait_for_function('()=>document.getElementById("groq-message").getAttribute("role")==="alert"')
                check('localized error and focus '+service+' '+lang,page.locator('#groq-message').inner_text()!='INVALID_REQUEST' and page.locator('#groq-message').evaluate('(x)=>x===document.activeElement'))
                raw={'object':'chat.completion','model':'openai/gpt-oss-120b','choices':[{'index':0,'finish_reason':'stop','message':{'role':'assistant','content':json.dumps({'findings':[{'finding':'Review imported observation','evidence_refs':['fact_0'],'confidence':'LOW','recommendation':recommendations[lang],'verification_method':verifications[lang]}]})}}],'usage':{'prompt_tokens':100,'completion_tokens':50,'total_tokens':150}}
                page.fill('#groq-response',json.dumps(raw))
                lost_id=None
                if service=='search_intent' and lang=='en':
                    lost_reports=[]
                    def lose_response(route):
                        response=route.fetch();lost_reports.append(response.json()['report_id']);route.abort()
                    page.route('**/api/local-reports',lose_response);page.click('#groq-save')
                    offline=json.loads(page.locator('#groq-import-text').text_content())['offline']
                    page.get_by_text(offline,exact=True).wait_for();check('lost response after commit announced',len(lost_reports)==1)
                    lost_id=lost_reports[0];page.unroute('**/api/local-reports',lose_response)
                page.click('#groq-save');page.wait_for_url('**/*service_report_id=*')
                from urllib.parse import urlparse,parse_qs
                report=int(parse_qs(urlparse(page.url).query)['service_report_id'][0])
                if lost_id is not None:check('lost response retry returns same report',report==lost_id)
                page.locator('details').evaluate_all('(items)=>items.forEach(x=>x.open=true)')
                text=page.locator('body').inner_text();check('saved localized draft and verification '+service+' '+lang,recommendations[lang] in text and verifications[lang] in text)
                api=base+'/api/local-reports?report_kind=service&project_id='+str(ids['projects'][0])+'&report_id='+str(report)+'&lang='+lang
                response=context.request.get(api);check('API HTTP200 '+service+' '+lang,response.status==200)
                data=response.json()['result'];receipt=data['detail']['groq_import_receipt'];check('unverified model and usage '+service+' '+lang,receipt['independently_verified'] is False and receipt['model']=='openai/gpt-oss-120b' and receipt['reported_usage']['total_tokens']==150)
                pdf_response=context.request.get(api+'&format=pdf');check('PDF HTTP200 '+service+' '+lang,pdf_response.status==200);pdf=pdf_response.body();(OUT/(service+'-'+lang+'.pdf')).write_bytes(pdf)
                text_pdf=' '.join(' '.join(p.extract_text() or '' for p in PdfReader(BytesIO(pdf)).pages).split());check('PDF draft verification model '+service+' '+lang,recommendations[lang] in text_pdf and verifications[lang] in text_pdf and 'gpt-oss-120b' in text_pdf)
                for width in [390,1280]:
                    page.set_viewport_size({'width':width,'height':900});check('responsive '+service+' '+lang+' '+str(width),page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
                for field in ['groq-facts','groq-response','groq-observed','groq-service']:
                    check('label '+field+' '+lang,page.locator('label[for="'+field+'"]').count()==1)
        body={'csrf':csrf,'project_id':ids['projects'][0],'report_kind':'service','groq_action':'prepare','service':'ai_page_analysis','facts':facts,'lang':'en'}
        api=base+'/api/local-reports'
        r=context.request.post(api,data=body);check('HTTP prepare',r.status==200 and r.json()['provider_called'] is False and r.json()['charged_cents']==0)
        digest=r.json()['input_digest'];payload=dict(body,groq_action='import',input_digest=digest,observed_at='2026-11-11T01:00:00Z',response=json.dumps(raw),request_key=secrets.token_hex(16))
        first=context.request.post(api,data=payload);again=context.request.post(api,data=payload);check('HTTP replay',first.status==201 and again.status==200 and first.json()['report_id']==again.json()['report_id'] and again.json()['replayed'])
        changed=json.loads(json.dumps(payload));changed['facts'][0]['value']='changed';changed['request_key']=secrets.token_hex(16);r=context.request.post(api,data=changed);check('changed input binding rejected',r.status==422 and r.json()['error']=='GROQ_INPUT_BINDING_MISMATCH')
        command(EXEC+['php','-r',"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute(["+str(ids['projects'][1])+","+str(ids['user'])+"]);"])
        for mutation,status in [({'csrf':'wrong'},403),({'project_id':ids['projects'][1]},403),({'groq_action':'unknown'},422),({'facts':[]},422),({'facts':facts*21},422),({'service':'metadata'},422),({'unexpected':True},422)]:
            r=context.request.post(api,data=dict(body,**mutation));check('negative HTTP '+str(list(mutation)),r.status==status)
        anonymous=browser.new_context();check('anonymous denied',anonymous.request.post(api,data=body).status==401);anonymous.close()
        browser.close();browser=None
    completed=True

finally:
    if browser:
        try: browser.close()
        except Exception: pass
    if ids:
        try:
            command(EXEC+['php','-r',"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();foreach(['service_runs','project_urls'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute(["+str(ids['projects'][0])+"]);"])
            fixture('cleanup')
        except Exception as error: cleanup_errors.append(type(error).__name__)
    if pid and pid.isdigit():
        try: command(['exec',CONTAINER,'kill',pid]);command(['exec',CONTAINER,'rm','-f',log])
        except Exception as error: cleanup_errors.append(type(error).__name__)
    temporary.cleanup()
    (OUT/'browser.json').write_text(json.dumps({'completed':completed,'checks':checks,'details':details,'cleanup_errors':cleanup_errors,'profile':'Groq import form and authenticated HTTP','scope':'Selected Groq modes imported through real form/HTTP;synthetic envelopes;MySQL/ACL/CSRF/replay/errors/labels/focus/mobile/PDF EN/RU/UK/UA;no external calls or manual accessibility acceptance.'},ensure_ascii=False,indent=2)+'\n')
    if cleanup_errors: raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print('PASS',len(checks),'Groq import browser checks')
