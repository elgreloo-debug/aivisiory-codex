"""Offline end-to-end checks. Run in the disposable MySQL environment from the repository root."""
import json,os,pathlib,subprocess,socket,tempfile,time
from playwright.sync_api import sync_playwright
root=pathlib.Path(__file__).resolve().parents[1]
os.chdir(root)
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):
    raise SystemExit('Disposable MySQL required')
php=os.getenv('PHP_BINARY','php')
fixture="""require 'tests/support/LargeDatasetFixture.php';require_once 'src/Security.php';
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$t=$f->tenant;$u=$f->user;
try{
 $url='https://large.example/page';
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);
 $id=(int)$db->lastInsertId();
 $other=$url.'?variant=2';
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$other,hash('sha256',$other,true)]);
 session_start(\\AIVisiory\\Security\\Security::sessionOptions(false));
 $_SESSION=['tenant_id'=>$t,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
 session_write_close();echo json_encode([$p,$id,session_id()]).PHP_EOL;flush();fgets(STDIN);
}finally{
 foreach(['service_alerts','service_monitor_rules','service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
 $f->cleanup();
}"""
with tempfile.TemporaryDirectory() as tmp,socket.socket() as sock:
    sock.bind(('127.0.0.1',0));address='127.0.0.1:'+str(sock.getsockname()[1]);sock.close()
    base='http://'+address
    args=[php,'-d','display_errors=stderr','-d','session.save_path='+tmp]
    server=subprocess.Popen(args+['-S',address,'-t','public','scripts/dev_router.php'],stderr=subprocess.DEVNULL)
    try:
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.getenv('CHROMIUM_PATH'),args=['--disable-gpu','--disable-dev-shm-usage'])
            for locale,width in [('ru',1366),('uk',390),('en',1024)]:
                db=subprocess.Popen(args+['-r',fixture],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
                try:
                    project,page,sid=json.loads(db.stdout.readline())
                    ctx=browser.new_context(viewport={'width':width,'height':900},service_workers='block')
                    ctx.add_cookies([{'name':'PHPSESSID','value':sid,'url':base}])
                    ctx.route('**/*',lambda route:route.continue_() if route.request.url.startswith(base+'/') else route.abort())
                    tab=ctx.new_page();errors=[];requests=[]
                    tab.on('pageerror',lambda e:errors.append(str(e)[:140]))
                    tab.on('response',lambda r:requests.append(r.status) if r.request.method=='POST' and r.url.endswith('/api/local-reports') else None)
                    tab.set_default_timeout(12000)
                    res=tab.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&url_id={page}&lang={locale}')
                    assert res.status==200,res.status
                    tab.locator('#advanced-copy').evaluate('(n)=>n.open=true')
                    html='<html><body><main><h1>Tea</h1><p>Tea is a drink made by infusing leaves in hot water.</p></main></body></html>'
                    tab.fill('#analysis-html',html)
                    panel=tab.locator('#client-launch')
                    panel.locator('button').first.click()
                    tab.locator('#client-launch progress[value="100"]').wait_for(timeout=60000)
                    assert requests==[201]*12,requests
                    assert panel.locator('#client-brief').count()==1
                    for text in ['CSV','Excel XML']:
                        with tab.expect_download() as download:panel.get_by_text(text,exact=True).click()
                        assert 'large.example/page' in download.value.path().read_text()
                    assert '<title>Tea</title>' in panel.locator('pre').nth(1).text_content()
                    # Chromium print rendering, not only a check of the export button.
                    tab.evaluate('''() => {
                        document.querySelectorAll('#client-brief details').forEach(d=>d.open=true);
                        document.body.classList.add('printing-brief');
                    }''')
                    pdf=tab.pdf(format='A4',print_background=True)
                    text=subprocess.check_output(['pdftotext','-','-'],input=pdf).decode()
                    assert 'large.example/page' in text and 'JSON [{' not in text,'Invalid print view'
                    tab.evaluate("document.body.classList.remove('printing-brief')")
                    baseline=int(panel.locator('ol li a').first.inner_text().split('#')[-1])
                    pack=json.loads(pathlib.Path('tests/fixtures/service_inputs_v276.json').read_text().replace('https://example.org/','https://large.example/'))
                    data=pack['inputs']
                    for service in ('ga4','gsc','gsc_queries'):
                        data[service]['rows']=[r for r in data[service]['rows'] if r['url']==pack['url']]
                    ga=data['ga4']
                    ga.update(start='2026-10-20',end='2026-10-21')
                    ga['rows'].append(dict(ga['rows'][0],date='2026-10-21',sessions=50,converted_sessions=1,conversions=1))
                    for service in ('reports','seo_copilot','fix_verification'):
                        data[service]['report_id']=baseline
                    tab.fill('#analysis-html',data['page_seo']['html'])
                    tab.locator('#client-bundle').evaluate('(n)=>n.parentElement.parentElement.open=true')
                    payload={'project_id':project,'url':pack['url'],'inputs':data}
                    tab.fill('#client-bundle',json.dumps(dict(payload,project_id=0)))
                    assert panel.locator('button').first.is_disabled()
                    tab.fill('#client-bundle',json.dumps(payload))
                    assert '35/35' in panel.inner_text(),panel.inner_text()[:480]
                    assert panel.locator('button').first.is_enabled(),panel.inner_text()[:500]
                    panel.locator('button').first.click()
                    tab.locator('#client-launch progress[value="100"]').wait_for(timeout=90000)
                    assert requests[12:]==[201]*39,(requests[12:],panel.locator('ol').inner_text()[:1500])
                    assert panel.locator('ol li a').count()==39,panel.locator('ol').inner_text()[:1500]
                    assert 'GA4 · organic_search' in panel.inner_text()
                    projection=panel.locator('details').filter(has=tab.locator('summary').filter(has_text='GSC · 2026-10-01')).last
                    projection.locator('summary').click()
                    projection.locator('input').fill('5')
                    projection.locator('button').click()
                    assert projection.locator('[role=status]').inner_text().endswith('· 3')
                    assert 'MISSING_TITLE' in panel.locator('#client-brief').inner_text()
                    assert tab.evaluate('document.documentElement.scrollWidth <= innerWidth+2'), 'Horizontal overflow'
                    for w in (360,768,1440):
                        tab.set_viewport_size({'width':w,'height':900})
                        assert tab.evaluate('document.documentElement.scrollWidth <= innerWidth+2'), (locale,w)
                    assert panel.get_by_role('progressbar').get_attribute('aria-label')
                    assert panel.locator('button').evaluate_all('(buttons)=>buttons.every(b=>b.textContent.trim() || b.getAttribute("aria-label"))')
                    # Exercise actual event ordering across all workspace scripts.
                    picker=tab.locator('#workspace-page-picker')
                    other=picker.locator('option').evaluate_all('(rows)=>rows.find(r=>r.textContent.includes("variant=2")).value')
                    picker.select_option(other)
                    assert tab.input_value('#analysis-html')=='' and tab.input_value('#client-bundle')==''
                    assert panel.locator('button').first.is_disabled() and not panel.locator('#client-brief').count()
                    picker.select_option(str(page))
                    assert tab.input_value('#analysis-html')==data['page_seo']['html']
                    assert panel.locator('button').first.is_enabled()
                    print('PASS Chromium 35 services + 4 modes, wrong project blocked',flush=True)
                    assert not errors,errors
                    print('PASS',locale,width,'HTML batch and downloads',flush=True)
                    ctx.close()
                finally:
                    db.stdin.close()
                    assert db.wait(timeout=15)==0
            browser.close()
    finally:
        server.terminate();server.wait(timeout=8)
