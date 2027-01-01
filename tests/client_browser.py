"""Offline end-to-end checks. Run in the disposable MySQL environment from the repository root."""
import sys,secrets,json,os,pathlib,subprocess,socket,tempfile,time
from playwright.sync_api import sync_playwright,expect
import re

def standard_export(tab,ctx):
    import io,zipfile
    csv=('# Ресурс: large.example – GA4\n# Дата начала: 20241130\n# Дата окончания: 20241202\n'
         'Заголовок страницы и класс экрана,Просмотры,Количество событий,Ключевые события\n'
         '"<img src=x>, test",233,700,14\n').encode('utf-8-sig')
    def search_zip(first):
        archive=io.BytesIO()
        with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as files:
            for column,rows in [('Дата',first+'2024-12-01,40,100,40%,2\n2024-12-02,20,100,20%,4'),
                                ('Популярные запросы','tea,2,200,1%,5'),
                                ('Популярные страницы','https://large.example/page,60,200,30%,3')]:
                files.writestr(column+'.csv',column+',Kлики,Показы,CTR,Позиция\n'+rows+'\n')
        return dict(name='data.zip',mimeType='application/zip',buffer=archive.getvalue())
    panel=tab.locator('#standard-google-export')
    panel.locator('summary').click()
    panel.locator('[name=ga4]').set_input_files(dict(name='data.csv',mimeType='text/csv',buffer=csv))
    search=panel.locator('[name=gsc]')
    search.set_input_files(search_zip('2024-11-29,0,0,0%,0\n'))
    with ctx.expect_page() as gap:
        panel.locator('button').click()
    warning=gap.value
    warning.wait_for_load_state()
    expect(warning.locator('[role=alert]')).to_contain_text(
        {'ru':'пропущены даты','uk':'пропущено дати','en':'Dates are missing'}[locale])
    assert not warning.locator('#decline_detection,#search-history').count()
    assert warning.locator('.cards strong').all_text_contents()==['233','700','14','1']
    warning.close()
    search.set_input_files(search_zip('2024-11-30,0,0,0%,0\n'))
    with ctx.expect_page() as popup:
        panel.locator('button').click()
    report=popup.value
    report.wait_for_load_state()
    assert report.locator('.cards strong').all_text_contents()[:2]==['60','200']
    assert report.locator('.cards strong').all_text_contents()[4:]==['233','700','14','1']
    assert report.locator('tr').filter(has_text='2024-11-30').locator('td').all_text_contents()==['2024-11-30','0','0','—','—']
    assert report.locator('script').evaluate_all('els=>els.map(el=>el.getAttribute("src"))')==['/aivisiory/assets/js/vision.js']
    assert not report.locator('img[src="x"]').count()
    assert report.locator('.client-rail a[href*="project_id='+str(project)+'"]').count()>=2
    assert report.locator('#decline_detection .item').count()==1
    for service in ('ctr_opportunities','ranking_opportunities'):
        assert report.locator('#'+service+' tbody tr').count()==1
    report.locator('details').evaluate_all('rows=>rows.forEach(row=>row.open=true)')
    assert report.evaluate('document.documentElement.scrollWidth<=innerWidth')
    assert not report.locator('#search-history').count()
    report.close()
    assert not panel.locator('[name=save_ga4]').is_checked()
    panel.locator('[name=save_search]').check()
    panel.locator('[name=save_ga4]').check()
    history=[]
    for _ in range(2):
        with ctx.expect_page() as save_tab:
            panel.locator('button').click()
        saved=save_tab.value
        saved.wait_for_load_state()
        links=saved.locator('#search-history a[data-check]')
        urls=links.evaluate_all('rows=>Object.fromEntries(rows.map(a=>[a.dataset.check,a.href]))')
        assert set(urls)=={'ga4','gsc','gsc_queries','ctr_opportunities','ranking_opportunities','decline_detection'},saved.locator('body').inner_text()[:150]
        assert saved.evaluate('document.documentElement.scrollWidth<=innerWidth')
        history.append(urls)
        saved.close()
    assert history[0]==history[1]
    saved=ctx.new_page()
    saved.set_default_timeout(15000)
    for service,url in urls.items():
        assert saved.goto(url).status==200
        expect(saved.locator('#service-select')).to_have_value(service)
        expect(saved.locator('#service-content')).not_to_be_empty()
        assert 'service_report_id=' in saved.url
        if service in ('gsc','gsc_queries','ga4'):
            expect(saved.locator('#service-content .supplemental-evidence').first).to_be_visible()
            upload=saved.locator('.service-next a[href$="#standard-google-export"]')
            expect(upload).to_contain_text('CSV' if service=='ga4' else 'ZIP')
            assert upload.get_attribute('href')==f'/aivisiory/analysis-workspace?project_id={project}&lang={locale}#standard-google-export'
            assert saved.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert saved.goto(f'{base}/aivisiory/dashboard?project_id={project}&lang={locale}').status==200
    entry=saved.locator('#project-sources [data-import="gsc"]')
    expect(entry).to_contain_text('60 /')
    expect(entry).to_contain_text('200')
    assert 'service_report_id='+urls['gsc'].split('service_report_id=')[1].split('#')[0] in entry.get_attribute('href')
    ga_entry=saved.locator('#project-sources [data-import="ga4"]')
    expect(ga_entry).to_contain_text('233')
    expect(ga_entry).to_contain_text({'en':'Views','uk':'Перегляди','ru':'Просмотры'}[locale])
    entry.click()
    expect(saved.locator('#service-select')).to_have_value('gsc')
    saved.locator('.service-next a[href$="#standard-google-export"]').click()
    fresh=saved.locator('#standard-google-export')
    expect(fresh.locator('form')).to_be_visible()
    for consent in ('save_search','save_ga4','save_conversion'):
        assert not fresh.locator(f'[name={consent}]').is_checked()
    fresh.locator('[name=gsc]').set_input_files(search_zip('2024-11-30,0,0,0%,0\n'))
    landing=('# Property: large.example\n# Start date: 20241130\n# End date: 20241202\n'
             'Landing page,Sessions,Key events,Session key event rate\n/site,240,0,0\n(not set),5,1,0.4\n')
    fresh.locator('[name=landing]').set_input_files(dict(name='landing.csv',mimeType='text/csv',buffer=landing.encode()))
    fresh.locator('[name=save_search]').check()
    fresh.locator('[name=save_conversion]').check()
    with ctx.expect_page() as next_tab:
        fresh.locator('button').click()
    repeat=next_tab.value
    repeat.wait_for_load_state()
    traffic=repeat.locator('#conversion_opportunities')
    assert traffic.locator('.cards strong').all_text_contents()==['245','1','5','—']
    assert traffic.locator('#ga4-assigned dd').all_text_contents()[:3]==['240','0','0']
    expect(traffic.locator('#ga4-assigned dd').last).to_have_text(re.compile(r'^0(?:[,.]00)?%$'))
    expect(traffic.locator('[role=alert]')).to_contain_text('(not set)')
    expect(traffic.locator('#ga4-session-rate')).to_contain_text('H25')
    performance=traffic.locator('#ga4-landing-breakdown')
    performance.locator('summary').click()
    expect(performance.locator('summary')).to_contain_text('O11')
    assert performance.locator('tbody td').all_text_contents()[:4]==['/site','240','0','0']
    assert repeat.evaluate('document.documentElement.scrollWidth<=innerWidth')
    expect(traffic.locator('.item')).to_contain_text('/site')
    assert repeat.locator('#search-history a[data-check=conversion_opportunities]').count()==1
    assert repeat.locator('#search-history a[data-check=ga4]').count()==0
    new_url=repeat.locator('#search-history a[data-check=gsc]').evaluate('a=>a.href')
    assert new_url!=urls['gsc']
    assert saved.goto(new_url).status==200
    guide=saved.locator('.service-next')
    expect(guide).to_contain_text({'ru':'сравнение по страницам','uk':'порівняння за сторінками','en':'page comparison'}[locale])
    assert guide.locator('a[href$="#service-content"]').evaluate('a=>a.href')==urls['gsc']
    assert saved.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    repeat.close()
    saved.close()
    panel.locator('summary').click()

def google_import(tab,ctx,project,page,locale,errors):
    assert tab.locator('#google-sources').count()==1
    picker=tab.locator('#workspace-page-picker')
    alternate=picker.locator(f'option:not([value="{page}"])').last.get_attribute('value')
    picker.select_option(value=alternate)
    for link in tab.locator('[data-google-import]').all():
        assert f'url_id={alternate}' in link.get_attribute('href')
    picker.select_option(value=str(page))
    for source in ('ga4','gsc'):
        link=tab.locator(f'[data-google-import="{source}"]')
        target=link.evaluate('(a)=>a.href')
        assert f'url_id={page}' in target and f'lang={locale}' in target
        assert f'project_id={project}' in target and f'focus_service={source}' in target
        check=ctx.new_page()
        check.on('pageerror',lambda e:errors.append(str(e)[:140]))
        assert check.goto(target).status==200
        expect(check.locator('#service-select')).to_have_value(source)
        expect(check.locator('#service-csv-template')).to_be_visible(timeout=5000)
        hint=check.locator('#service-google-csv-help')
        expect(hint).to_be_visible()
        expect(hint).to_contain_text({'en':'headers','ru':'Поддерживаются заголовки','uk':'Підтримуються заголовки'}[locale])
        expect(hint).to_contain_text('revenue_cents' if source=='ga4' else '2,4')
        assert 'service-google-csv-help' in check.locator('#service-data-file').get_attribute('aria-describedby').split()
        with check.expect_download() as template:
            check.locator('#service-csv-template').click()
        header=template.value.path().read_text(encoding='utf-8-sig').strip()
        row=('2025-01-02,https://large.example/page,Organic Search,101,3,4,2050,USD' if source=='ga4'
             else '2025-01-02,tea,https://large.example/page,10,100,2.4,mobile,USA')
        check.set_input_files('#service-data-file',dict(name=source+'.csv',mimeType='text/csv',
            buffer=(header+'\n'+row+'\n').encode()))
        expect(check.locator('#service-data')).to_have_value(re.compile('2025-01-02'))
        parsed=json.loads(check.locator('#service-data').input_value())
        assert parsed['rows'][0]['url']=='https://large.example/page'
        assert parsed['rows'][0]['sessions' if source=='ga4' else 'clicks']==(101 if source=='ga4' else 10)
        localized={
            'ru':('Дата;Страница;Канал;Сеансы;Сеансы с конверсиями;Ключевые события;Общий доход;Валюта',
                  'Дата;Запрос;Страница;Клики;Показы;Средняя позиция;Устройство;Страна'),
            'uk':('Дата;Сторінка;Канал;Сеанси;Сеанси з конверсіями;Ключові події;Загальний дохід;Валюта',
                  'Дата;Запит;Сторінка;Кліки;Покази;Середня позиція;Пристрій;Країна'),
            'en':('Date;Page;Session default channel group;Sessions;Converted sessions;Key events;Total revenue;Currency',
                  'Date;Query;Page;Clicks;Impressions;Position;Device;Country'),
        }
        translated=localized[locale][int(source=='gsc')]
        sample=row.replace(',',';').replace(';2050;', ';20,50;').replace('2.4','2,4')
        def upload(line):
            check.set_input_files('#service-data-file',dict(name='local.csv',mimeType='text/csv',
                buffer=(translated+'\n'+line+'\n').encode('utf-8-sig')))
        upload(sample.replace('20,50','20,500').replace('2,4','2,400'))
        expect(check.locator('#service-data-file')).to_have_js_property('willValidate',True)
        check.wait_for_function("!document.querySelector('#service-data-file').validity.valid")
        upload(sample+'\n'+sample.replace('mobile;USA','MOBILE;usa'))
        expected={'ru':'В записях 1 и 2','uk':'У записах 1 і 2','en':'CSV records 1 and 2'}[locale]
        expect(check.locator('#service-message')).to_contain_text(expected)
        assert not check.locator('#service-data-file').evaluate('field=>field.validity.valid')
        # An invalid replacement must not silently reactivate the earlier valid CSV.
        switch=check.locator('#workspace-page-picker')
        file_field=check.locator('#service-data-file')
        switch.focus()
        switch.select_option(value=alternate)
        assert file_field.evaluate('el=>el.validity.valid')
        expect(check.locator('#service-message')).to_be_empty()
        switch.select_option(value=str(page))
        assert file_field.evaluate('el=>el.validity.customError'),'rejected CSV lost its validation error'
        expect(check.locator('#service-message')).to_contain_text(expected)
        expect(file_field).to_have_attribute('aria-invalid','true')
        assert 'service-message' in file_field.get_attribute('aria-describedby').split()
        assert json.loads(check.input_value('#service-data'))==parsed
        assert check.evaluate("document.querySelector('#workspace-page-picker')===document.activeElement")
        assert not check.locator('#service-form').evaluate('form=>form.checkValidity()')
        # Switching tools on the same URL must not transfer an earlier import.
        tool=check.locator('#service-select')
        alternate_tool='ga4' if source=='gsc' else 'gsc'
        tool.select_option(alternate_tool)
        assert check.input_value('#service-data')=='','service inherited unrelated data'
        assert file_field.evaluate('el=>el.validity.valid')
        assert 'focus_service='+alternate_tool in check.url
        expect(check.locator('#service-message')).to_be_empty()
        check.locator('#factor-enabled').check()
        tool.select_option(source)
        assert not check.is_checked('#factor-enabled')
        assert file_field.evaluate('el=>el.validity.customError')
        expect(check.locator('#service-message')).to_contain_text(expected)
        assert json.loads(check.input_value('#service-data'))==parsed
        tool.select_option(alternate_tool)
        assert check.is_checked('#factor-enabled')
        tool.select_option(source)
        for enabled in (True,False):
            check.locator('#factor-enabled').set_checked(enabled)
            assert file_field.evaluate('el=>el.validity.customError')
            expect(check.locator('#service-message')).to_contain_text(expected)
        if source=='gsc':
            upload(sample+'\n'+sample.replace('mobile;USA',';USA'))
            warning={'ru':'Записи CSV 1 и 2 пересекаются','uk':'Записи CSV 1 і 2 перетинаються','en':'CSV records 1 and 2 overlap'}[locale]
            expect(check.locator('#service-message')).to_contain_text(warning)
            assert not check.locator('#service-data-file').evaluate('field=>field.validity.valid')
        # A new file is being read when the user switches pages.
        check.evaluate("""()=>{
            const read=File.prototype.arrayBuffer;
            File.prototype.arrayBuffer=function(){
                File.prototype.arrayBuffer=read;
                return new Promise(resolve=>{window.finishRead=()=>resolve(read.call(this))});
            };
        }""")
        upload(sample.replace('2025-01-02','2025-01-04'))
        expect(check.locator('#service-run')).to_be_disabled()
        switch.select_option(value=alternate)
        assert file_field.evaluate('el=>el.validity.valid')
        switch.select_option(value=str(page))
        check.evaluate('()=>window.finishRead()')
        interrupted={'ru':'Импорт прерван','uk':'Імпорт перервано','en':'Import interrupted'}[locale]
        expect(check.locator('#service-message')).to_contain_text(interrupted)
        assert file_field.evaluate('el=>el.validity.customError')
        assert json.loads(check.input_value('#service-data'))==parsed
        upload(sample.replace('2025-01-02','2025-01-03'))
        expect(check.locator('#service-data')).to_have_value(re.compile('2025-01-03'))
        upload(sample)
        expect(check.locator('#service-data')).to_have_value(re.compile('2025-01-02'))
        assert json.loads(check.locator('#service-data').input_value())==parsed
        switch.select_option(value=alternate)
        assert check.input_value('#service-data')=='' and check.input_value('#service-data-file')==''
        assert not check.is_checked('#factor-enabled')
        switch.select_option(value=str(page))
        assert json.loads(check.input_value('#service-data'))==parsed
        assert check.input_value('#service-data-file')==''
        def inspect_busy(route):
            trigger=check.locator('button[aria-busy="true"]')
            assert trigger.count()==1 and trigger.is_disabled()
            assert trigger.evaluate("n=>getComputedStyle(n,'::after').animationName")=='av-request-spin'
            route.continue_()
        check.route('**/api/local-reports',inspect_busy,times=1)
        with check.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/api/local-reports')) as reply:
            check.locator('#service-run').click()
        assert reply.value.status==201,(reply.value.status,check.locator('#service-message').inner_text())
        saved=reply.value.json()['saved']
        assert saved['result']['service']==source
        metrics=saved['result']['metrics']
        assert metrics['sessions' if source=='ga4' else 'clicks']==(101 if source=='ga4' else 10)
        expect(check.locator('#service-permalink')).to_be_visible()
        expect(check.locator('#service-run')).to_be_enabled()
        repeat=check.locator('#service-repeat')
        with check.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/api/local-reports')) as rerun:
            repeat.click()
        assert rerun.value.status==201
        repeated=rerun.value.json()
        assert repeated['report_id']!=reply.value.json()['report_id']
        assert repeated['saved']['result']['metrics']==metrics
        expect(check.locator('#service-run')).to_be_enabled()
        if source=='ga4':
            check.emulate_media(reduced_motion='reduce')
            repeat=check.locator('#service-repeat')
            expect(repeat).to_be_visible()
            def reject_repeat(route):
                assert repeat.get_attribute('aria-busy')=='true'
                assert repeat.evaluate("n=>getComputedStyle(n,'::after').animationName")=='none'
                route.abort()
            check.route('**/api/local-reports',reject_repeat,times=1)
            with check.expect_event('requestfailed',predicate=lambda r:r.url.endswith('/api/local-reports')):
                repeat.click()
            expect(repeat).to_be_enabled()
            expect(repeat).to_have_attribute('aria-busy','false')
        assert check.goto(check.locator('#service-permalink').evaluate('(a)=>a.href')).status==200
        expect(check.locator('#service-content')).to_contain_text('2025-01-02')
        assert check.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert check.goto(f'{base}/aivisiory/dashboard?project_id={project}&lang={locale}').status==200
        entry=check.locator(f'#project-sources [data-import="{source}_page"]')
        expect(entry).to_contain_text(f"#{page} ·")
        expect(check.locator(f'#project-sources [data-import="{source}"]')).not_to_contain_text("2025-01-02")
        expect(entry).to_be_visible(timeout=5000)
        expect(entry).to_contain_text('2025-01-02')
        expect(entry).to_contain_text('101' if source=='ga4' else '10 /')
        expect(entry).to_contain_text({'en':'Imported data','ru':'Данные из файла','uk':'Дані з файлу'}[locale])
        assert check.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert f"service_report_id={repeated['report_id']}" in entry.get_attribute('href')
        entry.click()
        expect(check.locator('#service-content')).to_contain_text('2025-01-02')
        check.close()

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
 session_write_close();echo json_encode([$p,$id,session_id()]).PHP_EOL;flush();
 while(($line=fgets(STDIN))!==false){
  if(trim($line)==='refund'){
   require_once 'src/Finance/WalletRefund.php';
   $first=$db->prepare('SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? ORDER BY operation_id LIMIT 1');
   $first->execute([$u,$p]);
   \\AIVisiory\\Finance\\WalletRefund::credit($db,$u,(int)$first->fetchColumn(),125,bin2hex(random_bytes(16)));
  }
  if(trim($line)==='cap')$db->prepare('UPDATE wallet_accounts SET monthly_limit_cents=130 WHERE user_id=?')->execute([$u]);
  if(trim($line)==='clear')$db->prepare('UPDATE wallet_accounts SET monthly_limit_cents=NULL WHERE user_id=?')->execute([$u]);
  $q=$db->prepare("SELECT available_cents,reserved_cents,(SELECT count(*) FROM billable_operations WHERE wallet_id=w.id) FROM wallet_accounts w WHERE user_id=?");
  $q->execute([$u]);echo json_encode(array_map('intval',$q->fetch(PDO::FETCH_NUM))).PHP_EOL;flush();
 }
}finally{
 foreach(['offline_job_billing_links','offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table)$db->prepare("DELETE FROM $table WHERE user_id=? AND project_id=?")->execute([$u,$p]);
 $q=$db->prepare("SELECT id FROM wallet_accounts WHERE user_id=?");$q->execute([$u]);$wid=$q->fetchColumn();
 if($wid){
  foreach(['wallet_ledger','wallet_topups','billable_operations'] as $table)$db->prepare("DELETE FROM $table WHERE wallet_id=?")->execute([$wid]);
  $db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wid]);
 }
 foreach(['service_alerts','service_monitor_rules','service_runs','page_keywords','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
 $f->cleanup();
}"""
with tempfile.TemporaryDirectory() as tmp,socket.socket() as sock:
    sock.bind(('127.0.0.1',0));address='127.0.0.1:'+str(sock.getsockname()[1]);sock.close()
    base='http://'+address
    args=[php,'-d','display_errors=stderr','-d','session.save_path='+tmp]
    mock='--wallet-rehearsal' in sys.argv or os.getenv('AIVISIORY_ENABLE_MOCK_WORKFLOW')=='YES'
    if mock:
        if os.getenv('AIVISIORY_ENV')!='test' or not os.getenv('AIVISIORY_DSN','').startswith('mysql:host=127.0.0.1;'):
            raise SystemExit('Loopback test database required')
        os.environ.update(AIVISIORY_ENABLE_MOCK_WORKFLOW='YES',AIVISIORY_MOCK_QUOTE_TTL='600',
                          AIVISIORY_RATE_SECRET=secrets.token_hex(32))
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
                    tab.goto(f'{base}/aivisiory/dashboard?lang={locale}')
                    assert tab.locator('.client-rail a').count()>=8
                    tab.goto(f'{base}/aivisiory/dashboard?project_id={project}&lang={locale}&queue=pending')
                    help_title={'ru':'Что это и для чего','uk':'Що це і для чого','en':'What it is and why it matters'}[locale]
                    guide=tab.locator('.cr-lead .av-help-note')
                    expect(guide.locator('summary')).to_have_text(help_title)
                    assert guide.evaluate('n=>n.open')
                    guide.locator('summary').press('Enter')
                    assert not guide.evaluate('n=>n.open')
                    guide.locator('summary').press('Space')
                    assert guide.evaluate('n=>n.open')
                    assert tab.locator('#project-overview .av-pending').count()==2
                    assert tab.locator('#project-sources .av-source').count()==4
                    if '--google-import' in sys.argv:
                        tab.locator('#project-sources a[href$="#standard-google-export"]').click()
                        expect(tab.locator('#standard-google-export form')).to_be_visible()
                        assert not tab.is_checked('#standard-google-export [name=save_search]')
                        assert tab.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                    assert tab.evaluate('document.documentElement.scrollWidth<=innerWidth')
                    res=tab.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&url_id={page}&lang={locale}')
                    assert tab.locator('#url-list .av-pending').count()==2
                    if '--google-import' in sys.argv:
                        standard_export(tab,ctx)
                        from linking_pages_browser import linking_pages
                        linking_pages(tab,ctx,project,locale)
                        google_import(tab,ctx,project,page,locale,errors)
                        assert not errors,errors
                        print('PASS GSC and GA4 CSV',locale,flush=True)
                        continue
                    assert res.status==200,res.status
                    tab.locator('#advanced-copy').evaluate('(n)=>n.open=true')
                    if '--page-switch' in sys.argv:
                        from page_keywords_browser import page_keywords
                        page_keywords(tab,ctx,project,page,locale,errors)
                        picker=tab.locator('#workspace-page-picker')
                        other=picker.locator('option').evaluate_all('(rows)=>rows.find(r=>r.textContent.includes("variant=2")).value')
                        def open_service():
                            tab.locator('#service-form').evaluate("(el)=>{for(let d=el.closest('details');d;d=d.parentElement?.closest('details'))d.open=true}")
                            tab.select_option('#service-select','page_seo')
                        def check_languages():
                            links=tab.locator('.locale-switch a[lang]')
                            assert links.count()==3
                            assert links.evaluate_all('''links=>links.every(a=>{
                                const url=new URL(location.href);
                                url.searchParams.set("lang",a.lang);
                                return a.href===url.href;
                            })''')
                        def save_for(target):
                            with tab.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/api/local-reports')) as req:
                                tab.click('#service-run')
                            response=req.value
                            assert response.ok,response.status
                            saved=response.json()['saved']
                            assert str(saved['url_id'])==str(target)
                            expect(tab.locator('#service-repeat')).to_be_visible()
                            check_languages()
                        open_service()
                        first='<html><head><title>Tea</title></head><body><main>Tea</main></body></html>'
                        tab.fill('#service-html',first)
                        save_for(page)
                        tab.goto(tab.locator('#service-permalink').evaluate('(el)=>el.href'))
                        tab.click('#service-repeat')
                        assert len(requests)==1
                        tab.fill('#service-html',first)
                        tab.locator('#service-data').evaluate("(el)=>{el.value='{}';el.dispatchEvent(new Event('input',{bubbles:true}))}")
                        picker.select_option(other)
                        assert tab.input_value('#service-html')=='','HTML leaked'
                        assert tab.input_value('#service-data')=='','JSON leaked'
                        assert not tab.locator('#service-repeat').count()
                        for link in ['permalink','pdf','csv']:
                            expect(tab.locator('#service-'+link)).to_be_hidden()
                        assert 'service_report_id=' not in tab.url
                        check_languages()
                        second=first.replace('Tea','Coffee')
                        tab.fill('#service-html',second)
                        save_for(other)
                        picker.select_option(str(page))
                        assert tab.input_value('#service-html')==first and tab.input_value('#service-data')=='{}'
                        picker.select_option(other)
                        assert tab.input_value('#service-html')==second
                        tab.reload()
                        expect(tab.locator('#selected-url-id')).to_have_value(other)
                        assert not errors and len(requests)==2,(errors,requests)
                        # Deliver a real saved result only after the user moves away.
                        open_service()
                        tab.fill('#service-html',second)
                        def switch_before_reply(route):
                            if route.request.method!='POST':
                                route.continue_()
                                return
                            result=route.fetch()
                            assert result.ok and str(result.json()['saved']['url_id'])==other
                            picker.select_option(str(page))
                            tab.fill('#service-html',first)
                            route.fulfill(response=result)
                        tab.route('**/api/local-reports',switch_before_reply)
                        tab.click('#service-run')
                        expect(tab.locator('#service-background-status')).not_to_be_empty()
                        expect(tab.locator('#service-run')).to_be_enabled()
                        assert tab.input_value('#service-html')==first
                        assert not tab.locator('#service-repeat').count()
                        assert 'service_report_id=' not in tab.url and len(requests)==3
                        assert not errors,errors
                        print('PASS page switch',locale,flush=True)
                        continue
                    if '--source-journey' in sys.argv:
                        tab.locator('#page-factor-index').evaluate('(d)=>d.open=true')
                        expect(tab.locator('#factor-matches')).to_have_attribute('data-total','349')
                        tab.locator('#factor-lookup').fill('A01')
                        expect(tab.locator('#factor-matches')).to_have_attribute('data-total','1')
                        expect(tab.locator('#factor-index-rows li')).to_contain_text({'ru':'Коды ответа HTTP','uk':'Коди відповіді HTTP','en':'HTTP status codes'}[locale])
                        tab.locator('#page-factor-index').evaluate('(d)=>d.open=false')
                        panel=tab.locator('#client-launch')
                        html='<html><head><title>Tea</title></head><body><main><p>Tea is a drink.</p><button>Tea</button><img src="/image.jpg"></main></body></html>'
                        if locale=='ru':
                            tab.set_input_files('#client-html-copy',dict(name='text.html',mimeType='text/html',buffer=html.encode()))
                            expect(tab.locator('#analysis-html')).to_have_value(html)
                            panel.locator('button').first.click()
                        else:
                            calls=[]
                            def capture(route):
                                calls.append(route.request.url)
                                assert 'batch_copy=1' in route.request.post_data
                                report={'url':'https://large.example/page','source':'LIVE_HTML',
                                        'data_provenance':{'page_html':'CAPTURE_BOUND_HTML','http_observed_at':'2026-12-01T12:00:00Z'},
                                        'canonical_factor_report':{'factors':{'B03':{'status':'NEEDS_REVIEW','evidence':{'h1_count':0}}}}}
                                route.fulfill(json={'status':'SAVED_CHECK','check_id':5,'report':report,'batch_html':html})
                            tab.route('**/page-check',capture)
                            tab.locator('#check-with-batch').click()
                        tab.locator('#client-follow-up').wait_for(timeout=60000)
                        assert requests==[201]*12,(requests,errors)
                        assert tab.evaluate("document.documentElement.scrollWidth<=innerWidth+1"),locale
                        tab.locator('#client-follow-up').locator('..').locator('input').fill('Tea')
                        tab.locator('#client-follow-up').click()
                        count=17 if locale=='ru' else 18
                        panel.locator("ol a[href*=service_report_id]").nth(count-1).wait_for(timeout=60000)
                        assert requests==[201]*count,requests
                        shortcuts=tab.locator('#current-results a[href*=service_report_id]')
                        expect(shortcuts).to_have_count(count)
                        assert shortcuts.evaluate_all('(a)=>a.map(x=>x.href)')==panel.locator('#client-result-list ol a').evaluate_all('(a)=>a.map(x=>x.href)')
                        tab.locator('#current-results a[href="#batch-issue-1"]').evaluate('(a)=>a.click()')
                        expect(tab.locator('#batch-issue-1')).to_have_attribute('open','')
                        expect(panel.locator('#client-keyword-groups')).to_contain_text('TITLE · Tea')
                        if locale!='ru':
                            rerun=tab.locator('#check-with-batch')
                            counts=panel.locator('#client-result-list li').evaluate_all('(rows)=>rows.map(r=>Number(r.dataset.findings))')
                            assert len(counts)==count and counts==sorted(counts,reverse=True) and counts[0]>0
                            seo=panel.locator('#client-result-list li[data-service=page_seo] a')
                            old=seo.get_attribute('href')
                            html=html.replace('Tea is a drink.', 'Updated page.').replace('<main>','<main><h1>Tea</h1><button></button><input type="search">')
                            rerun.click()
                            expect(tab.locator('#analysis-html')).to_have_value(html)
                            tab.locator('#client-follow-up').wait_for(timeout=60000)
                            assert len(calls)==2 and requests==[201]*30,(calls,requests)
                            assert seo.get_attribute('href')!=old
                            expect(panel.locator('#client-brief')).to_contain_text('Fixed in HTML' if locale=='en' else 'Виправлено в HTML')
                            expect(tab.locator('#client-follow-up').locator('..')).to_contain_text(
                                'Compare this HTML with saved page report' if locale=='en' else 'Порівняти поточний HTML зі звітом сторінки')
                            with tab.expect_response(lambda r:r.url.endswith('/api/local-reports') and r.request.method=='POST'
                                    and r.request.post_data_json.get('service')=='fix_verification',timeout=60000) as verification:
                                tab.locator('#client-follow-up').click()
                            assert verification.value.status==201
                            assert 'service_report_id='+str(verification.value.request.post_data_json['data']['report_id']) in old
                            panel.locator('ol a[href*=service_report_id]').nth(17).wait_for(timeout=60000)
                            assert requests==[201]*36,requests
                            changes=panel.locator('#client-verification')
                            expect(changes.locator('a[href*=service_report_id]')).to_have_count(2)
                            assert changes.locator('a[href*=service_report_id]').first.get_attribute('href')==old
                            expect(changes).to_contain_text(re.compile(r'(Resolved|Виправлено) · [1-9]'))
                            changes.locator('summary').first.click()
                            groups=changes.locator('[data-delta-count]')
                            counts=groups.evaluate_all('(nodes)=>nodes.map(el=>Number(el.dataset.deltaCount))')
                            assert len(counts)>=2 and counts==sorted(counts,reverse=True),counts
                            expect(changes.locator('[data-delta=resolved_issues]')).to_contain_text('H1')
                            expect(changes.locator('[data-delta=new_issues] a')).to_have_count(1)
                            expect(changes.locator('[data-delta=first_issues] a')).to_have_count(1)
                            assert not re.search(r'\b[A-Z]+_[A-Z_]+\b',changes.inner_text())
                            jump=changes.locator('[data-delta=persistent_issues] a[href^="#batch-issue-"]').first
                            target=tab.locator(jump.get_attribute('href',timeout=2500))
                            jump.click()
                            expect(target).to_have_attribute('open','')
                            expect(target.locator('summary')).to_be_focused()
                            assert tab.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
                            # Reopen the saved report without relying on the launching tab or another run.
                            history_tab=ctx.new_page()
                            history_tab.on('pageerror',lambda e:errors.append(str(e)[:140]))
                            saved_url=changes.locator('a[href*=service_report_id]').last.get_attribute('href')
                            response=history_tab.goto(base+saved_url)
                            assert response.status==200
                            saved_summary=history_tab.locator('#saved-verification')
                            expect(saved_summary).to_be_visible()
                            expect(saved_summary.locator('.verification-source')).to_have_attribute('href',old)
                            assert saved_summary.locator('li').all_text_contents()==changes.locator('li').all_text_contents()
                            assert saved_summary.locator('[data-delta-count]').evaluate_all('(nodes)=>nodes.map(el=>Number(el.dataset.deltaCount))')==counts
                            expect(saved_summary.locator('[data-delta=resolved_issues] a')).to_have_count(0)
                            for key in ('new_issues','persistent_issues','first_issues'):
                                task_link=saved_summary.locator('[data-delta='+key+'] a').first
                                task=history_tab.locator(task_link.get_attribute('href',timeout=3000))
                                task_link.click()
                                expect(task).to_have_attribute('open','')
                                expect(task.locator('summary')).to_be_focused()
                                expect(task.locator('summary')).to_contain_text(task_link.inner_text())
                            history_tab.reload()
                            expect(task).to_have_attribute('open','')
                            assert history_tab.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
                            history_tab.close()
                            print('PASS',locale,'saved verification groups, recommendation links and reload',flush=True)
                            tab.fill('#analysis-html','<p>Private draft</p>')
                            rerun.click()
                            expect(tab.locator('#analysis-html')).to_have_value('<p>Private draft</p>')
                            assert len(calls)==2 and len(requests)==36
                            print('PASS',locale,'fresh batch and draft protection',flush=True)
                        assert not errors,errors
                        print('PASS',locale,width,'12 modes + plan, phrases, query, history, report',flush=True)
                        ctx.close()
                        continue
                    html='<html><body><main><h1>Tea</h1><p>Tea is a drink made by infusing leaves in hot water.</p></main></body></html>'
                    tab.fill('#analysis-html',html)
                    panel=tab.locator('#client-launch')
                    caption={'ru':'Выбрать файл','uk':'Вибрати файл','en':'Choose file'}[locale]
                    assert panel.locator('.client-file-picker > span').all_text_contents()==[caption]*4
                    if width>=1024:
                        assert tab.locator('#check-page').bounding_box()['width']>=tab.locator('#project-pages').bounding_box()['width']*.99
                    panel.locator('button').first.click()
                    tab.locator('#client-launch progress[value="100"]').wait_for(timeout=60000)
                    assert requests==[201]*12,requests
                    assert '12/12' in panel.locator('#client-run-status').inner_text()
                    assert panel.locator('#client-result-list ol li').count()==12
                    if locale=='ru':assert 'Видимость в ИИ (GEO)' in panel.locator('#client-result-list').inner_text()
                    assert panel.locator('#client-brief').count()==1
                    def paid(count):
                        def post(path,body):
                            return tab.evaluate('''async ([path,body])=>{
                             const c=JSON.parse(document.querySelector('#workspace-config').textContent);
                             const r=await fetch('/aivisiory/api/'+path,{method:'POST',headers:{'Content-Type':'application/json'},
                              body:JSON.stringify({csrf:c.csrf,project_id:c.project,...body})});
                             return [r.status,await r.json()];
                            }''',[path,body])
                        with tab.expect_response(lambda r:r.url.endswith('/api/job-billing'),timeout=50000) as response:
                            panel.locator('#batch-quote').click()
                        offer=response.value.json()
                        assert offer.get('mock') and offer['quote']['client_price_cents']==count*125,offer.get('error')
                        ids=list(offer['items'])
                        assert len(ids)==count
                        if count==35:
                            expected={row['id'] for row in json.loads(pathlib.Path('config/services.json').read_text())}
                            assert {item['service_id'] for item in offer['items'].values()}==expected
                        base_pdf=f'{base}/aivisiory/api/offline-jobs?format=charged_pdf&project_id={project}&job_id='
                        assert ctx.request.get(base_pdf+ids[0]).status==409
                        req=dict(action='batch_confirm',job_ids=ids,url_id=page,consent=True,confirmation_token=offer['confirmation_token'])
                        def attempt(**changes):
                            return post('job-billing',{**req,**changes})[0]
                        assert attempt(consent=False)==422
                        assert attempt(job_ids=ids[::-1])==409
                        assert attempt(job_ids=ids[:-1])==409
                        assert attempt(job_ids=[ids[0]]*2)==422
                        assert attempt(url_id=page+1)==409
                        assert attempt()==409
                        assert post('offline-jobs',{'action':'fund_mock_wallet'})[1]['credited_cents']==5000
                        def balance(action):
                            db.stdin.write(action+'\n');db.stdin.flush()
                            return json.loads(db.stdout.readline())
                        assert balance('cap')==[5000,0,0]
                        assert post('job-billing',req)==[409,{'error':'MONTHLY_LIMIT_EXCEEDED'}]
                        assert balance('clear')==[5000,0,0]
                        with tab.expect_response(lambda r:r.url.endswith('/api/job-billing')) as answer:
                            panel.locator('#batch-confirm').click()
                        receipt=answer.value.json()
                        assert receipt.get('total_cents')==count*125,receipt.get('error')
                        assert all(r['state']=='RESERVED' and not r['replayed'] for r in receipt['reservations'].values())
                        area=panel.locator('section[data-completed]')
                        area.wait_for(timeout=115000)
                        assert area.get_attribute('data-completed')==str(count),area.inner_text()[:80]
                        links=area.locator('a[data-receipt]').evaluate_all('(a)=>a.map(link=>link.href)')
                        assert len(links)==count
                        for href in links:
                            r=ctx.request.get(href)
                            assert r.status==200 and r.headers.get('content-type')=='application/pdf',(r.status,offer['items'][ids[links.index(href)]]['service_id'])
                            assert 'DEMO-' in r.headers['content-disposition'] and 'no-store' in r.headers['cache-control']
                            body=subprocess.check_output(['pdftotext','-','-'],input=r.body()).decode()
                            assert 'DEMO' in body and 'USD 1.25' in body and 'Billing is inactive' not in body
                            r.dispose()
                        assert ctx.request.get(links[0].replace('project_id='+str(project),'project_id=999999999')).status==403
                        print('PASS charged PDFs',count,flush=True)
                        code,replay=post('job-billing',req)
                        assert code==200 and all(r['replayed'] and r['charged_cents']==125 for r in replay['reservations'].values())
                        assert balance('check')==[5000-count*125,0,count]
                        assert balance('refund')==[5000-(count-1)*125,0,count]
                        assert ctx.request.get(links[0]).status==409
                        print('PASS wallet',count,'jobs, consent, binding, reservations, worker settlement and replay',flush=True)
                    if mock and locale=='ru':
                        paid(12)
                    elif not mock:
                        assert not panel.locator('#batch-quote').count()
                    for text in ['CSV','Excel XML']:
                        with tab.expect_download() as download:panel.get_by_text(text,exact=True).click()
                        assert 'large.example/page' in download.value.path().read_text()
                    assert panel.locator('pre').filter(has_text='<title>Tea</title>').count()==1
                    review=panel.locator('details:has(> label > textarea[maxlength="8192"])')
                    review.evaluate("(n) => {for(;n;n=n.parentElement)if(n.tagName==='DETAILS')n.open=true}")
                    field=review.locator('textarea')
                    field.fill(json.dumps({'title':'Tea','description':'a'*90}))
                    assert review.locator('output').text_content()=='Tea\n'+'a'*90
                    field.fill(json.dumps({'title':'<b>Tea</b>','description':'a'*90}))
                    assert 'Tea' not in review.locator('output').text_content()
                    field.fill('')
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
                    if locale=='uk':
                        # Derive six reports from two daily exports inside the paid rehearsal.
                        for key in ('gsc_queries','ctr_opportunities','ranking_opportunities','conversion_opportunities','decline_detection','growth_opportunities'):
                            del data[key]
                        payload['derive_from_google']=True
                        ga['start'],ga['end']='2026-10-01','2026-10-02'
                        for n,row in enumerate(ga['rows']):row['date']=[ga['start'],ga['end']][n]
                        source=data['gsc']
                        source.update(start=ga['start'],end=ga['end'],rows=[
                            dict(source['rows'][0],date=day,clicks=1,impressions=50) for day in (ga['start'],ga['end'])])
                    tab.fill('#client-bundle',json.dumps(dict(payload,project_id=0)))
                    assert panel.locator('button').first.is_disabled()
                    lab={'requestedUrl':pack['url'],'finalUrl':pack['url'],'fetchTime':'2025-01-01T00:00:00Z',
                         'lighthouseVersion':'13.0','categories':{'performance':{'score':0.56}},'private':'DO_NOT_RETAIN'}
                    tab.fill('#client-bundle','')
                    tab.locator('#client-lighthouse').set_input_files({'name':'audit.json','mimeType':'application/json','buffer':json.dumps(lab).encode()})
                    expect(tab.locator('#client-bundle')).to_have_value(re.compile('lighthouse_performance'))
                    imported=tab.input_value('#client-bundle')
                    assert 'DO_NOT_RETAIN' not in imported
                    observations={'page_url':pack['url']+'?other=1','link_responses':[
                        {'url':'https://large.example/test','status':200,'observed_at':lab['fetchTime']}]}
                    panel.locator('#client-link-responses').set_input_files(
                        {'name':'links.json','mimeType':'application/json','buffer':json.dumps(observations).encode()})
                    expect(panel.locator('[role=status]').filter(has_text='200').filter(has_text='URL')).to_have_count(1)
                    assert tab.input_value('#client-bundle')==imported
                    if locale=='uk':data['pagespeed']=json.loads(imported)['inputs']['pagespeed']
                    tab.fill('#client-bundle',json.dumps(payload))
                    assert '35/35' in panel.inner_text(),panel.inner_text()[:480]
                    assert panel.locator('button').first.is_enabled(),panel.inner_text()[:500]
                    panel.locator('button').first.click()
                    tab.locator('#client-launch progress[value="100"]').wait_for(timeout=90000)
                    assert requests[12:]==[201]*39,(requests[12:],panel.locator('ol').inner_text()[:1500])
                    assert panel.locator('ol li a').count()==39,panel.locator('ol').inner_text()[:1500]
                    if mock and locale=='uk':
                        paid(35)
                    assert ('GA4 · '+{'ru':'Органический поиск','uk':'Органічний пошук','en':'Organic search'}[locale]) in panel.inner_text()
                    projection=panel.locator('details').filter(has=tab.locator('summary').filter(has_text='GSC · 2026-10-01')).last
                    projection.locator('summary').click()
                    projection.locator('input').fill('5')
                    projection.locator('button').click()
                    assert projection.locator('[role=status]').inner_text().endswith('· 3')
                    summary=panel.locator('#client-brief > ul')
                    title_change={'ru':'Отсутствует title · Исправлено в HTML',
                                  'uk':'Відсутній title · Виправлено в HTML',
                                  'en':'Missing title · Fixed in HTML'}[locale]
                    expect(summary).to_contain_text(title_change)
                    assert 'MISSING_TITLE' not in summary.inner_text()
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
