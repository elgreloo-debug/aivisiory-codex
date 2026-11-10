"""Local Playwright acceptance of native GSC/GA4 JSON upload, resume and errors; no external API."""
from pathlib import Path
import hashlib, json, os, secrets, subprocess, tempfile, time, urllib.request
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/os.getenv('AIVISIORY_BROWSER_COMPARISON_OUT','verification/comparison-context-2026-11-10/browser')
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
    uid=command(EXEC+['php','-r',"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute(["+str(ids['tenant'])+","+str(ids['projects'][0])+",'https://example.org/article',hash('sha256','https://example.org/article',true)]);echo $db->lastInsertId();"])
    if not uid.isdigit(): raise RuntimeError('OWN_URL_REQUIRED')
    from pypdf import PdfReader
    from io import BytesIO
    seed="require 'src/Db.php';require 'src/ServiceWorkbench/Store.php';$db=AIVisiory\\Infrastructure\\Db::connect();$f=json_decode(file_get_contents('tests/fixtures/dataset_comparison_20261105/cases.json'),true)['gsc'];$ids=[];foreach(['valid','missing_filters'] as $kind)foreach(['baseline','current'] as $side){$data=$f[$side];if($kind==='missing_filters')unset($data['_source_context']['filters']);$ids[$kind][$side]=AIVisiory\\ServiceWorkbench\\Store::save($db,"+str(ids['tenant'])+","+str(ids['user'])+","+str(ids['projects'][0])+",'gsc',$data,bin2hex(random_bytes(16)),'en')['report_id'];}echo json_encode($ids);"
    reports=json.loads(command(EXEC+['php','-r',seed]))
    expected={'en':'Source resource, time zone or filter metadata is missing or invalid.','ru':'Ресурс, часовой пояс или метаданные фильтров источника отсутствуют либо некорректны.','uk':'Ресурс, часовий пояс або метадані фільтрів джерела відсутні чи некоректні.'}
    with sync_playwright() as playwright:
        launch={'executable_path':'/usr/bin/chromium','args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
        if ENV.get('HTTP_PROXY'):launch['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
        browser=playwright.chromium.launch(**launch);context=browser.new_context(viewport={'width':1280,'height':900});context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);page=context.new_page();page.set_default_timeout(20000)
        for lang in ['en','ru','uk']:
            page.goto(base+'/analysis-workspace?project_id='+str(ids['projects'][0])+'&lang='+lang);page.locator('#service-workbench > details').evaluate('e=>e.open=true');form=page.locator('#dataset-comparison-form')
            for kind in ['missing_filters','valid']:
                form.locator('[name=compare_baseline]').fill(str(reports[kind]['baseline']));form.locator('[name=compare_current]').fill(str(reports[kind]['current']));form.locator('[name=group_by]').select_option('query')
                with page.expect_response(lambda r:r.request.method=='GET' and '/api/local-reports?' in r.url and 'compare_baseline=' in r.url and 'format=pdf' not in r.url) as pending_response:form.locator('button[type=submit]').click()
                response=pending_response.value;data=response.json();page.wait_for_timeout(150)
                check('read-only comparison HTTP200 '+lang+' '+kind,response.status==200);result=page.locator('#dataset-comparison-result');text=result.inner_text()
                if kind=='missing_filters':
                    check('context rejected '+lang,data['comparison']['status']=='INCOMPARABLE' and data['comparison']['groups']==[]);check('localized reason '+lang,expected[lang] in text and 'INVALID_SOURCE_CONTEXT' not in text);check('focus result '+lang,result.evaluate('e=>e===document.activeElement'))
                    href=page.locator('#dataset-comparison-pdf').get_attribute('href');pdf_response=context.request.get(base.split('/aivisiory')[0]+href);check('PDF HTTP200 '+lang,pdf_response.status==200);pdf=pdf_response.body();(OUT/('invalid-context-'+lang+'.pdf')).write_bytes(pdf);text_pdf=' '.join(' '.join(p.extract_text() or '' for p in PdfReader(BytesIO(pdf)).pages).split());check('localized PDF reason '+lang,expected[lang] in text_pdf)
                    for width in [390,1280]:page.set_viewport_size({'width':width,'height':900});check('responsive '+lang+' '+str(width),page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
                    result.screenshot(path=str(OUT/('invalid-context-'+lang+'.png')))
                else:check('valid comparison unaffected '+lang,data['comparison']['status']=='PARTIAL_COMPARISON' and len(data['comparison']['groups'])>0 and expected[lang] not in text)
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
    (OUT/'browser.json').write_text(json.dumps({'completed':completed,'checks':checks,'details':details,'cleanup_errors':cleanup_errors,'profile':'comparison context','scope':'Read-only saved comparison UI/HTTP/PDF for missing source filters vs valid reports EN/RU/UK,focus,responsive;not all browsers/full accessibility.'},ensure_ascii=False,indent=2)+'\n')
    if cleanup_errors: raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print('PASS',len(checks),'comparison context browser checks')
