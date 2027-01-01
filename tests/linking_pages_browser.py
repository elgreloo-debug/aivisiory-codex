"""Check external linking page previews and a consented summary in the local client fixture."""
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect


def linking_pages(tab, ctx, project, locale):
    panel = tab.locator('#gsc-external-links')
    if not panel.evaluate('el=>el.open'):
        panel.locator('summary').click()
    form = panel.locator('form')
    consent = form.locator('[name=save_links]')
    expect(consent).not_to_be_checked()
    page, date = {
        'ru': ('Страница со ссылками на ресурс', 'Последнее сканирование'),
        'uk': ('Сторінка з посиланням', 'Останнє сканування'),
        'en': ('Linking page', 'Last crawled'),
    }[locale]

    def attach(name, host='large.example'):
        kind = 'Latest links' if name == 'latest' else 'More sample links'
        if name == 'latest':
            data = (f'{page},{date}\nhttps://A.example:443/private-source-marker,2024-12-01\n'
                    'https://a.example/private-source-marker,2024-12-02\n'
                    'https://a.example/other?ref=hidden-query-marker,2024-11-30\n')
        else:
            data = (f'{page}\nhttps://a.example/private-source-marker\n'
                    'https://b.example/sample-only-marker\n')
        form.locator(f'[name={name}]').set_input_files(dict(
            name=f'{host}-{kind}-2024-12-02.csv', mimeType='text/csv', buffer=data.encode('utf-8-sig')))

    def submit():
        with ctx.expect_page() as popup:
            form.locator('button[type=submit]').click()
        report = popup.value
        report.wait_for_load_state()
        expect(report.locator('html')).to_have_attribute('lang', locale)
        return report

    attach('sample')
    attach('latest')
    preview = submit()
    summary = preview.locator('#ge-links')
    expect(summary).to_be_visible()
    for key, value in [('unique', '3'), ('hosts', '2'), ('overlap', '1'), ('dated', '2')]:
        expect(summary).to_have_attribute(f'data-{key}', value)
    assert not preview.locator('#search-history,#ge-error').count()
    assert preview.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    preview.close()

    consent.check()
    reports = []
    for _ in range(2):
        saved = submit()
        links = saved.locator('#search-history [data-check=backlinks]')
        expect(links).to_have_count(1)
        assert saved.locator('#search-history [data-check]').count() == 1
        reports.append(links.evaluate('a=>a.href'))
        saved.close()
    assert reports[0] == reports[1]
    params = parse_qs(urlsplit(reports[0]).query)
    assert params['project_id'] == [str(project)] and params['lang'] == [locale]
    assert int(params['service_report_id'][0]) > 0
    saved = ctx.new_page()
    response = saved.goto(reports[0])
    assert response.status == 200
    expect(saved.locator('#service-select')).to_have_value('backlinks')
    expect(saved.locator('#service-content')).not_to_be_empty()
    html = response.text() + saved.content()
    for marker in ('private-source-marker', 'sample-only-marker', 'hidden-query-marker'):
        assert marker not in html, 'Full source URL leaked into saved report'
    assert saved.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    upload = saved.locator('.service-next a[href$="#gsc-external-links"]')
    expect(upload).to_have_count(1)
    upload.click()
    expect(saved.locator('#gsc-external-links form')).to_be_visible()
    expect(saved.locator('#gsc-external-links [name=save_links]')).not_to_be_checked()
    saved.close()

    # Alter one filename with the same export key. Even a previously saved pair must fail closed.
    attach('sample', 'sub.large.example')
    rejected = submit()
    expect(rejected.locator('#ge-error')).to_be_visible()
    assert not rejected.locator('#search-history,#ge-links').count()
    rejected.close()
    panel.locator('summary').click()
    print('PASS linking pages preview, consent, replay, privacy and project binding', locale, flush=True)
