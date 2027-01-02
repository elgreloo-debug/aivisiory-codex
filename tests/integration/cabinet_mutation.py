"""Check inserts across MySQL page boundaries and ties, using disposable accounts only."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or os.getenv('AIVISIORY_ENV')!='test':
    raise RuntimeError('Disposable database required')
setup=r"""
 $db=$f->db;
 $insert=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash,created_at) VALUES(?,?,?,?,?)');
 $check=$db->prepare('INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,checked_at,http_status,issues,passed,report_json) VALUES(?,?,?,?,?,200,?,?,?)');
 $add=function(int $n,int $project=0)use($f,$insert,$check,$db){
   $url='https://'.($project?'second':'large').'.example/item/'.$n;
   $when='2026-12-01 12:00:00';
   $insert->execute([$f->tenant,$f->projects[$project],$url,hash('sha256',$url,true),$when]);
   $id=$db->lastInsertId();
   $issues=$n%3;
   $data=['source'=>'LIVE_HTML','url'=>$url,'checks'=>array_fill(0,10,[]),'passed'=>10-$issues,'issues'=>$issues];
   $check->execute([$f->tenant,$f->projects[$project],$id,$f->user,$when,$issues,10-$issues,json_encode($data)]);
 };
 for($n=1;$n<=113;$n++)$add($n);
 $add(114,1);
 $snapshot=$db->prepare('INSERT INTO google_serp_snapshots(request_hash,tenant_id,user_id,project_id,hostname,task_id,measured_at,report) VALUES(?,?,?,?,?,?,?,?)');
 for($i=1;$i<=48;$i++){
   $other=$i===48;
   $index=sprintf('%02d',$i);
   $task=bin2hex(random_bytes(16));
   $report=['keyword'=>$other?'other-only':'needle-'.$index,'position'=>$i===47?null:$i%10+1,'related'=>['spare parts '.$index,'<tag>']];
   $snapshot->execute([hash('sha256',$task,true),$f->tenant,$f->user,$f->projects[(int)$other],$other?'second.example':'large.example',$task,'2026-11-15 12:00:'.$index,json_encode($report)]);
 }
"""
commands=r"""
 while(($line=fgets(STDIN))!==false){
   [$append,$grid,$direction]=json_decode($line,true,8,JSON_THROW_ON_ERROR);
   if($append)$add(++$n);
   $order=$direction==='asc'?'ASC':'DESC';
   $query=$grid==='urls_'?"SELECT id FROM project_urls WHERE tenant_id=? AND project_id=? ORDER BY created_at $order,id DESC":
      "SELECT id FROM seo_page_checks WHERE tenant_id=? AND project_id=? ORDER BY issues $order,id DESC";
   $q=$db->prepare($query);
   $q->execute([$f->tenant,$f->projects[0]]);
   echo json_encode(array_map('strval',$q->fetchAll(PDO::FETCH_COLUMN))),"\n";
 }
"""
cleanup=r"""
 foreach(['seo_page_checks','project_urls'] as $table)
  $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
"""
script=fixture.replace('// CLI_FIXTURE_SETUP',setup)
script=script[:script.index(' while(fgets')]+commands+script[script.index('}finally{'):]
script=script.replace(' $f->cleanup();',cleanup+' $f->cleanup();')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']

def run(page,proc):
    sid,_,project=json.loads(proc.stdout.readline())
    page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
    page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
    errors=[]
    page.on('pageerror',lambda err:errors.append(str(err)))
    def check_headings(root):
        for control in root.locator('th a[data-grid-sort]').all():
            control.focus()
            expect(control).to_be_focused()
            control.scroll_into_view_if_needed()
            assert control.evaluate('''a=>{
              const th=a.closest('th'),sc=a.closest('.table-scroll');
              const h=th.getBoundingClientRect(),v=sc.getBoundingClientRect();
              return a.innerText.trim().length>0 && th.scrollWidth<=th.clientWidth+1 &&
                th.scrollHeight<=th.clientHeight+1 && h.width<=v.width+1 &&
                h.right>=v.left && h.left<=v.right && h.height>0;
            }'''),control.inner_text()
    for lang,width in [('ru',320),('ua',375),('en',320)]:
        page.set_viewport_size({'width':width,'height':780})
        assert page.goto(f'{base}/aivisiory/dashboard?project_id={project}&lang={lang}').ok
        chart=page.locator('svg[role=img][aria-label]').first
        expect(chart).to_be_visible()
        label=chart.get_attribute('aria-label')
        # Playwright omits long names from its YAML snapshot. Check the computed name separately.
        expect(chart).to_have_accessible_name(label)
        assert label.count('UTC')>=2
        panel=chart.locator('xpath=ancestor::section[1]')
        picker=panel.locator('select')
        stamps=picker.locator('option').all_text_contents()
        assert len(stamps)==label.count('UTC')
        assert [label.index(t) for t in stamps]==sorted(label.index(t) for t in stamps)
        picker.press('Home')
        expect(picker).to_have_value('0')
        assert stamps[0]+' — '+panel.locator('output').inner_text() in label
        section=chart.locator('xpath=ancestor::section[1]').aria_snapshot()
        assert 0<=section.find('heading')<section.find('img')
        for path,key,sort,size in [('seo-preview','urls_','date',20),('seo-reports','archive_','issues',50)]:
            root=page.locator('[data-grid="'+key+'"]')
            field=root.locator('input[type=search]')
            rows=root.locator('tbody tr')
            more=root.locator('button[data-grid-more]')
            def ids():
                return rows.evaluate_all('rs=>rs.map(r=>r.dataset.rowId)')
            for direction in ('asc','desc'):
                def db(append=False):
                    proc.stdin.write(json.dumps([append,key,direction])+'\n')
                    proc.stdin.flush()
                    return json.loads(proc.stdout.readline())
                url=f'{base}/aivisiory/{path}?lang={lang}&project_id={project}&{key}sort={sort}&{key}dir={direction}'
                assert page.goto(url).ok
                expect(root).to_have_attribute('data-ready','1')
                if direction=='asc':
                    check_headings(root)
                baseline=db()
                assert ids()==baseline[:size]
                def action(trigger):
                    with page.expect_response(lambda r:key+'fragment=1' in r.url) as res:
                        trigger()
                    query=parse_qs(urlsplit(res.value.url).query)
                    assert res.value.ok and query['project_id']==[str(project)]
                    assert res.value.text().count('data-row-id=')<=size
                    expect(root).not_to_have_attribute('aria-busy','true')
                action(lambda:more.press('Enter'))
                assert ids()==baseline[:2*size]
                updated=db(True)
                assert len(updated)==len(baseline)+1
                action(lambda:more.press('Enter'))
                expect(root.locator('[data-grid-result]')).to_have_attribute('data-total',str(len(updated)))
                assert ids()==updated[:size]
                for end in range(size,len(updated),size):
                    action(lambda:more.press('Enter'))
                    assert ids()==updated[:end+size]
                assert not more.count() and len(set(ids()))==len(updated)
                action(lambda:field.fill('second.example'))
                expect(rows).to_have_count(0)
                expect(root.locator('.aiv-grid-empty')).to_be_visible()
                action(lambda:field.fill(''))
                assert ids()==updated[:size]
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                assert not errors,errors
                print('PASS',engine,lang,path,direction,len(updated),'ties, insert, reset, project',flush=True)

        path=f'{base}/aivisiory/analysis-workspace?google=1&project_id={project}&lang={lang}'
        assert page.goto(path).ok
        root=page.locator('[data-grid="serp_"]')
        expect(root).to_have_attribute('data-ready','1')
        rows=root.locator('tbody tr')
        field=root.locator('input[type=search]')
        key='serp_'
        size=20
        expect(rows).to_have_count(20)
        check_headings(root)
        snapshot=root.locator('table').aria_snapshot()
        assert snapshot.count('columnheader')==4 and snapshot.index('columnheader')<snapshot.index('cell "needle-47"')
        assert 'needle-01' not in page.content()
        assert 'other-only' not in page.content()
        action(lambda:field.fill('needle-01'))
        expect(rows).to_have_count(1)
        expect(rows.first).to_contain_text('needle-01')
        action(lambda:field.fill('other-only'))
        expect(rows).to_have_count(0)
        action(lambda:field.fill(''))
        for col in ['position','keyword','related','date']:
            control=root.locator('[data-grid-sort="'+col+'"]')
            action(lambda:control.press('Enter'))
            expect(root.locator('th[aria-sort]')).to_have_attribute('aria-sort','ascending')
            if col=='position':
                for end in [40,47]:
                    action(lambda:root.locator('button[data-grid-more]').press('Enter'))
                    expect(rows).to_have_count(end)
                ranks=rows.locator('td:nth-child(2)').all_text_contents()
                assert ranks==[str(v) for v in sorted(i%10+1 for i in range(1,47))]+['—']
                assert len(set(ids()))==47
            action(lambda:control.press('Enter'))
            expect(root.locator('th[aria-sort]')).to_have_attribute('aria-sort','descending')
        assert page.request.get(path+'&serp_fragment=1&serp_sort=unknown').status==422
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert not errors,errors
        print('PASS',engine,lang,'saved search 47 rows, four sorts, private projects',flush=True)

with subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            run(browser.new_page(),proc)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=20)==0
