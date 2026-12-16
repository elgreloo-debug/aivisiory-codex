"""Local browser, disposable MySQL and a single PHP session. No external navigation."""
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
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
    $f->db->prepare("INSERT INTO login_events(tenant_id,user_id,method,event_type) VALUES(?,?,'password','login')")
        ->execute([$f->tenant,$f->user]);
    echo session_id().PHP_EOL;
    fgets(STDIN);
} finally {
    $f->db->prepare('DELETE FROM login_events WHERE tenant_id=?')->execute([$f->tenant]);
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
                    for lang,title,method in [('en','Sign-in history','Password'),('ru','История входов','Пароль'),('ua','Історія входів','Пароль')]:
                        page.goto(base+'/aivisiory/admin-logins?lang='+lang)
                        expect(page.get_by_role('table',name=title)).to_be_visible()
                        expect(page.get_by_role('cell',name=method)).to_be_visible()
                        page.get_by_role('navigation').get_by_role('link').last.focus()
                        page.keyboard.press('Tab')
                        expect(page.get_by_role('region',name=title)).to_be_focused()
                        page.goto(base+'/aivisiory/ai-demo?lang='+lang)
                        expect(page.locator('#language')).to_have_value('uk' if lang=='ua' else lang)
                        page.locator('#observation').fill('я'*751)
                        page.locator('#submit-demo').click()
                        expect(page.locator('#observation')).to_be_focused()
                        page.locator('#observation').fill('Example public page heading')
                        page.locator('#objective').fill('Keep my own text')
                        page.locator('#language').select_option('en')
                        expect(page.locator('#objective')).to_have_value('Keep my own text')
                        page.locator('#submit-demo').click()
                        expect(page.locator('#demo-summary')).to_contain_text('Prepared offline')
                        page.locator('#language').select_option('uk')
                        expect(page.locator('#demo-summary')).to_contain_text('Підготовлено локально')
                    browser.close()
            finally:
                server.terminate()
                server.wait(timeout=5)
        finally:
            seed.stdin.close()
            if seed.wait(timeout=10):
                raise RuntimeError('fixture failed')
print("PASS Chromium: login history, keyboard, offline demo EN/RU/UA")
