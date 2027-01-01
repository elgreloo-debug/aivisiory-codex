"""Authenticated monitoring lists in the real analysis workspace. Only local, disposable data."""
import os
import json
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
setup = fixture.replace('// CLI_FIXTURE_SETUP', r"""
 require_once 'src/ServiceWorkbench/Store.php';
 $save=fn($data)=>\AIVisiory\ServiceWorkbench\Store::save($f->db,$f->tenant,$f->user,$f->projects[0],
     'monitoring',$data,bin2hex(random_bytes(16)));
 for($i=0;$i<43;$i++){
   // Build a two-day fixture within the normal 60 runs per ten minutes.
   if($i===22)$f->db->prepare("UPDATE service_runs SET created_at=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE tenant_id=?")->execute([$f->tenant]);
   $rules=[['id'=>'weekly_'.$i,'metric'=>'clicks','operator'=>'lt','threshold'=>$i+2]];
   $save(['rules'=>$rules,'observed_at'=>sprintf('2026-11-03T05:09:%02dZ',$i),'readings'=>['clicks'=>$i]]);
   $save(['rules'=>$rules,'schedule'=>['rule_key'=>'weekly_'.$i,'source_service'=>'gsc','interval_seconds'=>60+$i]]);
 }
""").replace("foreach(['service_import_sessions','service_runs']", "foreach(['service_alerts','service_monitor_rules','service_import_sessions','service_runs']")
with subprocess.Popen([os.environ['PHP_BIN'], '-r', setup], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, _, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = browser.new_page()
            p.set_default_timeout(7000)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            errors = []
            p.on('pageerror', lambda err: errors.append(str(err)))
            rules = p.locator('#monitor-rules li')
            alerts = p.locator('#monitor-alerts li')
            for lang, width, clicks, more in [('ru', 1440, 'Клики', 'Показать ещё'),
                                              ('uk', 390, 'Кліки', 'Показати ще'),
                                              ('en', 320, 'Clicks', 'Show more')]:
                p.set_viewport_size(dict(width=width, height=915))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path).ok
                expect(rules).to_have_count(0)
                p.locator('#monitor-panel > details').evaluate("""el=>{
                  for(let d=el;d;d=d.parentElement?.closest('details'))d.open=true;
                }""")
                expect(rules).to_have_count(20)
                expect(alerts).to_have_count(20)
                p.select_option('#monitor-form select[name=source_service]', 'ga4')
                expect(p.locator('#monitor-form select[name=metric]')).to_have_value('sessions')
                assert p.locator('#monitor-form select[name=metric] option').evaluate_all(
                    'items=>items.map(item=>item.value)') == ['sessions', 'conversions']
                p.select_option('#monitor-form select[name=source_service]', 'gsc')
                for kind, rows in [('rules', rules), ('alerts', alerts)]:
                    prefix = '#monitor-' + kind
                    button = p.locator(prefix + '-pages button')
                    expect(button).to_have_text(more)
                    expect(button.locator('svg')).to_have_count(1)
                    expect(rows.first).to_contain_text(clicks)
                    if os.getenv('AIV_GRID_SCREENSHOTS'):
                        rows.first.evaluate("el=>el.closest('.monitor-list').scrollIntoView()")
                        p.screenshot(path=Path(os.environ['AIV_GRID_SCREENSHOTS']) / f'{lang}-{kind}.png')
                    for total in [40, 43]:
                        with p.expect_response(lambda r: 'monitor_action='+kind in r.url and 'snapshot=' in r.url) as req:
                            button.click()
                        response = req.value
                        assert response.ok and len(response.json()['items']) == (20 if total == 40 else 3)
                        expect(rows).to_have_count(total)
                    expect(button).to_be_hidden()
                    assert len(set(rows.evaluate_all('items=>items.map(item=>item.dataset.id)'))) == 43
                    p.select_option(prefix + '-sort', 'threshold')
                    p.select_option(prefix + '-dir', 'asc')
                    expect(rows).to_have_count(20)
                    expect(rows.first).to_contain_text('weekly_0')
                    with p.expect_response(lambda r: 'monitor_action='+kind in r.url and 'q=weekly_40' in r.url) as req:
                        p.fill(prefix + '-q', 'weekly_40')
                    assert req.value.json()['total'] == 1
                    expect(rows).to_have_count(1)
                    expect(rows.first).to_contain_text('weekly_40')
                    p.fill(prefix + '-q', 'absent')
                    expect(rows).to_have_count(0)
                    expect(p.locator(prefix)).to_have_attribute('aria-busy', 'false')
                    p.fill(prefix + '-q', 'weekly_42')
                    expect(rows).to_have_count(1)
                    expect(rows.first).to_contain_text('weekly_42')
                    assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                expect(rules).to_have_count(1)
                for enabled in ['1', '0']:
                    rules.first.locator('button[data-toggle]').click()
                    expect(rules.first.locator('button[data-toggle]')).to_have_attribute('data-enabled', enabled)
                    expect(rules.first).to_contain_text('weekly_42')
                assert p.request.get(alerts.first.locator('a').evaluate('a=>a.href')).ok
                # Retry after a successful commit whose acknowledgement was lost.
                # The client must reuse the request key and only one rule should exist.
                if lang=='en':
                    seen=[]
                    def drop_first(route):
                        if route.request.method=='POST' and route.request.post_data_json.get('service')=='monitoring':
                            seen.append(route.request.post_data_json['request_key'])
                            if len(seen)==1:
                                sent=route.fetch()
                                assert sent.ok
                                return route.abort()
                        route.continue_()
                    p.route(base+'/aivisiory/api/local-reports',drop_first)
                    p.fill('#monitor-rules-q','retry_rule')
                    expect(rules).to_have_count(0)
                    p.fill('#monitor-form input[name=rule_key]', 'retry_rule')
                    p.fill('#monitor-form input[name=threshold]', '10')
                    p.click('#monitor-save')
                    expect(p.locator('#monitor-message')).to_contain_text('Unable')
                    p.click('#monitor-save')
                    expect(rules).to_have_count(1)
                    expect(rules.first).to_contain_text('retry_rule')
                    assert len(seen)==2 and seen[0]==seen[1]
                    print('PASS monitoring retry after saved request and lost response')
                assert not errors
                print(f'PASS monitoring lists {lang} {width}, 20+20+3, sort, search, toggle, source report')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
