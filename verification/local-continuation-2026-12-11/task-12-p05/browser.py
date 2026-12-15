import json
import os
import re
from pathlib import Path
import subprocess
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

directory = Path(os.environ['AIV_TASK12_DIR'])
command = ['docker', 'exec', '-i']
for key in ('AIVISIORY_DSN', 'AIVISIORY_DB_USER', 'AIVISIORY_DB_PASSWORD', 'AIVISIORY_DISPOSABLE_DB'):
    command.extend(['-e', key])
command.extend(['aivisiory-dec15-task12-php', 'php'])
fixture = subprocess.Popen(command + [str(directory / 'fixture.php')], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
try:
    env = json.loads(fixture.stdout.readline())
    base = env['base']
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox', '--disable-background-networking', '--no-proxy-server'])
        for lang, cancelled, completed in (
        ('en', 'Job cancelled', 'Analysis completed'),
        ('ru', 'Задание отменено', 'Анализ завершён'),
        ('ua', 'Завдання скасовано', 'Аналіз завершено')):
            context = browser.new_context()
            context.add_cookies([dict(name='PHPSESSID', value=env['sid'], url=base)])
            context.route('**/*', lambda route: route.continue_() if urlsplit(route.request.url).netloc == urlsplit(base).netloc else route.abort())
            page = context.new_page()
            workspace = f"{base}/aivisiory/analysis-workspace?project_id={env['project']}&lang={lang}"
            assert page.goto(workspace).status == 200
            page.locator('#service-workbench > details').evaluate('(element) => element.open = true')
            page.select_option('#service-select', 'decline_detection')
            page.select_option('#service-input-branch', '1')
            page.fill('#service-content-page_url', 'https://large.example/article')
            page.select_option('#service-content-metric', 'clicks')
            page.fill('#service-content-timezone', 'UTC')
            page.check('#service-content-complete')
            page.fill('#service-field-history', 'invalid input')
            page.click('#service-run')
            expect(page.locator('#service-message')).to_have_attribute('role', 'alert')
            expect(page.locator('#service-run')).to_be_enabled()
            ids = []
            for end in (50, 40):
                page.fill('#service-field-history', json.dumps([{'date':'2026-01-01','value':100}, {'date':'2026-01-02','value':end}]))
                with page.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as saved:
                    page.click('#service-run')
                response = saved.value
                assert response.status == 201, response.text()
                report_id = response.json()['report_id']
                ids.append(report_id)
                button = page.locator('#billing-prepare')
                button.evaluate('e => {let p=e.parentElement; while(p){if(p.tagName==="DETAILS")p.open=true;p=p.parentElement;}}')
                with page.expect_response(lambda r: r.request.method == 'POST' and '/api/offline-jobs' in r.url) as prepared:
                    button.click()
                assert prepared.value.status == 200, prepared.value.text()
                job = prepared.value.json()['job']
                assert job['status'] == 'VALIDATED' and job['job_id'] == f'report-{report_id}'
                if end == 50:
                    with page.expect_response(lambda r: r.request.method == 'POST' and '/api/offline-jobs' in r.url) as reply:
                        page.click('#billing-cancel')
                    assert reply.value.status == 200 and reply.value.json()['job']['status'] == 'REJECTED'
                    expect(page.locator('#offline-job-result h3')).to_have_text(cancelled)
                else:
                    worker = r'''
                    require 'src/Db.php';require 'src/Services/JobSupervisor.php';
                    $d=AIVisiory\Infrastructure\Db::connect();
                    $q=$d->prepare('SELECT user_id FROM offline_analysis_jobs WHERE project_id=? AND job_id=?');
                    $q->execute([(int)$argv[1],$argv[2]]);
                    $run=AIVisiory\Services\JobSupervisor::run($d,(int)$q->fetchColumn(),(int)$argv[1],$argv[2],8);
                    echo json_encode($run,JSON_THROW_ON_ERROR);
                    '''
                    result = subprocess.run(command + ['-r', worker, str(env['project']), job['job_id']], capture_output=True, text=True, check=True)
                    assert json.loads(result.stdout)['status'] == 'SUCCEEDED', result.stdout
                    expect(page.locator('#offline-job-result h3')).to_have_text(completed, timeout=12000)
                    details = json.loads(page.locator('#offline-job-result details pre').text_content())
                    assert details['input_provenance']['origin'] == 'USER_SUPPLIED_DATA'
                    assert details['metrics'] == {'points_checked': 2, 'alerts': 1}
                    assert details['detail']['alerts'][0]['change_percent'] == -60
                    assert details['billing']['charged_cents'] == 0
            assert len(set(ids)) == 2
            for report_id in ids:
                assert page.goto(workspace+f'&service_report_id={report_id}').status == 200
                expect(page.locator('#service-pdf')).to_have_attribute('href', re.compile(r'format=pdf'))
            print(json.dumps({'locale':lang,'invalid_input_recovery':'PASS','prepare_cancel':'PASS','new_analysis_worker_result':'PASS','history_reload':'PASS'}), flush=True)
            context.close()
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20) == 0
