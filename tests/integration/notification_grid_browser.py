"""Client notification grid. Only a disposable MySQL fixture and loopback requests."""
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
path = base + '/aivisiory/dashboard/notifications'
seed = r"""
 $insert=$f->db->prepare('INSERT INTO user_notifications
    (tenant_id,user_id,event_key,event_type,resource_id,created_at,read_at) VALUES(?,?,?,?,?,?,?)');
 for($i=0;$i<123;$i++){
    $insert->execute([$f->tenant,$f->user,'notice:'.$i,$i<3?'support_reply':'report_ready',910000+$i,
        $i?'2026-06-01 00:00:00':'2026-01-01 00:00:00',$i%3===2?'2026-06-02 10:00:00':null]);
    if(!$i)$oldest=(int)$f->db->lastInsertId();
 }
 $insert->execute([$f->tenant,$f->other,'other:1','report_ready',870001,'2026-08-01 00:00:00',null]);
 $foreign=(int)$f->db->lastInsertId();
"""
control = r"""
  if(trim($command)==='insert'){
   $insert->execute([$f->tenant,$f->user,'late:1','report_ready',930001,'2026-07-01 00:00:00','2026-07-02 00:00:00']);
  }
  $verify=$f->db->prepare('SELECT read_at IS NULL FROM user_notifications WHERE tenant_id=? AND id=?');
  $answer=[];
  foreach([$oldest,$foreign] as $id){
    $verify->execute([$f->tenant,$id]);
    $answer[]=(int)$verify->fetchColumn();
  }
  echo json_encode($answer)."\n";
  continue;
"""
setup = fixture.replace('// CLI_FIXTURE_SETUP', seed)
setup = setup.replace('$sid,$csrf,$f->projects[0]', '$sid,$csrf,$oldest,$foreign')
setup = setup.replace('while(fgets(STDIN)!==false){', 'while(($command=fgets(STDIN))!==false){'+control)
setup = setup.replace("foreach(['service_import_sessions','service_runs']",
                      "foreach(['service_import_sessions','service_runs','user_notifications']")


def command(name):
    proc.stdin.write(name + '\n')
    proc.stdin.flush()
    return json.loads(proc.stdout.readline())


def refresh(trigger, expected):
    with page.expect_response(lambda r: 'notice_fragment=1' in r.url) as result:
        trigger()
    response = result.value
    assert response.status == 200 and 'no-store' in response.headers['cache-control']
    assert response.request.method == 'GET' and csrf not in response.url
    assert response.text().lstrip().startswith('<div data-grid-result="notice_"')
    assert response.text().count('data-row-id=') == expected
    expect(root).not_to_have_attribute('aria-busy', 'true')
    return parse_qs(urlsplit(response.url).query)


def open_inbox(query):
    response = page.goto(path + '?' + query)
    assert response.status == 200 and 'no-store' in response.headers['cache-control']
    assert response.headers['referrer-policy'] == 'no-referrer'
    expect(root).to_have_attribute('data-ready', '1')
    assert '870001' not in response.text()


def browse(lang, width, event, unread, read):
    page.set_viewport_size(dict(width=width, height=900))
    open_inbox('lang='+lang)
    assert page.locator('html').get_attribute('lang') == ('uk' if lang == 'ua' else lang)
    expect(rows).to_have_count(20)
    expect(counter).to_have_text('82')
    output = os.getenv('AIV_GRID_SCREENSHOTS')
    if output and lang in ('ru','uk','ua'):
        folder = Path(output)
        folder.mkdir(mode=0o700, parents=True, exist_ok=True)
        page.screenshot(path=str(folder / f'{lang}-notifications.png'), animations='disabled')
    expect(rows.first.locator('td').nth(1)).to_have_text('#910122')
    expect(rows.first.locator('a')).to_have_attribute('href', '/aivisiory/dashboard/pages/910122?lang=' +
                                                    ('uk' if lang == 'ua' else lang))
    expect(more.locator('span[aria-hidden=true]')).to_have_text('↓')
    for number in range(2, 8):
        params = refresh(more.click, 20 if number < 7 else 3)
        assert params['notice_page'] == [str(number)]
        expect(rows).to_have_count(min(20*number, 123))
    assert rows.evaluate_all('rr=>rr.map(r=>r.cells[1].textContent)') == [f'#{i}' for i in range(910122, 909999, -1)]
    expect(more).to_have_count(0)
    expect(rows.last.locator('a')).to_have_attribute('href', '/aivisiory/dashboard/support?ticket_id=910000&lang=' +
                                                   ('uk' if lang == 'ua' else lang))
    for key in ('event', 'number', 'state', 'date'):
        sort = root.locator('[data-grid-sort="'+key+'"]')
        for direction in ('asc', 'desc'):
            params = refresh(sort.click, 20)
            assert params['notice_sort'] == [key] and params['notice_dir'] == [direction]
            header = sort.locator('..')
            expect(header).to_have_attribute('aria-sort', 'ascending' if direction == 'asc' else 'descending')
            values = rows.evaluate_all('(rr,i)=>rr.map(r=>r.cells[i].textContent)', header.evaluate('el=>el.cellIndex'))
            assert values == sorted(values, reverse=direction == 'desc')
    for query, count in [(event, 3), ('2026-01-01', 1), ('#910000', 1), (read, 41), (unread, 82),
                         ('#870001', 0), ('%_', 0), ('<script>', 0), ('', 123)]:
        refresh(lambda: search.fill(query), min(20, count))
        expect(result).to_have_attribute('data-total', str(count))
        expect(rows).to_have_count(min(20, count))
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors, errors
    print('PASS notifications', lang, width, '123 events, four sorts, localized search, owner privacy', flush=True)


with subprocess.Popen([os.environ['PHP_BIN'], '-r', setup], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, csrf, oldest, foreign = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            page = browser.new_page()
            page.set_default_timeout(7000)
            page.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            errors = []
            page.on('pageerror', lambda e: errors.append(str(e)))
            request = page.request
            assert request.get(path+'?notice_fragment=1').status == 401
            page.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            root = page.locator('[data-grid="notice_"]')
            result = root.locator('[data-grid-result]')
            rows = root.locator('tbody tr')
            search = root.locator('input[type=search]')
            counter = page.locator('.notice-filter strong')
            more = root.locator('button[data-grid-more]')
            for bad in ('notice_q[]=x', 'notice_dir=sql', 'notice_sort=actions', 'notice_page=-1',
                        'notice_state=other', 'notice_snapshot=-1', 'notice_blocks=2', 'notice_fragment=2'):
                assert request.get(path+'?'+bad).status == 422, bad
            form = dict(action='read', lang='en', csrf=csrf, notification_id=str(oldest))
            assert request.post(path, form=dict(form, csrf='invalid'), max_redirects=0).status == 403
            assert request.post(path, form=dict(form, notification_id=str(foreign)), max_redirects=0).status == 303
            assert request.post(path+'?notice_fragment=1', form=form, max_redirects=0).status == 422
            assert request.get(path+'?action=read&notification_id='+str(oldest)).status == 200
            assert command('verify') == [1, 1]
            browse('ru', 1440, 'Ответ поддержки', 'Непрочитано', 'Прочитано')
            browse('ua', 390, 'Відповідь підтримки', 'Не прочитано', 'Прочитано')
            browse('en', 320, 'Support replied', 'Unread', 'Read')

            # A later arrival cannot shift page two in an already displayed inbox.
            assert command('insert') == [1, 1]
            refresh(more.click, 20)
            expect(rows).to_have_count(40)
            expect(rows.last.locator('td').nth(1)).to_have_text('#910083')
            open_inbox('lang=en')
            expect(rows.first.locator('td').nth(1)).to_have_text('#930001')
            page.locator('.notice-filter a').click()
            expect(result).to_have_attribute('data-total', '82')
            expect(rows.locator('button[type=submit]')).to_have_count(20)
            # A row delivered by AJAX must retain its own POST, filter and CSRF token.
            refresh(lambda: search.fill('#910000'), 1)
            refresh(root.locator('[data-grid-sort=number]').click, 1)
            expect(rows).to_have_count(1)
            action = rows.first.locator('form')
            assert action.locator('input[name=csrf]').input_value() == csrf
            with page.expect_response(lambda r: r.request.method == 'POST' and r.url.startswith(path)) as update:
                action.locator('button').click()
            assert update.value.status == 303 and csrf not in update.value.url
            expect(counter).to_have_text('81')
            expect(search).to_have_value('#910000')
            expect(result).to_have_attribute('data-sort', 'number')
            expect(result).to_have_attribute('data-dir', 'asc')
            expect(rows).to_have_count(0)
            assert parse_qs(urlsplit(page.url).query)['notice_state'] == ['unread']
            assert command('verify') == [0, 1]
            open_inbox('lang=en&notice_q=%23910000')
            expect(rows).to_have_count(1)
            expect(rows.first.locator('td').nth(3)).to_have_text('Read')
            expect(rows.locator('form')).to_have_count(0)
            assert not errors, errors
            print('PASS notification snapshot, CSRF, state and search persistence, old unread item', flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
