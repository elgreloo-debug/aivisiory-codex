"""Open a report after paging or filtering. The baseline must be independent of the visible slice."""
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
history = base + '/aivisiory/project-seo-comparison'
seed = r"""
 $urls=['https://large.example/wheels/', 'https://large.example/accessories/',
    'https://large.example/accessories/rare?sku=_%25&price=1'];
 foreach($urls as $i=>$url){
   $f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
      ->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);
   $targets[$i]=(int)$f->db->lastInsertId();
 }
 $q=$f->db->prepare("INSERT INTO project_comparison_reports
    (tenant_id,project_id,user_id,target_url_id,base_report_id,comparison_mode,request_key,input_sha256,source,report_json)
    VALUES(?,?,?,?,1,'links',?,?,'USER_SUPPLIED_PROJECT_PAGE_LINKS',?)");
 for($i=1;$i<=43;$i++){
   $slot=match($i){1,43=>0,4=>2,default=>1};
   $report=['url'=>$urls[$slot],'source'=>'LIVE_HTML','canonical_factor_report'=>['factors'=>[
      'A19'=>['status'=>'OBSERVED','evidence'=>['selected_sample_incoming_links'=>$i]]]]];
   $q->execute([$f->tenant,$f->projects[0],$f->user,$targets[$slot],bin2hex(random_bytes(16)),random_bytes(32),
       json_encode($report,JSON_THROW_ON_ERROR)]);
   $ids[]=(int)$f->db->lastInsertId();
 }
"""
setup = fixture.replace('// CLI_FIXTURE_SETUP', seed).replace('$sid,$csrf,$f->projects[0]', '$sid,$ids,$f->projects[0]')
setup = setup.replace("foreach(['service_import_sessions','service_runs']",
                      "foreach(['project_comparison_reports','project_urls','service_import_sessions','service_runs']")


def check_grid(lang, width):
    p.set_viewport_size(dict(width=width, height=900))
    path = f'{history}?lang={lang}&project_id={project}&report_id={ids[-1]}'
    assert p.goto(path).status == 200
    grid = p.locator('[data-ready="1"][data-grid="comparison_"]')
    rows = grid.locator('tbody tr')
    more = grid.locator('button[data-grid-more]')
    search = grid.locator('input[type=search]')
    delta = p.locator('.comparison-delta')
    expect(delta).to_contain_text('43')
    expect(delta).to_contain_text('1 → 43')
    expect(rows).to_have_count(20)
    assert len(grid.locator('[data-grid-sort]').all()) == 4
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth'), p.evaluate(
        '''() => [...document.querySelectorAll('body *')].filter(x=>x.getBoundingClientRect().right>innerWidth+1)
              .map(x=>[x.tagName,x.className,x.id,x.getBoundingClientRect().right]).slice(0,8)''')
    output = os.getenv('AIV_GRID_SCREENSHOTS')
    if output and lang in ('ru', 'uk'):
        folder = Path(output)
        folder.mkdir(mode=0o700, parents=True, exist_ok=True)
        grid.evaluate("e=>window.scrollTo({top:e.getBoundingClientRect().top+scrollY-130,behavior:'instant'})")
        p.mouse.move(1, 1)
        p.screenshot(path=str(folder / f'{lang}-comparisons.png'), animations='disabled')

    def act(callback, term=''):
        with p.expect_response(lambda r: r.url.startswith(history+'?') and 'comparison_fragment=1' in r.url) as event:
            callback()
        res = event.value
        assert res.status == 200 and 'no-store' in res.headers['cache-control']
        query = parse_qs(urlsplit(res.url).query)
        assert query.get('comparison_q', ['']) == [term] and query['project_id'] == [str(project)]
        assert res.text().count('data-row-id=') <= 20
        expect(grid).not_to_have_attribute('aria-busy', 'true')
        expect(delta).to_contain_text('43')
        return query

    def order():
        return rows.evaluate_all('rows=>rows.map(r=>Number(r.dataset.rowId))')

    for n in (40, 43):
        act(more.click)
        expect(rows).to_have_count(n)
        assert order() == ids[::-1][:n]
    expect(more).to_have_count(0)
    for rev in (False, True):
        query = act(grid.locator('a[data-grid-sort=id]').click)
        assert query['comparison_dir'] == ['desc' if rev else 'asc']
        assert order() == (ids[::-1] if rev else ids)[:20]
    act(lambda: search.fill('rare?sku=_%25'), 'rare?sku=_%25')
    expect(rows).to_have_count(1)
    assert order() == [ids[3]]
    rows.locator('a').last.click()
    p.wait_for_url('**#comparison-result')
    expect(grid.locator('[aria-current=true]')).to_have_count(1)
    expect(search).to_have_value('rare?sku=_%25')
    expect(delta).to_have_count(0)
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth'), p.evaluate(
        '''() => [...document.querySelectorAll('body *')].filter(x=>x.getBoundingClientRect().right>innerWidth+1)
              .map(x=>[x.tagName,x.className,x.id,x.getBoundingClientRect().right]).slice(0,8)''')
    # Previously saved reports remain accessible when there are no eligible pages.
    # A lost session must still clear the report without the selection form installed.
    expect(p.locator('#project-comparison-form')).to_have_count(0)
    expect(p.locator('#comparison-result')).to_be_visible()
    denied = lambda url: url.startswith(history+'?') and 'comparison_fragment=1' in url
    p.route(denied, lambda r: r.fulfill(status=401,body=''), times=1)
    with p.expect_response(lambda r: denied(r.url) and r.status == 401):
        search.fill('wheels')
    expect(p.locator('#comparison-access')).to_be_focused()
    expect(p.locator('#comparison-access')).to_contain_text({
        'ru':'Сеанс завершён','uk':'Сеанс завершено','en':'Your session has expired'
    }[lang])
    expect(p.locator('main form, #comparison-result, [data-grid]')).to_have_count(0)
    print('PASS expired history',lang,width,flush=True)
    print('PASS comparison history',lang,width,'20+20+3, filter, persisted link, independent baseline',flush=True)


with subprocess.Popen([os.environ['PHP_BIN'], '-r', setup], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, ids, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = browser.new_page()
            p.set_default_timeout(7000)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            errors = []
            p.on('pageerror', lambda e: errors.append(str(e)))
            for code, size in [('ru', 1440), ('uk', 390), ('en', 320)]:
                check_grid(code, size)
            assert not errors
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
