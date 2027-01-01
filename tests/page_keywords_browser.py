"""Page-scoped keyword editing in the disposable client_browser.py fixture."""
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect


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
        assert not errors, errors
    finally:
        check.close()
    assert tab.url == original and tab.input_value('#selected-url-id') == str(page)
    print('PASS page keywords, drafts, revisions, access and clear', locale, flush=True)
