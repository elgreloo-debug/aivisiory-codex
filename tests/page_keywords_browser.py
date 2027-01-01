"""Page-scoped keyword editing in the disposable client_browser.py fixture."""
from io import BytesIO
from urllib.parse import parse_qs, urlsplit
from zipfile import ZIP_DEFLATED, ZipFile

from playwright.sync_api import expect


def _keyword_workbook():
    """Include an Excel formula with a cached string that looks like a legitimate phrase."""
    output = BytesIO()
    with ZipFile(output, 'w', ZIP_DEFLATED) as archive:
        archive.writestr('xl/worksheets/sheet1.xml', '''
            <worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
              <sheetData>
                <row r="1"><c r="A1" t="inlineStr"><is><t>Keyword</t></is></c></row>
                <row r="2"><c r="A2" t="inlineStr"><is><t>Synthetic oil</t></is></c></row>
                <row r="3"><c r="A3" t="str"><f>CONCATENATE("Brake"," pads")</f><v>Brake pads</v></c></row>
              </sheetData>
            </worksheet>''')
    return output.getvalue()


def _search_export(host):
    """The query and page tables are independent, with queries in ascending impression order."""
    output = BytesIO()
    with ZipFile(output, 'w', ZIP_DEFLATED) as archive:
        for name, key, rows in [
            ('Chart', 'Date', '2024-12-01,6,300,2%,4'),
            ('Queries', 'Top queries', 'Oil cooler,2,100,2%,6\nAir filter,4,200,2%,3'),
            ('Pages', 'Top pages', f'https://{host}/page,6,300,2%,4'),
        ]:
            archive.writestr(name + '.csv', f'{key},Clicks,Impressions,CTR,Position\n{rows}\n')
    return output.getvalue()


def _keyword_files(check, ctx, root, endpoint, first, other, switch, exchange):
    field = root.locator('#pk-terms')
    upload = root.locator('#pk-file')
    preview = root.locator('#pk-preview')
    column = root.locator('#pk-column')
    header = root.locator('#pk-header')
    boxes = root.locator('#pk-candidates input[type="checkbox"]')
    append = root.locator('#pk-append')
    status = root.locator('#pk-file-status')
    route = urlsplit(endpoint)

    def post(name, action, code=200):
        def matching(response):
            url = urlsplit(response.url)
            return (response.request.method == 'POST' and url.path == route.path
                    and parse_qs(url.query) == parse_qs(route.query))

        with check.expect_response(matching) as result:
            action()
        response = result.value
        assert response.status == code, (name, response.status)
        body = response.request.post_data_buffer or b''
        assert all(part in body for part in (b'name="csrf"', b'name="preview"',
                   b'name="keyword_file"', f'filename="{name}"'.encode()))
        if code == 200:
            data = response.json()
            assert data['url_id'] == int(first)
            expect(preview).to_be_visible()
            return data
        expect(preview).to_be_hidden()
        expect(status).to_have_attribute('data-state', 'error')

    def send(name, mime, content, code=200):
        file = dict(name=name, mimeType=mime, buffer=content)
        return post(name, lambda: upload.set_input_files(file), code)

    # The header in column two outranks column one. Reparse on each manual override.
    csv = b'Group,Search query\r\nPetrol,Oil filter\r\nDiesel,OIL FILTER\r\nHybrid,Fuel pump\r\n'
    data = send('parts.csv', 'text/csv', csv)
    assert data['column'] == 1 and data['header'] and data['duplicates'] == 1
    assert data['terms'] == ['Oil filter', 'Fuel pump']
    expect(column).to_have_value('1')
    expect(header).to_be_checked()
    expect(boxes).to_have_count(2)
    groups = ['Petrol', 'Diesel', 'Hybrid']
    assert post('parts.csv', lambda: column.select_option('0'))['terms'] == groups
    expect(boxes).to_have_count(3)
    assert post('parts.csv', header.uncheck)['terms'] == ['Group', *groups]
    expect(boxes).to_have_count(4)
    assert post('parts.csv', header.check)['terms'] == groups
    expect(boxes).to_have_count(3)
    boxes.nth(1).uncheck()
    expect(field).to_have_value('')
    append.click()
    expect(preview).to_be_hidden()
    expect(field).to_have_value('Petrol\nHybrid')

    # Dedupe against existing edits and keep non-Latin phrases intact.
    txt = 'PETROL\nРемінь ГРМ\nМасляный фильтр\n'.encode('utf-8-sig')
    assert not send('extra.txt', 'text/plain', txt)['header']
    expect(boxes).to_have_count(2)
    append.click()
    draft = 'Petrol\nHybrid\nРемінь ГРМ\nМасляный фильтр'
    expect(field).to_have_value(draft)
    expect(root.locator('#pk-count')).to_have_text('4')
    assert ctx.request.get(endpoint).json()['keywords'] == []

    tsv = b'Clicks\tQuery\n17\tSpark plug\n'
    assert send('export.tsv', 'text/tab-separated-values', tsv)['terms'] == ['Spark plug']
    expect(boxes).to_have_count(1)
    root.locator('#pk-cancel').click()
    expect(preview).to_be_hidden()
    expect(upload).to_have_value('')
    expect(field).to_have_value(draft)

    # A project export cannot assign keywords to the current URL without an explicit choice.
    send('foreign.zip', 'application/zip', _search_export('unrelated.example'), 422)
    data = send('search.zip', 'application/zip', _search_export('large.example'))
    assert data['project_queries'] is True and data['terms'] == ['Air filter', 'Oil cooler']
    expect(status).to_contain_text('search.zip')
    expect(column).to_be_hidden()
    expect(header).to_be_hidden()
    expect(root.locator('#pk-candidates label')).to_have_text(data['terms'])
    expect(root.locator('#pk-candidates input:checked')).to_have_count(0)
    expect(append).to_be_disabled()
    expect(field).to_have_value(draft)
    boxes.nth(1).check()
    expect(append).to_be_enabled()
    root.locator('#pk-find').fill('cooler')
    field.fill(draft+'\nEdited while selecting')
    expect(boxes).to_have_count(1)
    expect(boxes.first).to_be_checked()

    # A page check can finish while the user is still typing and choosing queries.
    # Edit within the event task so even an immediate fetch cannot hide a lost edit.
    def recheck_while_typing():
        state = field.evaluate("""field => {
          field.focus();
          document.dispatchEvent(new Event('aiv:page-check-saved'));
          field.setRangeText(' more', field.value.length, field.value.length, 'end');
          field.dispatchEvent(new Event('input', {bubbles:true}));
          return [field === document.activeElement, field.disabled, field.form.getAttribute('aria-busy')];
        }""")
        assert state == [True, False, 'true'], state

    exchange('GET', first, recheck_while_typing)
    expect(field).to_have_value(draft+'\nEdited while selecting more')
    expect(preview).to_be_visible()
    expect(root.locator('#pk-find')).to_have_value('cooler')
    expect(boxes).to_have_count(1)
    expect(boxes.first).to_be_checked()
    field.fill(draft)
    expect(append).to_be_enabled()
    expect(field).to_have_value(draft)
    append.click()
    draft += '\nOil cooler'
    expect(preview).to_be_hidden()
    expect(field).to_have_value(draft)
    assert ctx.request.get(endpoint).json()['keywords'] == []

    send('broken.csv', 'text/csv', b'Keyword\n"unclosed', 422)
    send('unsupported.pdf', 'application/pdf', b'not a keyword file', 422)
    expect(field).to_have_value(draft)
    excel = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    assert send('list.xlsx', excel, _keyword_workbook())['terms'] == ['Synthetic oil']
    expect(boxes).to_have_count(1)
    expect(preview).not_to_contain_text('Brake pads')
    assert switch(other)['keywords'] == []
    expect(preview).to_be_hidden()
    expect(upload).to_have_value('')
    expect(field).to_have_value('')
    assert switch(first)['keywords'] == []
    expect(preview).to_be_hidden()
    expect(field).to_have_value(draft)
    field.fill('')


def page_keywords(tab, ctx, project, page, locale, errors):
    """Exercise the real UI and database without changing the caller's current tab."""
    original = tab.url
    check = ctx.new_page()
    check.set_default_timeout(15000)
    check.on('pageerror', lambda exc: errors.append(str(exc)[:140]))
    try:
        assert check.goto(original).status == 200
        picker = check.locator('#workspace-page-picker')
        other = picker.locator('option').evaluate_all(
            'rows=>rows.find(r=>r.textContent.includes("variant=2")).value')
        first = str(page)
        assert first != other
        root = check.locator('#page-keywords')
        field = root.locator('#pk-terms')
        save = root.locator('#pk-save')
        reload_list = root.locator('#pk-reload')
        status = root.locator('#pk-status')
        review = root.locator('#pk-review')
        expect(picker).to_have_value(first)
        assert not root.evaluate('el=>el.open')

        def exchange(method, target, action, code=200):
            def matching(response):
                query = parse_qs(urlsplit(response.url).query)
                return (response.request.method == method and query.get('page_keywords') == ['1']
                        and query.get('url_id') == [target] and query.get('project_id') == [str(project)])

            with check.expect_response(matching) as result:
                action()
            response = result.value
            assert response.status == code, (locale, method, target, response.status)
            expect(root.locator('#pk-form')).to_have_attribute('aria-busy', 'false')
            if code == 200:
                assert response.json()['url_id'] == int(target)
            else:
                expect(status).to_have_attribute('data-state', 'error')
            return response

        def switch(target):
            response = exchange('GET', target, lambda: picker.select_option(target))
            expect(root.locator('#pk-url')).to_have_text(check.locator('#selected-url').inner_text())
            return response.json()

        initial = exchange('GET', first, lambda: root.locator(':scope > summary').press('Enter'))
        assert initial.json()['keywords'] == [] and initial.json()['revision'] == 0
        chip = root.locator('#pk-suggestions button[data-source="path"]').first
        expect(chip).to_have_text('page')
        expect(chip).to_have_attribute('title', {
            'ru': 'Адрес страницы', 'uk': 'Адреса сторінки', 'en': 'Page URL'
        }[locale])
        chip.press('Space')
        expect(field).to_have_value('page')
        expect(chip).to_be_disabled()
        first_term = {'ru': 'Масляный фильтр', 'uk': 'Оливний фільтр', 'en': 'Oil filter'}[locale]
        field.fill('page\n'+first_term+'\n'+first_term.upper())
        expect(root.locator('#pk-count')).to_have_text('2')
        stored = exchange('POST', first, save.click).json()
        assert [row['term'] for row in stored['keywords']] == ['page', first_term]
        assert stored['revision'] == 1
        expect(field).to_have_value('page\n'+first_term)
        expect(review.locator('tbody th')).to_have_text(['page', first_term])
        expect(review.locator('td.pk-unknown')).to_have_count(6)
        expect(root.locator('#pk-insights a[href="#check-page"]')).to_be_visible()
        assert check.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert exchange('POST', first, save.click).json()['revision'] == 1

        # Switching with edits must preserve each draft, even on a shared pathname.
        field.fill('unsaved first')
        assert switch(other)['keywords'] == []
        expect(field).to_have_value('')
        expect(review).to_be_hidden()
        field.fill('unsaved second')
        assert switch(first)['revision'] == 1
        expect(field).to_have_value('unsaved first')
        assert switch(other)['revision'] == 0
        expect(field).to_have_value('unsaved second')
        field.fill('<script>not a phrase</script>')
        exchange('POST', other, save.click, 422)
        expect(field).to_have_value('<script>not a phrase</script>')
        field.fill('second page')
        assert exchange('POST', other, save.click).json()['revision'] == 1
        assert switch(first)['revision'] == 1
        expect(field).to_have_value('unsaved first')

        # A stale tab cannot overwrite a newer revision. Check real CSRF and scope enforcement.
        csrf = root.locator('#pk-form [name=csrf]').input_value()
        body = {'revision': '1', 'terms': 'changed elsewhere'}
        assert ctx.request.post(initial.url, form=body).status == 403
        out_of_scope = initial.url.split('?')[0]+f'?page_keywords=1&project_id={project}&url_id=999999999&lang={locale}'
        assert ctx.request.get(out_of_scope).status == 403
        newer = ctx.request.post(initial.url, form=dict(body, csrf=csrf))
        assert newer.status == 200 and newer.json()['revision'] == 2
        exchange('POST', first, save.click, 409)
        expect(field).to_have_value('unsaved first')
        expect(save).to_be_disabled()
        check.once('dialog', lambda dialog: dialog.accept())
        exchange('GET', first, reload_list.click)
        expect(field).to_have_value('changed elsewhere')
        expect(save).to_be_enabled()
        exchange('GET', first, lambda: check.evaluate(
            "document.dispatchEvent(new Event('aiv:page-check-saved'))"))
        expect(field).to_have_value('changed elsewhere')
        field.fill('')
        assert exchange('POST', first, save.click).json()['keywords'] == []
        expect(review).to_be_hidden()
        assert switch(other)['keywords'][0]['term'] == 'second page'
        field.fill('')
        assert exchange('POST', other, save.click).json()['keywords'] == []
        assert switch(first)['keywords'] == []
        expect(field).to_have_value('')
        _keyword_files(check, ctx, root, initial.url, first, other, switch, exchange)
        assert not errors, errors
    finally:
        check.close()
    assert tab.url == original and tab.input_value('#selected-url-id') == str(page)
    print('PASS page keywords, drafts, revisions, access, clear and file imports', locale, flush=True)
