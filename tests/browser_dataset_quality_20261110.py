"""Local Playwright acceptance of native GSC/GA4 JSON upload, resume and errors; no external API."""
from pathlib import Path
import hashlib, json, os, secrets, subprocess, tempfile, time, urllib.request
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/os.getenv('AIVISIORY_BROWSER_QUALITY_OUT','verification/dataset-source-quality-2026-11-10/browser')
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
small_regression=True;source_rows=3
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
    cases=json.loads((ROOT/'tests/fixtures/p1_input_modes_20261106/extra.json').read_text())['cases']
    import copy
    native=copy.deepcopy(cases['gsc/native_envelope']['input']);native['response']['rows']=[];native['response']['rowCount']=source_rows+100
    large=temp/'large.json'
    with large.open('w',encoding='utf-8') as stream:
        # Put provider/period after rows to exercise streaming metadata order.
        stream.write('{"response":{"rowCount":'+str(source_rows+100)+',"rows":[')
        for index in range(source_rows):
            row={'keys':[('q'*480 if not small_regression else 'q')+f'{index:05d}','https://example.org/'+('p'*1980+'/' if not small_regression else '')+str(index),'2026-10-20'],'clicks':1,'impressions':2,'position':3}
            stream.write((',' if index else '')+json.dumps(row,separators=(',',':')))
        stream.write(']},"request_context":'+json.dumps(native['request_context'])+',"period":'+json.dumps(native['period'])+',"provider":"google_gsc"}')
    with large.open('rb') as stream: source_hash=hashlib.file_digest(stream,'sha256').hexdigest()
    check('source profile byte bound',large.stat().st_size<16*1024*1024 if small_regression else large.stat().st_size>16*1024*1024)
    single=copy.deepcopy(cases['gsc/native_envelope']['input']);single['response']['rows']=single['response']['rows'][:1];single['response']['rowCount']=1
    small=temp/'gsc.json';small.write_text(json.dumps(single,separators=(',',':')))
    malformed=temp/'invalid.json';malformed.write_text(small.read_text()+' trailing')
    exponent=temp/'exponent.json';exponent.write_text(small.read_text().replace('"rowCount":1','"rowCount":1e0'))
    ga_data=copy.deepcopy(cases['ga4/native_envelope']['input']);ga_data['response']['metadata']['currencyCode']='USD';ga_data['response']['metadata']['samplingMetadatas']=[{'samplesReadCount':'1','samplingSpaceSize':'10'}];ga_data['response']['rows']=[{'dimensionValues':[{'value':'20261020'},{'value':'https://example.org/a'},{'value':'organic'}],'metricValues':[{'value':'3'},{'value':'0.125001'},{'value':'-1.25'}]},{'dimensionValues':[{'value':'20261020'},{'value':'https://example.org/b'},{'value':'email'}],'metricValues':[{'value':'2'},{'value':'0.874999'},{'value':'0.25'}]}]
    ga=temp/'ga.json';ga.write_text(json.dumps(ga_data))
    with sync_playwright() as playwright:
        launch={'executable_path':'/usr/bin/chromium','args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
        if ENV.get('HTTP_PROXY'): launch['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
        browser=playwright.chromium.launch(**launch);context=browser.new_context(viewport={'width':1280,'height':900})
        context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}])
        page=context.new_page();page.set_default_timeout(30000)
        page.add_init_script('''window.__maxSlice=0;File.prototype.text=function(){throw Error('WHOLE_FILE_READ');};File.prototype.arrayBuffer=function(){throw Error('WHOLE_FILE_READ');};File.prototype.slice=function(a,b){window.__maxSlice=Math.max(window.__maxSlice,b-a);return Blob.prototype.slice.call(this,a,b);};''')
        def intercept(route):
            global writes,lost,lose_next,pause_next
            request=route.request
            if request.method=='POST':
                body=json.loads(request.post_data);writes+=1
                if body.get('action')=='append' and lose_next:
                    lose_next=False;response=route.fetch();check('JSON chunk commits before lostresponse',response.status==200);lost=True;route.abort('failed');return
                if body.get('action')=='append' and pause_next:
                    pause_next=False;response=route.fetch();check('JSON chunk commits beforepause',response.status==200);page.evaluate("()=>document.getElementById('upload-pause').click()");route.fulfill(response=response);return
            route.continue_()
        page.route('**/api/large-datasets',intercept)
        def wait(predicate,arg=None,timeout=240):
            deadline=time.monotonic()+timeout
            while time.monotonic()<deadline:
                if page.evaluate(predicate,arg): return
                page.wait_for_timeout(80)
            raise RuntimeError('LOCAL_BROWSER_STATE_TIMEOUT')
        def open_page(lang,service='gsc'):
            page.goto(base+'/large-datasets?project_id='+str(ids['projects'][0])+'&lang='+lang)
            wait("()=>!!window.LargeUploadReader&&document.readyState==='complete'")
            page.locator('#upload-start').fill('2026-10-01');page.locator('#upload-end').fill('2026-10-31');page.locator('#upload-service').select_option(service)
        def start(path):
            page.locator('#upload-file').set_input_files(str(path));page.locator('#upload-begin').click()
            wait("()=>document.getElementById('dataset-upload').getAttribute('aria-busy')!=='true'")
        def api(action,extra=None,post=False):
            return page.evaluate('''async args=>{const c=JSON.parse(document.getElementById('large-dataset-config').textContent);const data={project_id:c.project_id,lang:c.lang,action:args.action,...args.extra};let url='/aivisiory/api/large-datasets';let options={};if(args.post){options={method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:c.csrf,...data})};}else url+='?'+new URLSearchParams(data);const r=await fetch(url,options);return {status:r.status,body:await r.json()};}''',{'action':action,'extra':extra or {},'post':post})
        def erase_complete(dataset_id):
            page.locator('#dataset-select').select_option(dataset_id);page.locator('#dataset-confirm').check();page.locator('#dataset-erase').click()
            wait("id=>![...document.querySelectorAll('#dataset-select option')].some(x=>x.value===id)",dataset_id)
        for lang in ['en','ru','uk']:
            open_page(lang)
            check('JSON selectable '+lang,'.json' in page.locator('#upload-file').get_attribute('accept'))
            check('source help localized '+lang,'JSON' in page.locator('#upload-help').inner_text())
            before=writes;start(malformed)
            check('malformed source rejected beforewrite '+lang,writes==before)
            check('localized syntax error '+lang,page.locator('#upload-error').inner_text()==texts[lang]['upload']['format'])
            check('file error focus andassociation '+lang,page.locator('#upload-file').get_attribute('aria-invalid')=='true' and page.locator('#upload-file').evaluate('(e)=>e===document.activeElement') and 'upload-error' in page.locator('#upload-file').get_attribute('aria-describedby'))
            if lang=='en':
                before=writes;start(ga);check('native wrong service rejected before write',writes==before and page.locator('#upload-error').inner_text()==texts[lang]['upload']['settings'])
                lose_next=True;start(large);check('lost response exercised',lost);check('native header not stored in browser resume metadata',page.evaluate("()=>Object.entries(localStorage).filter(([k])=>k.startsWith('aivisiory:large-upload:')).every(([,v])=>!JSON.parse(v).metadata.native)"))
                current=api('list')['body']['items'];check('partial dataset retained',len(current)==1 and current[0]['state']=='OPEN' and current[0]['rows']>0)
                before=writes;start(small);check('wrongfile refused withoutwrite',writes==before and page.locator('#upload-error').inner_text()==texts[lang]['upload']['mismatch'])
                open_page(lang);start(large)
            else:
                page.locator('#upload-service').select_option('ga4');start(ga)
            check('upload completes '+lang,page.locator('#upload-status').inner_text()==texts[lang]['upload']['done'])
            current=api('list')['body']['items'];check('one completed dataset '+lang,len(current)==1 and current[0]['state']=='COMPLETED');dataset_id=current[0]['id'];summary=api('summary',{'id':dataset_id})['body']
            if lang=='en':
                check('all rows afterresume',summary['rows']==source_rows);check('independent GSC totals',summary['metrics']=={'clicks':source_rows,'impressions':2*source_rows,'ctr':.5,'position':3});check('source SHA exact',summary['source_sha256']==source_hash);check('native source incompleteness preserved',summary['source_context']['complete'] is False and not summary['independently_verified']);factor=api('factors',{'id':dataset_id})['body']['factors']['K01'];check('native factor context preserved',factor['evidence']['source_context']['complete'] is False)
                details['large_source']={'bytes':large.stat().st_size,'rows':source_rows,'chunks':summary['next_sequence'],'sha256':source_hash}
                for extra,code in [({'json_rows':'[]','rows':[]},'INVALID_BODY'),({'json_rows':'[]','csv':'x'},'INVALID_BODY'),({'json_rows':'[]','unexpected':1},'UNKNOWN_DATASET_FIELD')]:
                    response=api('append',{'id':dataset_id,'sequence':0,**extra},True);check('conflicting/unknown transport '+code,response['status']==422 and response['body']['error']==code)
                response=api('append',{'id':dataset_id,'sequence':0,'json_rows':'[]','csrf':'invalid'},True);check('raw JSON CSRF retained',response['status']==403 and response['body']['error']=='CSRF_INVALID')
                response=api('append',{'project_id':ids['projects'][1],'id':dataset_id,'sequence':0,'json_rows':'[}'},True);check('foreign project rejected beforedecode',response['status']==404)
            else:
                check('GA4 exactsigned andfractional totals '+lang,summary['metrics']['sessions']==5 and summary['metrics']['conversions']==1 and summary['metrics']['revenue_cents']==-100 and summary['metrics']['conversion_rate'] is None)
            check('bounded browser reads '+lang,page.evaluate('window.__maxSlice===65536'))
            for action in ['summary','rows','groups','factors']:
                page.locator('#dataset-select').select_option(dataset_id);page.locator('#dataset-action').select_option(action)
                page.locator('#dataset-load').click() if page.locator('#dataset-load').count() else page.locator('#dataset-view button[type="submit"]').click()
                wait("()=>document.getElementById('dataset-results').getAttribute('aria-busy')==='false'")
                body=page.locator('#result-content').inner_text()
                check('source warning visible '+lang+' '+action,texts[lang]['ui']['source_limited'] in body)
                check('source resource visible '+lang+' '+action,('sc-domain:example.org' if lang=='en' else 'properties/123') in body)
                check('source timezone visible '+lang+' '+action,'UTC' in body)
                check('source flag rendered '+lang+' '+action,(texts[lang]['ui']['claim_incomplete'] if lang=='en' else texts[lang]['ui']['sampling_yes']) in body)
                check('view source matches summary '+lang+' '+action,api(action,{'id':dataset_id,**({'dimension':'query' if lang=='en' else 'channel'} if action=='groups' else {})})['body']['source_context']==summary['source_context'])
            # Missing context must remain unknown, even after a limited native view.
            canonical=api('create',{'service':'gsc','metadata':{'start':'2026-10-01','end':'2026-10-31'},'source_sha256':'c'*64,'request_key':secrets.token_hex(16)},True)['body']['id']
            api('append',{'id':canonical,'sequence':0,'rows':[{'date':'2026-10-20','query':'context unknown','url':'https://example.org/a','clicks':1,'impressions':2,'position':3}]},True)
            api('finish',{'id':canonical,'rows':1,'chunks':1,'source_sha256':'c'*64},True)
            page.reload();wait("()=>!!window.LargeUploadReader&&document.readyState==='complete'")
            for action in ['summary','rows','groups','factors']:
                page.locator('#dataset-select').select_option(canonical);page.locator('#dataset-action').select_option(action);page.locator('#dataset-view button[type="submit"]').click()
                wait("()=>document.getElementById('dataset-results').getAttribute('aria-busy')==='false'")
                body=page.locator('#result-content').inner_text();check('unknown source visible '+lang+' '+action,texts[lang]['ui']['source_unknown'] in body and texts[lang]['ui']['source_limited'] not in body)
            erase_complete(canonical)
            # A supplied claim of completeness still must not become provider verification.
            claims={'provider':'google_gsc','property':'sc-domain:example.org','timezone':'UTC','complete':True,'sampled':False}
            claimed=api('create',{'service':'gsc','metadata':{'start':'2026-10-01','end':'2026-10-31','_source_context':claims},'source_sha256':'d'*64,'request_key':secrets.token_hex(16)},True)['body']['id']
            api('append',{'id':claimed,'sequence':0,'rows':[{'date':'2026-10-20','query':'claims only','url':'https://example.org/a','clicks':1,'impressions':2,'position':3}]},True)
            api('finish',{'id':claimed,'rows':1,'chunks':1,'source_sha256':'d'*64},True)
            page.reload();wait("()=>!!window.LargeUploadReader&&document.readyState==='complete'")
            for action in ['summary','rows','groups','factors']:
                page.locator('#dataset-select').select_option(claimed);page.locator('#dataset-action').select_option(action);page.locator('#dataset-load').click()
                wait("()=>document.getElementById('dataset-results').getAttribute('aria-busy')==='false'")
                body=page.locator('#result-content').inner_text();check('complete remains unverified '+lang+' '+action,texts[lang]['ui']['source_unverified'] in body and texts[lang]['ui']['claim_complete'] in body)
            erase_complete(claimed)
            for width in [390,1280]:
                page.set_viewport_size({'width':width,'height':900});check('responsive '+lang+' '+str(width),page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
            erase_complete(dataset_id)
            if lang=='ru':
                open_page(lang);pause_next=True;start(small);check('pause keepsunfinished JSON',page.locator('#upload-status').inner_text()==texts[lang]['upload']['paused']);page.locator('#upload-discard').click()
                check('discard requiresconfirmation',page.locator('#upload-error').inner_text()==texts[lang]['upload']['cancel_needed'])
                page.locator('#upload-confirm').check();page.locator('#upload-discard').click();wait("()=>document.getElementById('dataset-upload').getAttribute('aria-busy')!=='true'")
                check('own unfinished dataset discarded',not api('list')['body']['items'])
            if lang=='uk':
                open_page(lang);start(exponent)
                check('exponent notsilently coerced',page.locator('#upload-error').inner_text()==texts[lang]['errors']['numeric'])
                states=api('list')['body']['items'];check('invalid numeric source nevercompleted',len(states)==1 and all(x['state']=='OPEN' and x['rows']==0 for x in states))
                page.locator('#upload-confirm').check();page.locator('#upload-discard').click();wait("()=>document.getElementById('dataset-upload').getAttribute('aria-busy')!=='true'")
            page.screenshot(path=str(OUT/('form-'+lang+'.png')))
        browser.close();browser=None
    completed=True
finally:
    if browser:
        try: browser.close()
        except Exception: pass
    if ids:
        try: fixture('cleanup')
        except Exception as error: cleanup_errors.append(type(error).__name__)
    if pid and pid.isdigit():
        try: command(['exec',CONTAINER,'kill',pid]);command(['exec',CONTAINER,'rm','-f',log])
        except Exception as error: cleanup_errors.append(type(error).__name__)
    temporary.cleanup()
    (OUT/'browser.json').write_text(json.dumps({'completed':completed,'checks':checks,'details':details,'cleanup_errors':cleanup_errors,'profile':'small-regression' if small_regression else 'large-source','scope':'Local Chromium source-quality warnings in four views, incomplete GSC, sampled GA4 and unknown canonical context, EN/RU/UK; small regression only, not provider acceptance.'},ensure_ascii=False,indent=2)+'\n')
    if cleanup_errors: raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print('PASS',len(checks),'browser dataset quality checks')
