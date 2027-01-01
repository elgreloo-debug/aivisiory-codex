"""Confirmed stop request via the local cabinet, disposable jobs only."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.environ.get('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Test environment required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
setup = r"""
 require_once 'src/Services/OfflineJobQueue.php';
 require_once 'src/Services/OfflineJobStop.php';
 $p=$f->projects[0];
 foreach(['en','ru','ua'] as $lang){
  $id='stop-'.$lang;
  $record=AIVisiory\Services\OfflineJobLifecycle::create($id,'keyword_research');
  AIVisiory\Services\MySqlOfflineJobRepository::create($f->db,$f->user,$p,$record);
  AIVisiory\Services\OfflineJobQueue::enqueue($f->db,$f->user,$p,$id,['synthetic'=>true]);
  AIVisiory\Services\OfflineJobQueue::claim($f->db,$f->user,$p,$id);
  AIVisiory\Services\OfflineJobStop::arm($f->db,$f->user,$p,$id);
 }
"""
cleanup = r"""
 foreach(['offline_analysis_job_inputs','offline_analysis_jobs'] as $table)
  $f->db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$f->projects[0]]);
"""
assert fixture.count('// CLI_FIXTURE_SETUP') == 1 and fixture.count('$f->cleanup();') == 1
script = fixture.replace('// CLI_FIXTURE_SETUP', setup).replace(' $f->cleanup();', cleanup+' $f->cleanup();')
with subprocess.Popen([os.environ['PHP_BIN'], '-r', script], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    sid, _, project = json.loads(proc.stdout.readline())
    with sync_playwright() as pw:
        b = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        p = b.new_context().new_page()
        p.set_default_timeout(5000)
        p.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base+'/') else r.abort())
        p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
        posts = []
        p.on('request', lambda r: posts.append(r.post_data_json['job_id'])
             if r.method == 'POST' and r.url.endswith('/api/offline-jobs') else None)
        for lang, label, pending in [('en','Request stop','Stop requested.'),
                                      ('ru','Запросить остановку','Запрос принят.'),
                                      ('ua','Запросити зупинку','Запит прийнято.')]:
            assert p.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}').ok
            p.eval_on_selector('#offline-job-form', 'f=>{for(let d=f.closest("details");d;d=d.parentElement.closest("details"))d.open=true}')
            p.fill('#offline-job-id','stop-'+lang)
            p.click('#offline-job-form button')
            stop = p.get_by_role('button', name=label, exact=True)
            count = len(posts)
            p.once('dialog', lambda d: d.dismiss())
            stop.click()
            assert len(posts) == count
            p.once('dialog', lambda d: d.accept())
            with p.expect_response(lambda r: r.request.method=='POST' and r.url.endswith('/api/offline-jobs')) as response:
                stop.click()
            assert response.value.status == 202 and posts[count:] == ['stop-'+lang]
            p.locator('#offline-job-result').get_by_text(pending).wait_for()
            assert stop.count() == 0
            print(lang, 'PASS')
        b.close()
    proc.stdin.close()
    assert proc.wait(timeout=30) == 0
