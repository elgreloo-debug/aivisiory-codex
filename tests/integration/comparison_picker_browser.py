"""Exercise target and page selection across MySQL windows and a live change in eligibility."""
import json
import os
import subprocess
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable test database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
path = base + '/aivisiory/project-seo-comparison'
seed = r"""
 require_once 'src/Seo/CanonicalFactorCatalog.php';
 require_once 'src/Seo/FactorCoverageSummary.php';
 require_once 'src/Seo/PageReportPresenter.php';
 $db=$f->db;
 $add=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
 $check=$db->prepare('INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,http_status,issues,passed,report_json) VALUES(?,?,?,?,?,0,1,?)');
 $snap=$db->prepare('INSERT INTO seo_page_link_snapshots(tenant_id,project_id,url_id,links_json,captured_at,check_id) VALUES(?,?,?,?,?,?)');
 $project=$f->projects[0];
 $home='https://large.example/';
 $ids=$checks=[];
 $db->beginTransaction();
 for($i=0;$i<205;$i++){
   $url=$home.($i?sprintf('catalogue/filters-%03d/',$i):'');
   $add->execute([$f->tenant,$project,$url,hash('sha256',$url,true)]);
   $id=$ids[]=(int)$db->lastInsertId();
   $report=['source'=>'LIVE_HTML','url'=>$url,'http_status'=>200,'issues'=>0,'passed'=>1,'checks'=>[]];
   if(!$i){
    $catalog=AIVisiory\Seo\CanonicalFactorCatalog::report(AIVisiory\Seo\CanonicalFactorCatalog::load('config/factors.json'),['factors'=>[]]);
    $report['canonical_factor_report']=$catalog;
    $report['factor_coverage_summary']=AIVisiory\Seo\FactorCoverageSummary::build($catalog);
    $report['actionable_summary']=AIVisiory\Seo\PageReportPresenter::build($report);
   }
   $check->execute([$f->tenant,$project,$id,$f->user,200,json_encode($report,JSON_THROW_ON_ERROR)]);
   $checks[]=(int)$db->lastInsertId();
   $snap->execute([$f->tenant,$project,$id,json_encode($i?[$home]:[]),gmdate('Y-m-d H:i:s'),$checks[$i]]);
 }
 $invalidate=static function(int $index)use($check,$ids,$f,$project):void{
   $check->execute([$f->tenant,$project,$ids[$index],$f->user,404,json_encode(['source'=>'HTTP_STATUS_ONLY','http_status'=>404])]);
 };
 $renew=static function()use($check,$ids,$f,$project,$home,$db):void{
   $url=$home.'catalogue/filters-001/';
   $check->execute([$f->tenant,$project,$ids[1],$f->user,200,json_encode(['source'=>'LIVE_HTML','url'=>$url,'http_status'=>200,'issues'=>0,'passed'=>1,'checks'=>[]])]);
   $latest=(int)$db->lastInsertId();
   $db->prepare('UPDATE seo_page_link_snapshots SET check_id=?,captured_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND url_id=?')
      ->execute([$latest,$f->tenant,$project,$ids[1]]);
 };
 $invalidate(204);
 $db->commit();
"""
setup = fixture.replace('// CLI_FIXTURE_SETUP', seed).replace('$sid,$csrf,$f->projects[0]', '$sid,$ids,$checks,$project')
setup = setup.replace("foreach(['service_import_sessions','large_datasets','service_runs']",
                      "foreach(['project_comparison_reports','seo_page_link_snapshots','seo_page_checks','project_urls']")
setup = setup.replace("foreach(['service_import_sessions','service_runs']",
                      "foreach(['project_comparison_reports','seo_page_link_snapshots','seo_page_checks','project_urls']")
setup = setup.replace('while(fgets(STDIN)!==false)', 'while(($command=fgets(STDIN))!==false)')
setup = setup.replace('  $counts=[];', '''  if(trim($command)==="invalidate")$invalidate(203);
  if(trim($command)==="renew")$renew();
  if(trim($command)==="lose-target")$invalidate(0);
  if(in_array(trim($command),["revoke","restore"],true)){
   $db->prepare("UPDATE project_memberships SET revoked_at=IF(?=1,UTC_TIMESTAMP(),NULL) WHERE tenant_id=? AND project_id=? AND user_id=?")
      ->execute([(int)(trim($command)==="revoke"),$f->tenant,$project,$f->user]);
  }
  $counts=[];''')


def visit(lang, width):
    p.set_viewport_size(dict(width=width, height=860))
    location = f'{path}?project_id={project}&lang={lang}'
    response = p.goto(location)
    assert response.status == 200
    grid = p.locator('[data-grid="pick_"][data-ready="1"]')
    result = grid.locator('[data-grid-result]')
    rows = grid.locator('tbody tr')
    search = grid.locator('input[type="search"]')
    target = p.locator('#comparison-target')
    pages = p.locator('#comparison-ids')
    issue = p.locator('#comparison-issue')
    more = grid.locator('button[data-grid-more]')
    expect(rows).to_have_count(20)
    expect(result).to_have_attribute('data-total', '204')
    expect(target).to_have_value(rows.first.get_attribute('data-row-id'))
    assert 'filters-204' not in grid.inner_text()
    expect(rows.first.locator('[data-pick-page]')).to_be_disabled()
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth')
    output = os.getenv('AIV_GRID_SCREENSHOTS')
    if output and lang in ('ru','uk'):
        folder = Path(output)
        folder.mkdir(mode=0o700, parents=True, exist_ok=True)
        grid.evaluate("e=>window.scrollTo({top:e.getBoundingClientRect().top+scrollY-150,behavior:'instant'})")
        p.mouse.move(1, 1)
        p.screenshot(path=str(folder / f'{lang}-picker.png'), animations='disabled')

    def refresh(callback):
        with p.expect_response(lambda r: r.url.startswith(path+'?') and 'pick_fragment=1' in r.url) as observed:
            callback()
        answer = observed.value
        assert answer.status == 200 and 'no-store' in answer.headers['cache-control']
        assert answer.text().count('data-row-id=') <= 20 and 'name="csrf"' not in answer.text()
        expect(grid).not_to_have_attribute('aria-busy', 'true')

    # Reach the oldest page even when there are more than 200 newer URLs.
    refresh(grid.locator('[data-grid-sort=url]').click)
    expect(rows.first).to_have_attribute('data-row-id', str(ids[0]))
    rows.first.locator('[data-pick-target]').check()
    expect(target).to_have_value(str(ids[0]))
    expect(p.locator('#comparison-check-id')).to_have_value(str(checks[0]))
    rows.nth(1).locator('[data-pick-page]').check()
    # Interrupt one GET. A failed search must not clear either selection.
    remove = p.locator(f'[data-pick-remove="{ids[1]}"]')
    expect(remove).to_be_visible()
    def picker_request(url):
        return url.startswith(path+'?') and 'pick_fragment=1' in url
    p.route(picker_request, lambda r: r.fulfill(status=503, body=''), times=1)
    with p.expect_response(lambda r: picker_request(r.url) and r.status==503):
        search.fill('filters-203')
    expect(grid).not_to_have_attribute('aria-busy','true')
    expect(grid.locator('.aiv-grid-feedback')).to_have_text(grid.get_attribute('data-failed'))
    expect(target).to_have_value(str(ids[0]))
    expect(pages).to_have_value(f'[{ids[1]}]')
    expect(remove).to_be_visible()
    # Move from the retry to the existing removal button before the reply arrives.
    def before_reply(route):
        assert route.request.method == 'GET'
        assert not {'csrf','comparison_ids','check_id'}.intersection(parse_qs(urlsplit(route.request.url).query))
        remove.focus()
        route.continue_()
    p.route(picker_request, before_reply, times=1)
    refresh(lambda: search.press('Enter'))
    assert remove.evaluate("el=>document.activeElement===el"),(engine,lang,'lost selection focus')
    expect(pages).to_have_value(f'[{ids[1]}]')
    print('PASS retry',engine,lang,width,'503, selection, focus',flush=True)
    expect(rows).to_have_count(1)
    # Enter must remove only the focused URL, even when that row is filtered out.
    p.keyboard.press('Enter')
    expect(pages).to_have_value('[]')
    expect(search).to_be_focused()
    expect(p.locator('#project-comparison-form button[type=submit]')).to_be_disabled()
    refresh(lambda: search.fill(''))
    rows.nth(1).locator('[data-pick-page]').check()
    refresh(lambda: search.fill('filters-203'))
    expect(rows).to_have_count(1)
    rows.first.locator('[data-pick-page]').check()
    assert set(json.loads(pages.input_value())) == {ids[1],ids[203]}
    refresh(lambda: search.fill(''))
    expect(rows.nth(1).locator('[data-pick-page]')).to_be_checked()
    refresh(more.click)
    expect(rows).to_have_count(40)
    expect(target).to_have_value(str(ids[0]))
    if lang=='ru':
        for i in range(2,25):
            rows.nth(i).locator('[data-pick-page]').check()
        extra = rows.nth(25).locator('[data-pick-page]')
        extra.click()
        expect(extra).not_to_be_checked()
        expect(issue).to_contain_text('25')
        assert len(json.loads(pages.input_value()))==25
        rows.nth(20).locator('[data-pick-page]').uncheck()
        extra.check()
        assert len(json.loads(pages.input_value()))==25 and ids[25] in json.loads(pages.input_value())
        expect(issue).to_have_text('')
        assert p.locator('#project-comparison-form').evaluate('f=>f.checkValidity()')
    # A successful recheck while the picker is open must not silently substitute
    # newer link evidence for a selected secondary page.
    previous = pages.input_value()
    proc.stdin.write('renew\n')
    proc.stdin.flush()
    count_before = json.loads(proc.stdout.readline())[0]
    with p.expect_navigation():
        p.locator('#project-comparison-form button[type=submit]').click()
    proc.stdin.write('count\n')
    proc.stdin.flush()
    assert json.loads(proc.stdout.readline())[0] == count_before, (engine,lang,'stale comparison persisted')
    expect(target).to_have_value(str(ids[0]))
    expect(pages).to_have_value(previous)
    expect(p.locator('#comparison-review')).to_be_visible()
    notice = p.locator('#comparison-review')
    expect(notice).to_contain_text({'ru':'Сравнение не сохранено','uk':'Порівняння не збережено','en':'comparison was not saved'}[lang])
    expect(notice).to_contain_text('filters-001')
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    again = p.request.get(p.url.split('#')[0])
    assert again.status == 422 and 'id="comparison-review"' not in again.text()
    again.dispose()
    print('PASS recheck',engine,lang,width,flush=True)
    if lang=='en':
        proc.stdin.write('invalidate\n')
        proc.stdin.flush()
        json.loads(proc.stdout.readline())
    with p.expect_navigation(), p.expect_response(lambda r:r.url==path and r.request.method=='POST') as submit:
        p.locator('#project-comparison-form button[type=submit]').click()
    assert submit.value.status==303
    query = parse_qs(urlsplit(submit.value.headers['location']).query)
    if lang=='en':
        assert query.get('error')==['1'] and 'report_id' not in query
        expect(notice).to_contain_text('Unavailable pages removed · 1')
        expect(target).to_have_value(str(ids[0]))
        expect(pages).to_have_value(f'[{ids[1]}]')
    else:
        assert int(query['report_id'][0])>0
        expect(p.locator('#comparison-result')).to_be_visible()
    if lang == 'en':
        proc.stdin.write('lose-target\n')
        proc.stdin.flush()
        json.loads(proc.stdout.readline())
        with p.expect_navigation():
            p.locator('#project-comparison-form button[type=submit]').click()
        expect(notice).to_contain_text('Choose a new target page.')
        expect(target).to_have_value('')
        expect(pages).to_have_value(f'[{ids[1]}]')
        expect(p.locator('#project-comparison-form button[type=submit]')).to_be_disabled()
        rows.nth(2).locator('[data-pick-target]').check()
        expect(target).to_have_value(rows.nth(2).get_attribute('data-row-id'))
        expect(pages).to_have_value(f'[{ids[1]}]')
        print('PASS lost target',engine,lang,width,flush=True)
    def check_denial(status):
        alert = p.locator('#comparison-access')
        expect(alert).to_be_focused()
        expect(alert).to_contain_text('Сеанс завершён' if status == 401 else {
            'ru':'Доступ к проекту закрыт','uk':'Доступ до проєкту закрито','en':'Access to this project has ended'
        }[lang])
        expect(p.locator('main form, main input, [data-grid], #comparison-result, #comparison-review')).to_have_count(0)
        expect(p.locator('main a')).to_have_attribute('href', '/aivisiory/dashboard?lang='+lang)
        assert 'large.example' not in p.locator('main').inner_text()

    # Revoke membership in the isolated database while the report is still open.
    history = p.locator('[data-grid="comparison_"]')
    expect(history.locator('tbody tr').first).to_be_visible()
    rows.nth(3).locator('[data-pick-page]').check()
    proc.stdin.write('revoke\n')
    proc.stdin.flush()
    json.loads(proc.stdout.readline())
    try:
        prefix = 'pick' if lang == 'uk' else 'comparison'
        with p.expect_response(lambda r: r.url.startswith(path+'?') and prefix+'_fragment=1' in r.url) as access:
            (grid if prefix=='pick' else history).locator('input[type=search]').fill('filters')
        assert access.value.status == 403, (engine,lang,'revoked membership',access.value.status)
        expect(p.locator('[data-grid] tbody tr, #comparison-result, #comparison-review')).to_have_count(0)
        check_denial(403)
        print('PASS revoked',engine,lang,prefix,403,flush=True)
    finally:
        proc.stdin.write('restore\n')
        proc.stdin.flush()
        json.loads(proc.stdout.readline())
    # In contrast to transient 503s, a lost session or revoked access
    # must clear the target, snapshot and additional selections.
    assert p.goto(location).status == 200
    expect(rows).to_have_count(20)
    rows.nth(1).locator('[data-pick-page]').check()
    expect(p.locator('#comparison-pages button')).to_have_count(1)
    denied = 401 if lang == 'ru' else 403
    p.route(picker_request, lambda r: r.fulfill(status=denied, body=''), times=1)
    with p.expect_response(lambda r: picker_request(r.url) and r.status==denied):
        search.fill('filters-10')
    check_denial(denied)
    print('PASS removal and clearance',engine,lang,denied,flush=True)
    print('PASS comparison picker',lang,width,'204 URLs, target, stable selection, submit',flush=True)


with subprocess.Popen([os.environ['PHP_BIN'], '-r', setup], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, ids, checks, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            engine = os.getenv('UI_ENGINE', 'chromium')
            browser = getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            p = browser.new_page()
            p.set_default_timeout(7000)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            errors = []
            p.on('pageerror', lambda e: errors.append(str(e)))
            for code, size in [('ru',1440),('uk',390),('en',320)]:
                visit(code,size)
            assert not errors
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
