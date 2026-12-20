"""Synthetic loopback-only check of expanded large-report factors in a mobile viewport."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('isolated test required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
seed=r"""
 $scope=[$f->db,$f->tenant,$f->user,$f->projects[0]];
 $meta=['start'=>'2026-10-01','end'=>'2026-10-31'];
 $rows=[];
 for ($i=0;$i<31;$i++) $rows[]=['date'=>'2026-10-01','url'=>"https://large.example/$i",
    'query'=>sprintf('item %02d <b>text</b>',$i),'device'=>'mobile','country'=>$i===30?'all':'ukr',
    'clicks'=>2,'impressions'=>10,'position'=>5];
 $hash=hash('sha256',json_encode($rows));
 $id=AIVisiory\ServiceWorkbench\LargeDataset::create(...[...$scope,'gsc',$meta,$hash,bin2hex(random_bytes(16))])['id'];
 AIVisiory\ServiceWorkbench\LargeDataset::append(...[...$scope,$id,0,$rows]);
 AIVisiory\ServiceWorkbench\LargeDataset::finish(...[...$scope,$id,31,1,$hash]);
 $meta['currency']='KWD';
 $rows=[['date'=>'2026-10-01','url'=>'https://large.example/shop','channel'=>'Organic Search',
    'sessions'=>10,'conversions'=>2,'revenue_cents'=>-300]];
 $hash=hash('sha256',json_encode($rows));
 $id=AIVisiory\ServiceWorkbench\LargeDataset::create(...[...$scope,'ga4',$meta,$hash,bin2hex(random_bytes(16))])['id'];
 AIVisiory\ServiceWorkbench\LargeDataset::append(...[...$scope,$id,0,$rows]);
 AIVisiory\ServiceWorkbench\LargeDataset::finish(...[...$scope,$id,1,1,$hash]);
"""
# Write the test channel directly so the CLI can still reopen and destroy its session.
script=fixture.replace('try{','try{'+seed,1).replace(
    r'echo json_encode([$sid,$csrf,$f->projects[0]])."\n";',
    'fwrite(STDOUT,json_encode([$sid,$csrf,$f->projects[0]]).PHP_EOL);',1
)
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    sid,_,project=json.loads(proc.stdout.readline())
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        page=browser.new_page(viewport={'width':375,'height':812})
        page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
        errors=[]
        page.on('pageerror',lambda error: errors.append(str(error)))
        for lang in ['ru','ua','en']:
            response=page.goto(f'{base}/aivisiory/large-datasets?project_id={project}&lang={lang}')
            assert response.ok,response.status
            cfg=page.locator('#large-dataset-config').text_content()
            text=json.loads(cfg)['text']
            ids={item['service']:item['id'] for item in json.loads(cfg)['items']}
            page.select_option('#dataset-select',ids['gsc'])
            page.select_option('#dataset-action','factors')
            page.click('#dataset-load')
            records=page.locator('#result-content table').last.locator('tbody tr')
            expect(records).to_have_count(8)
            expect(records.nth(2)).to_contain_text('20')
            expect(records.nth(7).locator('button')).to_have_count(0)
            expect(page.locator('#result-content button')).to_have_count(3)
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
            records.nth(4).locator('button').click()
            expect(records).to_have_count(25)
            expect(records.first).to_contain_text('item 00 <b>text</b>')
            expect(page.locator('#result-content b')).to_have_count(0)
            page.click('#dataset-next')
            expect(records).to_have_count(6)
            expect(records.first).to_contain_text('item 25')
            expect(page.locator('#dataset-next')).to_be_hidden()
            page.select_option('#dataset-dimension','device')
            expect(page.locator('#result-content table')).to_have_count(0)
            page.click('#dataset-load')
            expect(records).to_have_count(1)
            expect(records.first).to_contain_text('mobile')
            page.select_option('#dataset-select',ids['ga4'])
            page.select_option('#dataset-action','factors')
            page.click('#dataset-load')
            expect(records).to_have_count(5)
            expect(records.filter(has=page.get_by_role('cell',name=text['H25'],exact=True))).to_contain_text(text['tip_converted'])
            expect(records.filter(has=page.get_by_role('cell',name=text['H27'],exact=True))).to_contain_text('-30')
            expect(records.filter(has=page.get_by_role('cell',name=text['H31'],exact=True))).to_contain_text('-300')
            expect(records.filter(has=page.get_by_role('cell',name=text['O13'],exact=True))).to_contain_text(text['tip_O13'])
            expect(records.filter(has=page.get_by_role('cell',name=text['O11'],exact=True))).to_contain_text(text['missing_landing'])
            print('PASS',lang,'375px factors, missing country, safe text, paging and dimension change')
        assert not errors,errors
        browser.close()
    proc.stdin.close()
    proc.wait(timeout=10)
if proc.returncode: raise RuntimeError('fixture cleanup failed')
