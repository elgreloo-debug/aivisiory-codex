"""Current form contract and actual renderer: scope disclosure before execution."""
from pathlib import Path
import argparse, json
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument('--out', required=True)
args = parser.parse_args()
out = (root / args.out).resolve()
if not out.is_relative_to(root / 'verification'):
    raise RuntimeError('VERIFICATION_OUTPUT_REQUIRED')
if (out / 'browser.json').exists():
    raise RuntimeError('NEW_PROOF_REQUIRED')
schema = json.loads((out / 'schema.json').read_text())
source = (root / 'public/assets/js/service-workbench.js').read_text()
# Load the real introduction helper and the complete multiline field renderer.
intro = source[source.index(' function pageCopy('):source.index(' function localizedResult(')]
functions = intro + source[source.index(' function sourceScopeBuilder('):source.index(' function attributedCountValue(')]
preflight = source[source.index(' function preflightHistory('):source.index(' function profileValue(')]
checks = 0
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox'])
    for lang in ['en', 'ru', 'uk', 'ua']:
        locale = 'uk' if lang == 'ua' else lang
        page = browser.new_page()
        page_errors = []
        page.on('pageerror', lambda error: page_errors.append(str(error)))
        page.set_content('<form><select id="service-select"><option>decline_detection</option></select><input id="selected-url-id" value="0"><div id="service-html-field"><textarea id="service-html"></textarea></div><div id="service-profile-fields"></div></form>')
        page.evaluate('''([schema,lang,functions])=>{window.c={lang};window.by=id=>document.getElementById(id);window.branchSelections={};window.profileSchema=()=>{const i=branchSelections.decline_detection||0;return {...schema.branches[i],branches:schema.branches,branchIndex:i}};window.syncCsvTemplate=()=>{};window.syncQueryField=()=>{};window.syncProfileFields=()=>{};window.clearFieldError=()=>{};window.invalidateFileRead=()=>{};window.eval(functions);renderServiceProfile();}''', [schema, lang, functions])
        for branch in [0, 1]:
            page.select_option('#service-input-branch', str(branch))
            for size, expected in [(None, None), (0, 'INVALID_HISTORY'), (1, 'INVALID_HISTORY'),
                                   (2, None), (365, None), (366, 'INVALID_HISTORY')]:
                error = page.evaluate('''([preflight, size]) => {
                    const check = window.eval(preflight + '\\npreflightHistory');
                    const input = size === null ? {} : {history: Array.from({length:size}, (_,i)=>({
                        date:new Date(Date.UTC(2024,0,i+1)).toISOString().slice(0,10), value:i
                    }))};
                    try { check('decline_detection', input); return null; }
                    catch (error) { return error.message; }
                }''', [preflight, size])
                assert error == expected, (lang, branch, size, error)
                checks += 1
            for value, valid_daily in [(9007199254740991, True), (9007199254740992, False),
                                       (0, True), (-1, False), (80.5, False), ('80', False)]:
                error = page.evaluate('''([preflight, value]) => {
                    const check = window.eval(preflight + '\\npreflightHistory');
                    try { check('decline_detection', {history: [{date:'2024-01-01',value:100}, {date:'2024-01-02',value}]}); return null; }
                    catch (error) { return error.message; }
                }''', [preflight, value])
                valid = valid_daily or (branch == 0 and value == 80.5)
                assert error == (None if valid else 'INVALID_HISTORY'), (lang, branch, value)
                checks += 1
            for payload, expected in [
                ({}, 'INVALID_HISTORY'), ({'history': None}, 'INVALID_HISTORY'),
                ({'history': {'date': '2026-01-01', 'value': 0}}, 'INVALID_HISTORY'),
                ({'history': [{'date': '2026-01-01', 'value': 0},
                              {'date': '2026-01-02', 'value': 0}]}, None),
            ]:
                error = page.evaluate('''([preflight, data]) => {
                    const check = window.eval(preflight + '\\npreflightDeclineImportDates');
                    try { check('decline_detection', data); return null; }
                    catch (error) { return error.message; }
                }''', [preflight, payload])
                assert error == expected, (lang, branch, payload, error)
                checks += 1
            for dates, expected, daily_only in [
                (['2024-02-28', '2024-02-29', '2024-03-01'], None, False),
                (['2026-03-29', '2026-03-30'], None, False),
                (['2024-02-28', '2024-03-01'], 'INVALID_HISTORY', True),
                (['2025-02-28', '2025-02-29'], 'INVALID_HISTORY', False),
                (['2026-01-01', '2026-01-01'], 'INVALID_HISTORY', False),
                (['2026-01-02', '2026-01-01'], 'INVALID_HISTORY', False),
                (['2026-01-01', '2026-1-02'], 'INVALID_HISTORY', False),
            ]:
                error = page.evaluate('''([preflight, dates]) => {
                    const check = window.eval(preflight + '\\npreflightDeclineImportDates');
                    try { check('decline_detection', {history: dates.map(date=>({date,value:100}))}); return null; }
                    catch (error) { return error.message; }
                }''', [preflight, dates])
                assert error == (None if daily_only and branch == 0 else expected), (lang, branch, dates, error)
                checks += 1
            for source_context, is_valid in [(None, False), (['sampled'], False),
                                             ({'sampled': 'false'}, False), ({'complete': None}, False),
                                             ({'sampled': True}, True), ({}, True), ([], True)]:
                error = page.evaluate('''([preflight, sourceContext]) => {
                    const check = window.eval(preflight + '\\npreflightDeclineSource');
                    try { check('decline_detection', {_source_context: sourceContext}); return null; }
                    catch (error) { return error.message; }
                }''', [preflight, source_context])
                assert error == (None if is_valid else 'INVALID_SOURCE_CONTEXT'), (lang, branch, source_context)
                checks += 1
            for source_context, expected_daily in [
                ({'complete': False}, 'INVALID_SOURCE_CONTEXT'),
                ({'timezone': 'Europe/Kyiv'}, 'INVALID_SOURCE_TIMEZONE'),
                ({'complete': True, 'timezone': ' UTC ', 'sampled': True}, 'INVALID_SOURCE_TIMEZONE'),
                ({'complete': True, 'timezone': 'UTC', 'sampled': True}, None),
            ]:
                error = page.evaluate('''([preflight, sourceContext, daily]) => {
                    const check = window.eval(preflight + '\\npreflightDeclineSource');
                    const input = {_source_context: sourceContext};
                    if (daily) input.content_context = {timezone: 'UTC'};
                    try { check('decline_detection', input); return null; }
                    catch (error) { return error.message; }
                }''', [preflight, source_context, branch == 1])
                assert error == (expected_daily if branch == 1 else None), (lang, branch, source_context)
                checks += 1
            valid_context = dict(page_url='https://example.com/article', metric='clicks', unit='count',
                                 timezone='UTC', period='day', complete=True, source='USER_DECLARED')
            for context, expected in [
                (None, 'INVALID_CONTENT_CONTEXT'),
                ({**valid_context, 'metric': 'revenue'}, 'INVALID_CONTENT_CONTEXT'),
                ({**valid_context, 'page_url': 123}, 'INVALID_CONTENT_CONTEXT'),
                ({**valid_context, 'unit': 'ratio'}, 'INVALID_CONTENT_CONTEXT'),
                ({**valid_context, 'timezone': False}, 'INVALID_SOURCE_TIMEZONE'),
                ({**valid_context, 'period': 'week'}, 'INVALID_CONTENT_CONTEXT'),
                ({**valid_context, 'complete': False}, 'INVALID_CONTENT_CONTEXT'),
                ({**valid_context, 'source': 'PROVIDER_VERIFIED'}, 'INVALID_CONTENT_CONTEXT'),
                ({**valid_context, 'extra': True}, 'INVALID_CONTENT_CONTEXT'),
                ({key: value for key, value in valid_context.items() if key != 'metric'}, 'INVALID_CONTENT_CONTEXT'),
                (valid_context, None),
            ]:
                error = page.evaluate('''([preflight, contentContext]) => {
                    const check = window.eval(preflight + '\\npreflightDeclineContent');
                    try { check('decline_detection', {content_context: contentContext}); return null; }
                    catch (error) { return error.message; }
                }''', [preflight, context])
                assert error == expected, (lang, branch, context, error)
                checks += 1
            history = page.locator('#service-field-history')
            hint = history.get_attribute('aria-describedby')
            assert hint and page.locator('#'+hint).is_visible(); checks += 1
            assert page.locator('#'+hint).inner_text() == schema['branches'][branch]['properties']['history']['description'][locale]; checks += 1
            daily_days = {'en': 'consecutive calendar days', 'ru': 'календарных дней подряд', 'uk': 'календарних днів поспіль'}
            daily_values = {'en': 'non-negative integers', 'ru': 'неотрицательные целые числа', 'uk': 'невід’ємні цілі числа'}
            visible_hint = page.locator('#'+hint).inner_text()
            cumulative_limit = {
                'en': 'absence of alerts does not rule out an overall decline',
                'ru': 'отсутствие сигналов не исключает общего снижения',
                'uk': 'відсутність сигналів не виключає загального зниження',
            }
            assert cumulative_limit[locale] in visible_hint.lower(), (locale, branch)
            checks += 1
            for phrase in (daily_days[locale], daily_values[locale], '9 007 199 254 740 991'):
                assert (phrase in visible_hint) == (branch == 1), (locale, branch, phrase)
                checks += 1
            for term in ('sampled=false', '3', '5', '4'):
                if branch == 1:
                    assert term in visible_hint, (lang, term)
                    checks += 1
            source_field = page.locator('#service-field-_source_context')
            assert source_field.input_value() == ''
            assert json.loads(source_field.get_attribute('placeholder')) == {}
            checks += 2
            assert history.input_value() == ''; checks += 1
            assert history.evaluate('(e)=>e.labels.length') == 1; checks += 1
            history.focus(); assert history.evaluate('(e)=>document.activeElement===e'); checks += 1
            history.fill('[{"date":"2026-01-01","value":100},{"date":"2026-01-02","value":80}]')
            assert history.evaluate('(e)=>e.checkValidity()'); checks += 1
            history.fill('')
        option = page.locator('#service-input-branch option[value="1"]')
        assert option.inner_text() == schema['branches'][1]['label'][locale]; checks += 1
        assert page.locator('#service-content-page_url').count() == 1; checks += 1
        address = page.locator('#service-content-page_url')
        for value, valid in [('HTTPS://Example.test/Article%2fPath?x=1', True),
                             ('hTtP://example.test/article', True),
                             ('ftp://example.test/article', False)]:
            address.fill(value)
            assert address.evaluate('e=>e.checkValidity()') == valid, (lang, value)
            checks += 1
        assert not page_errors, page_errors; checks += 1
        page.close()
    browser.close()
report = {'status':'PASS','checks':checks,'scope':'Actual isolated production renderer EN/RU/UK/UA, both branches, visible described scope, label/focus/empty initial values; not HTTP/browser-family/manual/PDF or full service acceptance'}
(out / 'browser.json').write_text(json.dumps(report, indent=2)+'\n')
print(json.dumps(report))
