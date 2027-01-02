"""Exercise M11/M18/M22 with a separate temporary store ledger. No live provider."""
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('An isolated database and enabled assertions are required')
php = os.environ['PHP_BIN']
engine = os.environ['UI_ENGINE']
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
url = 'https://large.example/review'


def changed(files, factor, update):
    name = factor + '.manifest.json'
    manifest = json.loads(files[name])
    data = json.loads(files[factor + '.json'])
    update(data, manifest)
    encoded = json.dumps(data, separators=(',', ':'))
    manifest['sha256'] = hashlib.sha256(encoded.encode()).hexdigest()
    return {**files, name: json.dumps(manifest), factor + '.json': encoded}


def prepare(files, reason=None):
    with tempfile.TemporaryDirectory() as folder:
        for name, raw in files.items():
            Path(folder, name).write_text(raw)
        target = Path(folder, 'merged.json')
        command = [php, 'scripts/check_store_exports.php', folder, '--prepare', str(target)]
        result = subprocess.run(command, capture_output=True, text=True)
        assert not result.stderr and all(x not in result.stdout for x in ['AX-108', 'trial-order', url])
        msg = json.loads(result.stdout)
        assert not msg['provider_verified'] and msg['reason'] == reason, msg
        if reason:
            assert result.returncode == 1 and not target.exists() and not msg['prepared']
            return
        assert result.returncode == 0 and msg['prepared'] and msg['page_bound']
        assert target.stat().st_mode & 0o777 == 0o600
        raw = target.read_text()
        again = subprocess.run(command, capture_output=True, text=True)
        assert again.returncode == 1 and json.loads(again.stdout)['reason'] == 'destination'
        assert raw == target.read_text()
        return json.loads(raw)


def ledger(project):
    out = subprocess.check_output([php, 'tests/integration/shop_ledger.php', str(project)], text=True)
    data = json.loads(out.splitlines()[-1])
    files = data['files']
    native = {**files, 'M11.json': data['native']}
    native.pop('M11.manifest.json')
    expected = prepare(files)
    assert prepare(native) == expected
    wrong = changed(files, 'M18', lambda d, m: m.update(sku='AX-109'))
    prepare(wrong, 'sku')
    wrong_page = changed(files, 'M22', lambda d, m: [x.update(page_url=url+'?variant=other') for x in (m, d)])
    prepare(wrong_page, 'page')
    other = changed(files, 'M11', lambda d, m: [x.update(project=str(int(project)+1)) for x in (m, d)])
    prepare(other, 'project')
    missing = files
    for factor in ('M11','M18','M22'):
        missing = changed(missing, factor, lambda d, m: [x.pop('page_url') for x in (d, m)])
    prepare(missing, 'page_required')
    bad = [
        changed(files, 'M11', lambda d, m: m.update(price='1580.51')),
        changed(files, 'M11', lambda d, m: m.update(variant='uk:XX')),
        changed(files, 'M11', lambda d, m: m.update(currency='EUR')),
        changed(files, 'M18', lambda d, m: m.update(status='OutOfStock')),
        changed(files, 'M18', lambda d, m: m.update(warehouse='lviv')),
        changed(files, 'M18', lambda d, m: m.update(max_age_seconds=1)),
        changed(files, 'M22', lambda d, m: m.update(funnel=[18,11,7,5])),
        changed(files, 'M22', lambda d, m: d['rows'][0].update(cohort='other')),
        changed(files, 'M22', lambda d, m: d['rows'].pop()),
        changed(files, 'M22', lambda d, m: d['rows'][0].update(customer_email='x@example.invalid')),
        changed(files, 'M22', lambda d, m: next(x for x in d['rows'] if x['stage']=='purchase').update(order='trial-order-101')),
        {**files, 'M11.json': files['M11.json']+' '},
        {**native, 'M11.json': json.dumps({**json.loads(native['M11.json']), 'feed_sku':'other'})}
    ]
    for corrupt in bad:
        prepare(corrupt, 'invalid_source')
    print('PASS store CLI two forms, exclusive output, 17 negative controls', flush=True)
    native['large.example-M11.json']=native.pop('M11.json')
    assert prepare(native)==expected
    prepare({**native,'M11.json':data['native']},'invalid_source')
    print('PASS hostname-prefixed Merchant download, ambiguous duplicate denied',flush=True)
    failures=[('M18',wrong),('M22',wrong_page),('M11',other)]
    failures.extend(zip(['M11']*3+['M18']*3+['M22']*5+['M11']*2,bad,strict=True))
    for name in ('M11.manifest.json','M18.json','M22.manifest.json'):
        failures.append((name,{key:value for key,value in files.items() if key!=name}))
    failures.append(('M22',changed(files,'M22',lambda d,m:d['rows'][0].update(stage='checkout'))))
    failures.append(('M22',changed(files,'M22',lambda d,m:d['rows'][0].update(at=m['to']))))
    failures.append(('M22',changed(files,'M22',lambda d,m:d['rows'][1].update(event=d['rows'][0]['event']))))
    def duplicate_item(d,m):
        d['rows'].append(d['rows'][0])
        m['row_count']=len(d['rows'])
    def rounded_price(d,m):
        m['price']='999999999999999.123456'
        for row in d['rows']:
            if row['sku']==m['sku'] and row['variant']==m['variant']:
                row['price']='999999999999999.123455'
    failures.append(('M11',changed(files,'M11',duplicate_item)))
    failures.append(('M11',changed(files,'M11',rounded_price)))
    failures.append(('M22',changed(files,'M22',lambda d,m:d['rows'][0].update(at=d['rows'][0]['at'][:-1]+'.123Z'))))
    # Correct checksums do not resolve contradictory values. Include an escaped
    # spelling of the same field, a manifest and a native Merchant wrapper.
    conflicts=[]
    for factor, key, alias in [('M11','price','price'), ('M18','status',r'stat\u0075s'),
                               ('M22','event','event')]:
        name = factor + '.json'
        manifest = factor + '.manifest.json'
        raw = files[name].replace(f'"{key}":', f'"{alias}":"other","{key}":', 1)
        assert raw != files[name]
        meta = json.loads(files[manifest])
        meta['sha256'] = hashlib.sha256(raw.encode()).hexdigest()
        conflicts.append((factor, {**files, name:raw, manifest:json.dumps(meta)}))
    for factor, original, name, field in [('M18',files,'M18.manifest.json','status'),
                                  ('M11',native,'large.example-M11.json','feed_price')]:
        conflicts.append((factor,
                          {**original, name:'{"'+field+'":"other",'+original[name][1:]}))
    for factor, invalid in conflicts:
        prepare(invalid, 'invalid_source')
    failures.extend((factor, invalid, True) for factor, invalid in conflicts)
    # An invalid identifier with a correct checksum must never replace a working draft.
    def invalid_warehouse(d, m):
        for row in d['rows']:
            if row['warehouse'] == m['warehouse']:
                row['warehouse'] = 'east west'
        m['warehouse'] = 'east west'
    invalid_ids = [
        ('M11', lambda d,m: [x.update(source='private@example.invalid') for x in (m,d)]),
        ('M18', invalid_warehouse),
        ('M18', lambda d,m: d['rows'][0].update(sku='bad/sku')),
        ('M22', lambda d,m: d['rows'][0].update(event='x'*81)),
        ('M22', lambda d,m: [row.update(visit='bad visit') for row in d['rows']]),
        ('M22', lambda d,m: [row.update(cohort='bad cohort') for row in [*d['rows'],m]]),
        ('M22', lambda d,m: next(x for x in d['rows'] if x['stage']=='purchase').update(order='trial-order/2')),
    ]
    for factor, mutate in invalid_ids:
        invalid = changed(files, factor, mutate)
        prepare(invalid, 'invalid_source')
        failures.append((factor, invalid, 'identifier'))
    return files, native, expected, data['controls'], failures


def upload(page, files):
    panel = page.locator('#shop-sources')
    panel.locator('input').set_input_files([{'name':name,'mimeType':'application/json','buffer':s.encode()}
                                             for name,s in reversed(list(files.items()))])
    panel.locator('button').first.click()
    page.wait_for_function("""()=>!document.querySelector('#shop-sources').hasAttribute('aria-busy')
        && document.querySelector('#shop-sources [role=status]').textContent
        && !document.querySelector('#service-run').disabled""")


def check_label(status,expected):
    assert status.get_attribute('data-factor-state')==expected,status.inner_text()
    assert (' · ' in status.inner_text())==(expected=='NEEDS_REVIEW')
    status.evaluate("e=>{for(let p=e;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}")
    assert status.evaluate('e=>e.clientWidth>0 && e.scrollWidth<=e.clientWidth+1')
    problems=status.evaluate("async e=>(await axe.run(e,{runOnly:['color-contrast']})).violations.map(v=>v.id)")
    assert not problems,problems


def check_report(page, controls, fixed, pdf):
    result = {}
    for code, count in [('M11',2),('M18',3),('M22',sum(controls['counts']))]:
        block = page.locator('#service-content .evidence-item').filter(has=page.locator('h5',has_text=re.compile('^'+code+r'( · |$)')))
        evidence = json.loads(block.locator('pre').text_content())
        assert evidence['reference_rows']==count and evidence['page_bound']==1 and evidence['provider_verified'] is False
        assert evidence['review_errors']==(0 if fixed or code=='M22' else 1)
        status=block.locator('h5 + p')
        expected='NEEDS_REVIEW' if not fixed and code!='M22' else 'OBSERVED'
        check_label(status,expected)
        assert code in pdf
        if code=='M22':
            assert [evidence['funnel_'+k] for k in ['views','carts','checkouts','purchases']]==controls['counts']
            assert [evidence[k+'_loss'] for k in ['cart','checkout','order']]==[7,4,3]
        elif code=='M18':
            assert controls['units']==3 and evidence['availability_conflicts']==int(not fixed)
        else:
            assert evidence['price_conflicts']==int(not fixed)
        result[code]=evidence
    assert 'trial-order-' not in page.locator('#service-content').inner_text()
    return result


def report_pdf(page,report):
    pdfurl = page.locator('#service-pdf').evaluate('e=>e.href')
    assert pdfurl.startswith(base+'/') and parse_qs(urlsplit(pdfurl).query)['report_id']==[report]
    res=page.request.get(pdfurl,max_redirects=0)
    assert res.status==200
    pdf=subprocess.check_output(['pdftotext','-','-'],input=res.body()).decode()
    res.dispose()
    assert 'trial-order-' not in pdf
    return pdf


def check_public(page,missing,pdf):
    for code in ('M11','M18','M22'):
        item=page.locator('#service-content .evidence-item').filter(has=page.locator('h5',has_text=re.compile('^'+code+r'( · |$)')))
        evidence=json.loads(item.locator('pre').text_content())
        assert evidence['review_errors'] is None and 'reference_rows' not in evidence
        assert missing in item.inner_text()
        status=item.locator('h5 + p')
        check_label(status,'NOT_MEASURED')
        assert status.inner_text().endswith(missing)
        assert re.search(r'\b'+code+r'\s+—\s+[^:]{1,40}:\s*'+re.escape(missing),' '.join(pdf.split())),code


def single_import(page, native, lang):
    source = native['large.example-M11.json']
    field = page.locator('#service-data-file')
    draft = page.locator('#service-data')
    html = page.input_value('#service-html')
    def select(raw):
        field.set_input_files({'name':'large.example-M11.json','mimeType':'application/json','buffer':raw.encode()})
        page.wait_for_function("()=>!document.querySelector('#service-run').disabled")
    select(source)
    assert json.loads(draft.input_value()) == {'schema_review':json.loads(source)}
    previous = draft.input_value()
    def modify(key, value):
        data = json.loads(source)
        data['exports']['M11']['manifest'][key] = value
        return json.dumps(data)
    bad_source = json.loads(source)
    record = bad_source['exports']['M11']
    data = json.loads(record['json'])
    data['source'] = record['manifest']['source'] = 'private@example.invalid'
    record['json'] = json.dumps(data)
    record['manifest']['sha256'] = hashlib.sha256(record['json'].encode()).hexdigest()
    for reason, invalid in [
        ('digest', modify('sha256','0'*64)),
        ('source', json.dumps(bad_source)),
        ('duplicate', '{"feed_price":"0",'+source[1:]),
        ('price', json.dumps({**json.loads(source),'feed_price':'0'})),
        ('project', modify('project','99999999')),
        ('page', modify('page_url',url+'?other')),
    ]:
        select(invalid)
        assert field.evaluate('e=>e.validity.customError'), reason
        assert draft.input_value()==previous and page.input_value('#service-html')==html, reason
        message = field.evaluate('e=>e.validationMessage')
        assert 'private@' not in message and 'AX-108' not in message
        if reason=='source':
            assert {'ru':'идентификатор','ua':'ідентифікатор','en':'identifier'}[lang] in message
    select(source)
    assert field.evaluate('e=>e.validity.valid') and draft.input_value()==previous
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    # Keep old, project-bound exports usable without accepting one-sided URL removal.
    legacy = json.loads(source)
    item = legacy['exports']['M11']
    content = json.loads(item['json'])
    del content['page_url']
    item['json'] = json.dumps(content)
    item['manifest']['sha256'] = hashlib.sha256(item['json'].encode()).hexdigest()
    select(json.dumps(legacy))
    assert field.evaluate('e=>e.validity.customError') and draft.input_value()==previous
    del item['manifest']['page_url']
    select(json.dumps(legacy))
    assert field.evaluate('e=>e.validity.valid')
    assert json.loads(draft.input_value()) == {'schema_review':legacy}

    # Hold one read until a newer selection or manual edit supersedes it.
    for manual in (False, True):
        page.evaluate("""() => {
            const read=File.prototype.arrayBuffer;
            File.prototype.arrayBuffer=function(){
                File.prototype.arrayBuffer=read;
                return new Promise(resolve=>{window.resumeRead=()=>resolve(read.call(this));});
            };
        }""")
        field.set_input_files({'name':'old.json','mimeType':'application/json','buffer':modify('sha256','0'*64).encode()})
        page.wait_for_function("()=>!!window.resumeRead && document.querySelector('#service-run').disabled")
        if manual:
            draft.evaluate("""e=>{e.value='{}';e.dispatchEvent(new Event('input',{bubbles:true}));}""")
        else:
            select(source)
        page.evaluate("""async()=>{window.resumeRead();delete window.resumeRead;
          await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));}""")
        assert field.evaluate('e=>e.validity.valid') and page.locator('#service-run').is_enabled()
        assert draft.input_value()==('{}' if manual else previous)
        assert page.locator('#shop-single-status').is_hidden()
    select(source)
    assert draft.input_value()==previous
    print('PASS',engine,lang,'single Merchant import, 7 invalid replacements, legacy, two interrupted reads, recovery',flush=True)


def partial_sources(page, landing, lang, files, native, html, seen):
    factors = ('M11', 'M18', 'M22')
    subsets = [('M11',), ('M18',), ('M22',), ('M11', 'M18'), ('M11', 'M22'), ('M18', 'M22')]
    for ids in subsets:
        assert page.goto(landing).ok
        details = page.locator('#service-workbench > details').first
        if not details.evaluate('e=>e.open'):
            details.locator('summary').first.press('Enter')
        page.select_option('#service-select', 'schema')
        panel = page.locator('#shop-sources')
        panel.locator('summary').click()
        mode = panel.locator('#shop-coverage')
        assert mode.input_value() == 'all'
        assert mode.locator('option').last.text_content() == {
            'ru': 'Только выбранные источники', 'ua': 'Лише вибрані джерела', 'en': 'Selected sources only'
        }[lang]
        page.fill('#service-html', html)
        mode.select_option('selected')
        source = native if len(ids)==1 else files
        batch = {name: value for name, value in source.items() if name.removeprefix('large.example-')[:3] in ids}
        if ids == ('M18',):
            for bad in ({**batch, 'M22.manifest.json': files['M22.manifest.json']},
                        {**batch, 'M22.json': files['M22.json']}):
                upload(page, bad)
                assert panel.locator('input').evaluate('e=>e.validity.customError')
                assert 'M22.' in panel.locator('[role=status]').inner_text()
                assert not page.input_value('#service-data')
        upload(page, batch)
        review = json.loads(page.input_value('#service-data'))['schema_review']
        assert set(review['exports']) == set(ids)
        assert page.locator('#shop-file-status').inner_text().startswith(' / '.join(ids))
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        with page.expect_response(lambda r:r.request.method=='POST' and 'local-reports' in r.url) as saved:
            page.locator('#service-run').click()
        assert saved.value.status == 201, (ids, saved.value.status)
        row = saved.value.json()
        assert row['charged_cents']==0 and row['billing_status']=='NOT_BILLABLE'
        report_id = str(row['report_id'])
        assert report_id not in seen
        seen.add(report_id)
        page.locator('#service-permalink').wait_for(state='visible')
        for code in factors:
            block = page.locator('#service-content .evidence-item').filter(has=page.locator('h5',has_text=re.compile('^'+code+r'( · |$)')))
            evidence = json.loads(block.locator('pre').text_content())
            status = block.locator('h5 + p').get_attribute('data-factor-state')
            if code in ids:
                assert status == 'OBSERVED' and evidence['reference_rows']>0 and evidence['provider_verified'] is False
            else:
                assert status == 'NOT_MEASURED' and evidence['review_errors'] is None and 'reference_rows' not in evidence
        print('PASS', engine, lang, 'selected', *ids, flush=True)


def run(page, landing, lang, data, seen):
    files, native, expected, controls, failures = data
    for fixed in (False, True):
        page.set_viewport_size({'width':375 if fixed else 320,'height':760})
        assert page.goto(landing).ok
        assert page.locator('html').get_attribute('lang')==('uk' if lang=='ua' else lang)
        assert page.locator('#selected-url').text_content()==url
        details = page.locator('#service-workbench > details').first
        if not details.evaluate('e=>e.open'):
            details.locator('summary').first.press('Enter')
        page.select_option('#service-select','schema')
        panel = page.locator('#shop-sources')
        scope=page.locator('#shop-scope')
        scope.wait_for(state='visible')
        missing={'ru':'Не измерено','ua':'Не виміряно','en':'Not measured'}[lang]
        price_help=page.locator('#shop-price-help')
        price_help.locator('summary').press('Enter')
        explanation=price_help.locator('p')
        explanation.wait_for(state='visible')
        for label in ('M11','SKU','Product','Offer','Merchant Center','JavaScript',missing):
            assert label in price_help.inner_text(),(lang,label)
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        price_help.locator('summary').press('Enter')
        assert explanation.is_hidden()
        assert missing in scope.inner_text() and 'shop-scope' in page.locator('#service-html').get_attribute('aria-describedby').split()
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        if not fixed:
            page.select_option('#service-select','technical_seo')
            assert scope.is_hidden() and price_help.is_hidden()
            assert 'shop-scope' not in (page.locator('#service-html').get_attribute('aria-describedby') or '').split()
            page.select_option('#service-select','schema')
            assert scope.is_visible() and price_help.is_visible()
            page.fill('#service-html','<html><body><script type="application/ld+json">'+json.dumps({
                '@context':'https://schema.org','@type':'Product','sku':'AX-108','name':'Public',
                'offers':{'@type':'Offer','price':'1590.50','priceCurrency':'UAH','availability':'https://schema.org/InStock'}
            })+'</script></body></html>')
            with page.expect_response(lambda r:r.request.method=='POST' and 'local-reports' in r.url) as public:
                page.locator('#service-run').click()
            assert public.value.ok,public.value.status
            page.locator('#service-permalink').wait_for(state='visible')
            reports_url=page.locator('#service-permalink').evaluate('a=>a.href')
            report_id=parse_qs(urlsplit(reports_url).query)['service_report_id'][0]
            assert report_id not in seen
            seen.add(report_id)
            pdf=report_pdf(page,report_id)
            check_public(page,missing,pdf)
            assert reports_url.startswith(base+'/') and page.goto(reports_url).ok
            check_public(page,missing,pdf)
            print('PASS',engine,lang,'public HTML without private store data',flush=True)
            assert page.goto(landing).ok
            if not details.evaluate('e=>e.open'):
                details.locator('summary').first.press('Enter')
            page.select_option('#service-select','schema')
        panel.locator('summary').click()
        assert [line[:3] for line in panel.locator('li').all_inner_texts()]==['M11','M18','M22']
        draft = page.locator('#service-data')
        sample = {'@context':'https://schema.org','@type':'Product','sku':'AX-108','name':'AX',
                  'offers':{'@type':'Offer','sku':'AX-108','price':'1580.50' if fixed else '1590.50',
                            'priceCurrency':'UAH','availability':'https://schema.org/'+('InStock' if fixed else 'OutOfStock')}}
        html = '<html><body><script type="application/ld+json">'+json.dumps(sample)+'</script></body></html>'
        page.fill('#service-html',html)
        if not fixed:
            single_import(page, native, lang)
            initial = draft.input_value()
            for factor,bad,*reason in failures:
                upload(page,bad)
                message=panel.locator('[role=status]').inner_text()
                assert panel.locator('input').get_attribute('aria-invalid')=='true',factor
                assert factor in message,(factor,message)
                if reason == ['identifier']:
                    assert {'ru':'идентификатор','ua':'ідентифікатор','en':'identifier'}[lang] in message, message
                    assert 'east west' not in message and 'x'*81 not in message
                elif reason:
                    assert {'ru':'повторяется поле','ua':'повторюється поле',
                            'en':'field appears twice'}[lang] in message, message
                assert all(s not in message for s in ('AX-108','trial-order','example.invalid',url))
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                assert draft.input_value()==initial and page.input_value('#service-html')==html
            print('PASS',engine,lang,len(failures),'invalid batches identified locally',flush=True)
            equivalent=changed(files,'M11',lambda d,m:m.update(price='001580.500000'))
            equivalent=changed(equivalent,'M11',lambda d,m:[x.update(source='aZ._:-12'*10) for x in (d,m)])
            prepare(equivalent)
            upload(page,equivalent)
            assert json.loads(draft.input_value())['schema_review']['feed_price']=='001580.500000'
        upload(page,native if fixed else files)
        assert json.loads(draft.input_value())==expected and page.input_value('#service-html')==html
        assert not panel.locator('input').get_attribute('aria-invalid')
        if fixed:
            # A failed replacement must never submit the previous valid batch.
            previous=draft.input_value()
            staged=panel.locator('input')
            for replacement in (failures[0][1], failures[-1][1]):
                upload(page,replacement)
                assert draft.input_value()==previous
                assert staged.evaluate('e=>e.validity.customError'), 'stale draft can still be submitted'
                assert page.locator('#service-data-file').evaluate('e=>e.files.length')==1
                attempts=[]
                def watch(req):
                    if req.method=='POST' and 'local-reports' in req.url:
                        attempts.append(req.method)
                page.on('request',watch)
                panel.locator('summary').click()
                page.locator('#service-run').click()
                page.wait_for_function("()=>document.activeElement===document.querySelector('#shop-sources input')")
                assert not attempts and panel.evaluate('e=>e.open')
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                assert 'shop-file-status' in staged.get_attribute('aria-describedby').split()
                page.remove_listener('request',watch)
                panel.locator('#shop-discard').click()
                assert not staged.evaluate('e=>e.validity.customError') and draft.input_value()==previous
                assert page.input_value('#service-html')==html
                assert staged.evaluate('e=>e.files.length')==0 and panel.locator('#shop-discard').is_hidden()
            print('PASS',engine,lang,'invalid replacement blocked, draft preserved',flush=True)
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        violations=panel.evaluate("""async e=>(await axe.run(e,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}})).violations.map(v=>v.id)""")
        assert not violations,violations
        with page.expect_response(lambda r:r.request.method=='POST' and 'local-reports' in r.url) as saved:
            page.locator('#service-run').click()
        assert saved.value.ok,(saved.value.status,saved.value.text()[:115])
        link = page.locator('#service-permalink')
        link.wait_for(state='visible')
        href = link.evaluate('e=>e.href')
        report = parse_qs(urlsplit(href).query)['service_report_id'][0]
        assert report not in seen
        seen.add(report)
        pdf=report_pdf(page,report)
        before=check_report(page,controls,fixed,pdf)
        page.set_viewport_size({'width':1280,'height':820})
        assert href.startswith(base+'/') and page.goto(href).ok
        assert check_report(page,controls,fixed,pdf)==before
        print('PASS',engine,lang,'corrected' if fixed else 'conflicts','M11 M18 M22 saved, PDF, reopened',flush=True)

    partial_sources(page, landing, lang, files, native, html, seen)


with subprocess.Popen([php,'-d','display_errors=stderr','tests/integration/customer_routes.php'], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_), project, _, url_id=json.loads(proc.stdout.readline())
        data=ledger(project)
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            print('BROWSER',engine,browser.version,flush=True)
            page=browser.new_page(has_touch=True)
            page.set_default_timeout(6000)
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.add_init_script(path=os.environ['AXE_SCRIPT'])
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            reports=set()
            for lang in ('ru','ua','en'):
                run(page,f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&url_id={url_id}',lang,data,reports)
            assert len(reports)==27 and not errors,errors
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=10):
            raise RuntimeError('Fixture cleanup failed')
