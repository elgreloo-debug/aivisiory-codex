"""Local Chromium download checks, with a disposable account and no provider calls."""
import csv
import io
import json
import os
import subprocess
import time
from playwright.sync_api import sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Isolated test required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
script=fixture.replace(r'echo json_encode([$sid,$csrf,$f->projects[0]])."\n";',
                       'fwrite(STDOUT,json_encode([$sid,$csrf,$f->projects[0]]).PHP_EOL);')
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','-r',script],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,csrf,p=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            page=browser.new_page(accept_downloads=True,viewport={'width':375,'height':812})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda route: route.continue_() if route.request.url.startswith((base+'/','blob:'+base+'/')) else route.abort())
            errors=[]
            page.on('pageerror',lambda error: errors.append(str(error)))
            page.on('console',lambda msg: print('browser error:',msg.text[:120],flush=True) if msg.type=='error' else None)
            # Avoid burst throttling when CI downloads the entire catalog in one session.
            last_download=0
            for lang in ['ru','ua','en']:
                response=page.goto(f'{base}/aivisiory/analysis-workspace?project_id={p}&lang={lang}')
                assert response.ok
                page.locator('#audit-content dl').first.wait_for()
                def audit_csv(mode):
                    with page.expect_download(timeout=12000) as event:
                        page.locator('#audit-csv').click()
                    download=event.value
                    assert download.suggested_filename==f'audit-{p}-{mode.lower()}.csv'
                    raw=download.path().read_text(encoding='utf-8-sig')
                    download.delete()
                    assert csrf not in raw and sid not in raw
                    rows=list(csv.reader(io.StringIO(raw),strict=True))
                    assert rows[0]==[mode,str(p),'large.example']
                    assert all(len(r)==3 for r in rows)
                    return rows
                demo=audit_csv('DEMO')
                assert ['Domain Authority','2025-11','24'] in demo
                assert ['Domain Authority','2026-11','30'] in demo
                assert any('P2 · LCP' in row[1] for row in demo)
                upload_panel=page.locator("details:has(> label > #audit-file)")
                if not upload_panel.evaluate("e => e.open"):
                    upload_panel.locator(":scope > summary").click()
                assert page.locator('#audit-file').is_visible()
                def upload(domain):
                    body=dict(project=str(p),domain=domain,demo=False,date='2026-10-01',days=7,
                              keyEvents='12.345678',sessions=8,convertedSessions=2,
                              market='Google "A", mobile',geo={'-test':[3,2,1]},tracked=100000,top3=1,top10=99999,cls=0.101,lcp=2.5001)
                    page.set_input_files('#audit-file',dict(name='test.json',mimeType='application/json',
                                        buffer=json.dumps(body).encode()))
                upload('wrong.example')
                page.locator('#audit-error').filter(has_text='JSON').wait_for()
                assert page.locator('#audit-csv').is_disabled()
                upload('large.example')
                page.locator('#audit-source').filter(has_text='2026-10-01').wait_for()
                imported=audit_csv('JSON')
                assert imported[1][1]=='2026-10-01'
                queries=next(row[1] for row in demo if row[0].startswith('SERP · '))
                decimal='.' if lang=='en' else ','
                ga4=[r[2] for r in imported if r[0]=='Google Search Console · GA4']
                assert ga4[-3:]==['12'+decimal+'345678','2','25%'],ga4
                assert ['SERP · Google "A", mobile',queries,'100'+('' if lang!='en' else ',')+'000'] in [[a,b,c.replace('\xa0','').replace('\u202f','')] for a,b,c in imported]
                assert any(r[1]=='CLS' and r[2]=='0'+decimal+'101' for r in imported)
                assert any('P2 · LCP 2'+decimal+'5001 →' in r[1] for r in imported)
                for metric in ['CLS','LCP']:
                    advice=[row for row in imported if row[1].startswith('P2 · '+metric+' ')]
                    assert len(advice)==5 and len({row[0] for row in advice})==5
                    assert 'large.example · Google "A", mobile · ' in advice[0][2]
                    assert advice[0][2].endswith('2026-10-01')
                assert not any(r[1].startswith(('P1 · HTTP','P2 · INP')) for r in imported)
                assert any(r[1]=='TOP 3' and r[2]=='<0'+decimal+'01%' for r in imported)
                assert any(r[1]=='TOP 10' and r[2]=='>99'+decimal+'99%' for r in imported)
                assert any(row[1]=="'-test" for row in imported)
                assert not any('P2 · LCP 3' in row[1] or '30/100' in row[2] for row in imported)
                page.locator('#audit-reset').click()
                assert audit_csv('DEMO')==demo
                print('PASS audit CSV, JSON isolation, domain refusal and reset',lang,flush=True)
                keyboard_tables=0
                for n in range(44,93):
                    response=page.goto(f'{base}/aivisiory/analysis-workspace?project_id={p}&lang={lang}&research={n}&market=1&depth=100&grid_blocks=5'+('&rival=1' if n==91 else ''))
                    assert response.ok,(n,response.status)
                    # Start at the actual export control, then navigate without a mouse.
                    page.locator('#download').press('Tab')
                    table=page.locator('#report-results [role="region"]')
                    state=table.evaluate("""region=>{
                        const headers=region.querySelectorAll('thead th');
                        return {
                            focused:region===document.activeElement,
                            named:!!region.getAttribute('aria-label')?.trim(),
                            outlined:getComputedStyle(region).outlineStyle!=='none',
                            headers:headers.length>0&&[...headers].every(th=>th.scope==='col'&&th.textContent.trim()),
                            aligned:[...region.querySelectorAll('tbody tr')].every(row=>row.cells.length===headers.length),
                            fits:document.documentElement.scrollWidth<=innerWidth,
                            scrolls:region.scrollWidth>region.clientWidth
                        };
                    }""")
                    scrolls=state.pop('scrolls')
                    assert all(state.values()),(lang,n,state)
                    if scrolls:
                        page.keyboard.press('ArrowRight')
                        page.wait_for_function("document.querySelector('#report-results .scroll').scrollLeft>0",timeout=3000)
                        page.keyboard.press('End')
                        assert table.evaluate('e=>Math.abs(e.scrollLeft+e.clientWidth-e.scrollWidth)<=1'),(lang,n,'last column')
                        page.keyboard.press('ArrowLeft')
                        assert table.evaluate('e=>e.scrollLeft+e.clientWidth<e.scrollWidth'),(lang,n,'go left')
                        page.keyboard.press('Home')
                        assert table.evaluate('e=>e.scrollLeft===0'),(lang,n,'first column')
                        keyboard_tables+=1
                    page.keyboard.press('Shift+Tab')
                    assert page.evaluate("document.activeElement.id==='download'"),(lang,n,'return focus')
                    if n>=81 and page.locator('#report-results tbody tr').count():
                        page.locator('a[href="#advice-row-1"]').click()
                        page.wait_for_function("document.activeElement.id==='advice-row-1'")
                        assert page.locator('#advice-row-1').count()==1
                    if n==85:
                        outline=page.locator('#report-results tbody tr').evaluate_all(
                            "rows=>rows.filter(r=>r.cells[0].textContent==='H2').map(r=>r.cells[1].textContent)")
                        assert len(outline)==2
                        feedback=page.locator('#feedback')
                        page.fill('#draft','##   '+outline[0].upper()+'\n## '+outline[0]+'\nBuy city bikes. Abuy city bike')
                        partial=feedback.inner_text()
                        assert '1/2' in partial and outline[1] in partial and 'buy city bike × 0' in partial,partial
                        page.fill('#draft','## '+outline[1]+'\n## '+outline[0]+'\nBUY   city bike, buy city bike.')
                        full=feedback.inner_text()
                        assert '2/2' in full and 'buy city bike × 2' in full and outline[1] not in full,full
                        page.fill('#draft','##   \n###')
                        assert feedback.inner_text().startswith('0 ') and 'H2 × 0' in feedback.inner_text()
                        page.fill('#draft','PRIVATE_DRAFT')
                        page.fill('#headline','PRIVATE_TITLE')
                    if n==90:
                        page.fill('#question','PRIVATE_QUESTION')
                        page.click('#ask')
                    change=page.locator('#report-filters [name=research]')
                    undo=page.locator('#undo-filters')
                    status=page.locator('#filter-status')
                    assert not undo.is_visible() and not status.inner_text()
                    change.select_option('45' if n==44 else '44')
                    assert undo.is_visible() and 'CSV' in status.inner_text()
                    assert page.locator('#download').get_attribute('aria-describedby')=='filter-status'
                    assert page.evaluate('document.documentElement.scrollWidth<=window.innerWidth')
                    undo.press('Enter')
                    assert change.input_value()==str(n) and change.evaluate('e=>document.activeElement===e')
                    assert not undo.is_visible() and status.inner_text() and 'CSV' not in status.inner_text()
                    if n==85:
                        assert page.locator('#draft').input_value()=='PRIVATE_DRAFT'
                    if n==90:
                        assert 'PRIVATE_QUESTION' in page.locator('#dialog').inner_text()
                    if n==44:
                        page.select_option('select[name=market]','0')
                        page.evaluate('''document.querySelector('#report-results td').textContent=' =1+2';''')
                    data=page.evaluate("""() => ({
                        help:document.querySelector('#report-about p').textContent,
                        advice:[...document.querySelectorAll('main > .remedy p')].map(p=>p.textContent),
                        rows:[...document.querySelectorAll('#report-results tr')].map(r=>[...r.cells].map(c=>c.textContent))
                    })""")
                    assert not errors,errors
                    time.sleep(max(0,1.1-(time.monotonic()-last_download)))
                    last_download=time.monotonic()
                    try:
                        with page.expect_download(timeout=12000) as event:
                            page.locator('#download').click()
                    except Exception:
                        print('CSV failure',lang,n,errors,flush=True)
                        raise
                    download=event.value
                    assert download.suggested_filename==f'demo-{n}.csv'
                    raw=download.path().read_text(encoding='utf-8-sig')
                    download.delete()
                    rows=list(csv.reader(io.StringIO(raw),strict=True))
                    assert rows[0][0]=='DEMO' and rows[0][2]=='2026-11-28'
                    assert rows[1][1:3]==[str(p),'large.example']
                    assert len({len(r) for r in rows})==1
                    assert 'PRIVATE_' not in raw and csrf not in raw and sid not in raw
                    assert any(r[1]==data['help'] for r in rows)
                    assert all(any(r[1]==a for r in rows) for a in data['advice'])
                    if n==44:
                        assert any(r[1]=='Portland' for r in rows)
                        assert not any(r[1]=='Seattle' for r in rows)
                    if n==47:
                        for line in data['rows'][1:]:
                            terms=line[3].split(', ')
                            assert line in rows and line[0]!='large.example'
                            assert len(set(terms))==len(terms)==int(line[1]) and 0<float(line[2])<=100
                    if n==50:
                        comparison={line[0]:line for line in data['rows'][1:]}
                        for line in comparison.values():
                            assert int(line[4])==int(line[1])-int(line[2])
                            assert line[:4]+[("'"+line[4]) if line[4].startswith('-') else line[4]] in rows
                    if n==51:
                        gaps={line[0] for line in data['rows'][1:]}
                        assert gaps=={q for q,row in comparison.items() if int(row[1])<=10<int(row[2])}
                    if n==81:
                        intents={line[0]:line[1:] for line in data['rows'][1:]}
                        assert intents['bike repair near me'][1]=='near me'
                        assert all(line in rows for line in data['rows'][1:])
                    if n==89:
                        [priority]=data['rows'][1:]
                        first=max(calendar,key=lambda item:int(item[4]))
                        assert priority[:5]==[first[2],'https://large.example'+first[3],first[5],first[6],first[4]]
                        assert priority in rows and priority[0] in gaps
                        assert intents[priority[0]][0] in priority[5] and '30' in priority[6]
                    if n==82:
                        for line in data['rows'][1:]:
                            assert line in rows and line[0].startswith('https://spokes.example/')
                            assert line[5:]==comparison[line[4]][1:3]
                            assert (line[3]=='✓')==(line[4] in gaps)
                    if n in (48,49,58,59):
                        traffic=data['rows'][1:]
                        assert traffic and all(item in rows for item in traffic)
                        assert '9/9' in raw and 'Portland' in raw and 'desktop' in raw
                        if n==48:
                            totals={row[0]:int(row[1]) for row in traffic}
                        elif n==49:
                            assert sum(int(row[2]) for row in traffic)==totals['spokes.example']
                        else:
                            for site,clicks,share,denominator,*extra in traffic:
                                assert totals[site]==int(clicks) and abs(float(share)-100*int(clicks)/int(denominator))<=0.00501
                                if n==58:
                                    assert int(extra[0])==int(denominator)-int(clicks)
                                else:
                                    assert int(denominator)==sum(totals.values())
                    if n==52:
                        ideas={row[0]:row for row in data['rows'][1:]}
                        assert len(ideas)==9 and {row[3] for row in ideas.values()}=={'city bike','bike helmet','bike repair'}
                        assert all(row in rows for row in ideas.values())
                    if n==54:
                        difficulty={row[0]:int(row[1]) for row in data['rows'][1:]}
                        assert difficulty.keys()==ideas.keys() and all(0<=kd<=100 for kd in difficulty.values())
                        assert 'DataForSEO Labs' in raw and all(row+[''] in rows for row in data['rows'][1:])
                    if n==55:
                        prices={row[0]:row[1] for row in data['rows'][1:]}
                        assert prices.keys()==ideas.keys() and 'CPC · United States · USD' in raw
                        assert all(row+[''] in rows for row in data['rows'][1:])
                    if n==60:
                        placements=data['rows'][1:]
                        assert len(placements)==6 and all(item in rows for item in placements)
                    if n==64:
                        flags=data['rows'][1:]
                        assert len(flags)==1
                        for source,anchor,rel,target,reason,action in flags:
                            assert [source,anchor,rel,target,reason,action] in rows
                            assert [source,target,rel,anchor,'200'] in placements
                            assert reason and 'rel=sponsored' in action
                    if n==65:
                        donors={row[0] for row in data['rows'][1:]}
                        assert donors.isdisjoint({row[0].split('/')[0] for row in placements})
                    if n==66:
                        for item in data['rows'][1:]:
                            assert item in rows and item[0] in donors
                            assert all(url.startswith('https://large.example/') for url in item[3].split(', '))
                    if n==67:
                        broken=data['rows'][1:]
                        assert len(broken)==1 and broken[0] in rows
                        source,target,status,action=broken[0]
                        assert status=='404' and action and any(item[:2]==[source,target] and item[4]==status for item in placements)
                    if n==72:
                        from decimal import Decimal
                        costs=Decimal(0)
                        for row in data['rows'][1:]:
                            term,clicks,price,cost,volume,rank=row
                            assert row in rows and price==prices[term] and volume==ideas[term][2]
                            assert int(rank)==int(comparison[term][2]) and Decimal(cost)==Decimal(price)*int(clicks)
                            costs+=Decimal(cost)
                        assert f'${costs:.2f}' in raw and '9/9' in raw
                    if n==53:
                        for line in data['rows'][1:]:
                            assert line in rows and line[2].startswith('Portland,') and line[3]=='2026-11'
                    if n==57:
                        history=data['rows'][1:]
                        assert len(history)==7 and history[0][4:]==['—']*3
                        for day,line in enumerate(history[1:],1):
                            expected=[f'{int(history[day-1][i])-int(line[i]):+d}' for i in (1,2,3)]
                            assert line[4:]==expected and line[:4]+["'"+delta for delta in expected] in rows
                    if n==86:
                        assert len(data['rows'])==4
                        for line in data['rows'][1:]:
                            assert line in rows and line[4]=='3/3' and line[5]=='—'
                    if n==87:
                        forecast=data['rows'][1]
                        assert forecast in rows and forecast[:2]==['buy city bike','2026-12']
                        rank,estimate,low,high=map(int,forecast[2:])
                        assert rank>0 and low<=estimate<=high and 'Portland' in raw and 'desktop' in raw
                        assert 'research=56&' in page.locator('main > .remedy > a').get_attribute('href')
                    if n==83:
                        calendar=data['rows'][1:]
                        assert calendar and calendar[0][0]=='2026-12-01'
                    if n==92:
                        phases=data['rows'][1:]
                        assert len(phases)==3*len(calendar)
                        for i,item in enumerate(calendar):
                            for j,window in enumerate(['1–30','31–60','61–90']):
                                task=phases[j*len(calendar)+i]
                                assert task[0]==window and task[2:5]==[item[2],item[3],item[5]]
                                assert task in rows
                        assert 'research=83&' in page.locator('main > .remedy > a').get_attribute('href')
                    if n==91:
                        assert 'research=51&' in page.locator('main > .remedy > a').get_attribute('href')
                        assert '≥ 108' in page.locator('#report-results > p').inner_text()
                        assert data['rows'][-1][7]=='-44.2'
                        assert data['rows'][-1][8]=={'ru':'Убыток','ua':'Збиток','en':'Loss'}[lang]
                        assert any(r[7]=="'-44.2" for r in rows)
                    if n in (71,74,88):
                        articles=data['rows'][1:]
                        if n==71:
                            assert len(articles)==2 and articles[0][0]=='2026-11-28'
                            assert articles[0][3]=='31'
                        if n==74:
                            assert data['rows'][0][-1]=='→ large.example'
                            assert [row[3] for row in articles]==['✓','✓','✓','×','—']
                            note=page.locator('#report-results > p').first.text_content()
                            assert '3/4' in note and '4/5' in note and any(r[0]==note for r in rows)
                            mentions=[row[1:3] for row in articles]
                        if n==88:
                            assert [row[:2] for row in articles]==mentions
                            assert [row[2] for row in articles]==['+','+','?','−','?']
                    if n in (73,75,76,77):
                        assert page.locator('select[name=market]').input_value()=='1'
                        assert page.locator('select[name=device]').input_value()=='0'
                        note=page.locator('#report-results > p').first.text_content()
                        assert 'Portland,Oregon,United States · desktop' in note and any(r[0]==note for r in rows)
                        if n==73:
                            assert 'AI Overview 3/9' in note and 'large.example · 1/3' in note
                        if n==75:
                            assert data['rows'][1:]==[['pedal.example','2'],['spokes.example','1']]
                        if n==76:
                            assert data['rows'][1:]==[['buy bike helmet','1']]
                        if n==77:
                            assert data['rows'][1:]==[['28.11','buy bike helmet','Portland helmets','https://spokes.example/helmets']]
                    if n in (78,79,80):
                        note=page.locator('#report-results > p').first.text_content()
                        assert any(r[0]==note for r in rows)
                        assert 'Seattle' not in note
                        if n==78:
                            assert 'Portland' in note and ['3','Velo','4'] in data['rows']
                        if n==79:
                            assert '45.5152, -122.6784' in note and 'TOP 3 · 2/9' in note
                            assert data['rows'][2][2]=='4'
                        if n==80:
                            assert '5/5 · ★ 3 / 5 · ≤ 2 ★ × 2' in note
                            assert len(data['advice'])==1 and 'Portland' in data['advice'][0]
                            assert '≤ 2 ★ · 2/5' in data['advice'][0]
                    start=next(i for i,r in enumerate(rows) if not any(r))+1
                    for i,original in enumerate(data['rows']):
                        expected=["'"+c if c.lstrip().startswith(('=','+','@','-')) else c for c in original]
                        assert rows[start+i][:len(original)]==expected,(lang,n,i)
                # Keep the selected query across a service without a keyword field.
                page.goto(f'{base}/aivisiory/analysis-workspace?project_id={p}&lang={lang}&research=60&term=5&market=1&device=1&rival=1&depth=20')
                page.select_option('#report-filters [name=research]', '90')
                page.locator('#report-filters button[type=submit]').click()
                page.wait_for_url('**/*research=90*')
                query=page.locator('[name=term] option:checked').inner_text()
                assert query=='bike helmet vs skate helmet'
                assert page.locator('#advice-row-1 td').first.inner_text()==query
                chat=page.url
                prompts={
                    'ru':['Какая у нас позиция?', 'Какой спрос?', 'Позиция конкурента', 'Сколько ссылок?'],
                    'ua':['Яка позиція?', 'Який попит?', 'Позиція конкурента', 'Скільки посилань?'],
                    'en':['What is our rank?', 'Search volume', 'Competitor position', 'How many backlinks?'],
                }[lang]
                refusals=['rank foreign.example','позиция вчера','посилання конкурента',
                          'competitor backlinks','demand and rank','rank 2020','disposition','<img src=x>']
                question=page.locator('#question')
                for index,prompt in enumerate(prompts+refusals):
                    question.fill(prompt)
                    question.press('Enter')
                    last=page.locator('#dialog p').last
                    assert last.locator('b').inner_text()==prompt and not last.locator('img').count()
                    if index<len(prompts):
                        expected=page.locator('[data-answer]').nth(index)
                        assert last.locator('a').get_attribute('href')==expected.get_attribute('data-source')
                        assert last.locator('a').inner_text()==expected.get_attribute('data-answer')+' ↗'
                    else:
                        assert not last.locator('a').count()
                assert page.locator('#dialog p').count()==10
                for name in ['term','rival','market','device','research']:
                    control=page.locator('#report-filters [name='+name+']')
                    old=control.input_value()
                    control.select_option(index=0)
                    assert old!=control.input_value()
                    page.locator('[data-answer]').first.click()
                    last=page.locator('#dialog p').last
                    assert not last.locator('a').count()
                    assert {'ru':'Сначала','ua':'Спочатку','en':'Apply'}[lang] in last.inner_text()
                    control.select_option(old)
                print('PASS 4 scoped answers, 8 refusals and 5 unsaved filters',lang,flush=True)
                page.goto(chat)
                page.locator('[data-answer]').nth(1).click()
                demand=page.locator('#dialog a').inner_text()
                page.locator('#dialog a').click()
                page.wait_for_url('**/*#latest-demand')
                month,volume,_=page.locator('#latest-demand td').all_inner_texts()
                assert query in demand and volume+' / '+month in demand
                assert page.locator('[name=term] option:checked').inner_text()==query
                page.goto(chat)
                page.locator('[data-answer]').first.click()
                answer=page.locator('#dialog a').inner_text()
                page.locator('#dialog a').click()
                page.wait_for_url('**/*#comparison-row-6')
                cells=page.locator('#comparison-row-6 td').all_inner_texts()
                assert query==cells[0] and '#'+cells[2]+' ' in answer
                assert page.locator('th').nth(1).inner_text()=='pedal.example'
                assert page.locator('select[name=market]').input_value()=='1'
                assert page.locator('select[name=device]').input_value()=='1'
                print('PASS selected query and evidence navigation',lang,flush=True)
                assert keyboard_tables>0
                print('PASS 49 keyboard tables',lang,'horizontal scroll',keyboard_tables,flush=True)
                print('PASS 49 CSV exports',lang,flush=True)
                print('PASS 49 pending notices, undo and keyboard focus',lang,flush=True)
            assert not errors,errors
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=12)!=0:
            raise RuntimeError('Fixture cleanup failed')
