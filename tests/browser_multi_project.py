"""Local browser, disposable MySQL and a single PHP session. No external navigation."""
import os
from urllib.parse import parse_qs, urlsplit
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
from playwright.sync_api import expect, sync_playwright

ROOT = Path.cwd()
if os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise SystemExit(77)
fixture = r"""
require 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
$f=new LargeDatasetFixture();
try {
    session_start(AIVisiory\Security\Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),'last_seen_at'=>time(),
        'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    session_write_close();
    $add=$f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
    foreach(["large.example","second.example"] as $i=>$host){
        $url="https://".$host."/same-path";
        $add->execute([$f->tenant,$f->projects[$i],$url,hash('sha256',$url,true)]);
        require_once 'src/Seo/PageReportPipeline.php';
        require_once 'src/Seo/PageCheckHistory.php';
        $report=AIVisiory\Seo\PageReportPipeline::analyze('<html lang="en"><head><title>Test example</title></head><body><h1>Demo</h1></body></html>',$url);
        $report['fixture_provenance']='DEMO';
        AIVisiory\Seo\PageCheckHistory::save($f->db,$f->tenant,$f->projects[$i],(int)$f->db->lastInsertId(),$f->user,$report);
    }
    echo session_id().PHP_EOL;
    fgets(STDIN);
} finally {
    $f->projects=$f->db->query('SELECT id FROM projects WHERE tenant_id='.(int)$f->tenant)->fetchAll(PDO::FETCH_COLUMN);
    $f->db->prepare('DELETE FROM seo_page_checks WHERE tenant_id=?')->execute([$f->tenant]);
    $f->db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
"""
with tempfile.TemporaryDirectory() as work:
    php = ['php','-d','session.save_path='+work]
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        host = '127.0.0.1:'+str(sock.getsockname()[1])
    base = 'http://'+host
    with subprocess.Popen(php+['-r',fixture],cwd=ROOT,stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as seed:
        try:
            cookie=seed.stdout.readline().strip()
            if not cookie:
                raise RuntimeError('session unavailable')
            server=subprocess.Popen(php+['-S',host,'-t','public','scripts/dev_router.php'],cwd=ROOT,stderr=subprocess.DEVNULL)
            try:
                with sync_playwright() as api:
                    browser=api.chromium.launch(executable_path=shutil.which('chromium') or shutil.which('google-chrome'))
                    page=browser.new_page(viewport={'width':375,'height':812})
                    page.set_default_timeout(4000)
                    page.context.add_cookies([{'name':'PHPSESSID','value':cookie,'url':base}])
                    page.route('**/*',lambda route:route.continue_() if route.request.url.startswith(base+'/') else route.abort())
                    for lang in ('en','ru','uk'):
                        home=base+'/aivisiory/dashboard?lang='+lang
                        page.goto(home)
                        switch=page.locator('#active-project')
                        if lang=='en':
                            page.locator('#hostname').fill('third.example')
                            page.locator('form[action$="/project-create"] button').click()
                            expect(switch.locator('option:checked')).to_have_text('third.example')
                            assert 'project_id='+switch.input_value() in page.url
                            expect(page.locator('a[href*="seo-preview?"]')).to_have_count(0)
                        previous=None
                        for host,other in [('large.example','second.example'),('second.example','large.example'),('large.example','second.example')]:
                            switch.select_option(label=host)
                            page.locator('.project-switcher button').click()
                            expect(switch.locator('option:checked')).to_have_text(host)
                            project=switch.input_value()
                            url='https://'+host+'/same-path'
                            expect(page.locator('body')).to_contain_text(url)
                            expect(page.locator('body')).not_to_contain_text('https://'+other+'/same-path')
                            page.locator('.workspace-nav a[href*="seo-reports"]').click()
                            reports=page.locator('[data-grid="archive_"] tbody tr')
                            expect(reports).to_have_count(1)
                            expect(reports.locator('td:first-child')).to_have_text(url)
                            report_link=reports.locator('a').first
                            expect(report_link).to_have_text({'en':'Open report','ru':'Открыть отчёт','uk':'Відкрити звіт'}[lang])
                            report_link.focus()
                            page.keyboard.press('Enter')
                            assert 'project_id='+project in page.url
                            expect(page.locator('#result')).to_contain_text(url)
                            expect(page.locator('#result')).to_be_focused()
                            expect(page.locator('#result .factor-evidence')).to_be_visible()
                            expect(page.locator('#project_id')).to_have_value(project)
                            saved=page.url
                            query=parse_qs(urlsplit(saved).query)
                            assert query['lang']==[lang] and query['project_id']==[project]
                            page.locator('main > nav a[href*="dashboard"]').first.click()
                            expect(switch).to_have_value(project)
                            page.locator('a[href*="seo-preview?"]').first.click()
                            expect(page.locator('#result')).to_contain_text(url)
                            if not previous:
                                page.locator('button.history').first.click()
                                page.locator('.history-open').first.click()
                                expect(page.locator('#result')).to_contain_text(url)
                            if previous:
                                mixed=saved.replace('project_id='+project+'&','project_id='+previous+'&')
                                page.goto(mixed)
                                expect(page.locator('#result .issue')).to_be_visible()
                                expect(page.locator('#result')).not_to_contain_text(url)
                            previous=project
                            page.goto(home)
                        print(lang,'PASS A -> B -> A')
                    browser.close()
            finally:
                server.terminate()
                server.wait(timeout=5)
        finally:
            seed.stdin.close()
            if seed.wait(timeout=10):
                raise RuntimeError('fixture failed')
