"""Offline regression for the history chart. Run with CHROME_BIN and Playwright."""
import os
from pathlib import Path
from playwright.sync_api import sync_playwright


def dashboard_trends():
    assets = Path(__file__).resolve().parents[1] / 'public/assets'
    script = (assets / 'js/vision.js').read_text()
    style = (assets / 'css/vision.css').read_text()
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        for lang, end, new_year in [('ru', '31.12.2026', '01.01.2027'),
                                    ('uk', '31.12.2026', '01.01.2027'),
                                    ('en', '12/31/2026', '01/01/2027')]:
            for width in (360, 1280):
                page = browser.new_page(viewport={'width': width, 'height': 820},
                                        timezone_id='America/Los_Angeles')
                page.set_default_timeout(3000)
                page.route('**/*', lambda route: route.abort())
                errors = []
                page.on('pageerror', lambda exc: errors.append(str(exc)))

                def show(rows):
                    history = ''.join(
                        f'<tr data-check-id="{check}"><td>https://demo.test/{check}</td>'
                        f'<td>{stamp}</td><td>{issues}</td><td>{8-issues}</td><td></td>'
                        f'<td><a href="https://demo.test/seo-preview?check_id={check}">Open</a></td></tr>'
                        for check, stamp, issues in rows)
                    metrics = '<section class="metric"><span></span><small></small></section>' * 3
                    page.set_content(f'''<!doctype html><html lang="{lang}"><body class="client-dashboard">
                      <aside class="client-rail"><a class="cr-brand" href="https://demo.test/dashboard"></a></aside>
                      <main><div class="summary">{metrics}</div>
                      <section id="recent-reports"><table><tbody>{history}</tbody></table></section></main>''')
                    page.evaluate('window.fetch=async()=>({ok:false})')
                    page.add_style_tag(content=style)
                    page.add_script_tag(content=script)
                    assert not errors, errors

                def ticks():
                    page.wait_for_function('''() => {
                      const svg=document.querySelector('.av-history-plot');
                      return svg && Math.abs(svg.viewBox.baseVal.width-svg.getBoundingClientRect().width)<1;
                    }''')
                    labels = page.locator('.av-history-plot text[y="154"]')
                    assert labels.evaluate_all('''items=>items.every((el,i)=>{
                      const bounds=el.getBoundingClientRect(),plot=el.ownerSVGElement.getBoundingClientRect();
                      return bounds.left>=plot.left && bounds.right<=plot.right &&
                        (!i||bounds.left>items[i-1].getBoundingClientRect().right);
                    })''')
                    texts = labels.all_text_contents()
                    assert len(texts) == len(set(texts))
                    return texts

                # Two reports share a timestamp. History may be sorted by issues instead of date.
                show([(99, '2026-12-31 15:42:00', 4), (100, '2026-12-31 15:42:00', 1),
                      (51, '2026-12-31 15:41:39', 5), (52, '2026-12-31 15:41:48', 2)])
                labels = ticks()
                assert labels[0] == '15:41:39' and labels[-1] == '15:42:00', labels
                stamp = page.locator('#av-report-date option:checked')
                report = page.locator('.av-point-report')
                assert stamp.text_content() == end + ' 15:42:00 UTC · #100'
                assert report.get_attribute('href').endswith('check_id=100')
                page.select_option('#av-report-date', '2')
                assert stamp.text_content() == end + ' 15:42:00 UTC · #99'
                assert report.get_attribute('href').endswith('check_id=99')

                show([(84, '2027-01-01 00:01:00', 2), (92, '2026-12-31 23:59:00', 4)])
                assert ticks() == [end, new_year]
                assert stamp.text_content() == new_year + ' 00:01:00 UTC'
                assert report.get_attribute('href').endswith('check_id=84')

                # A first measurement still has a date and report, but cannot imply a trend.
                show([(97, '2027-01-01 00:03:00', 3)])
                assert page.locator('.av-history-plot').count() == 0
                only = page.locator('.av-inspect time')
                assert only.text_content() == new_year + ' 00:03:00 UTC'
                assert only.get_attribute('datetime') == '2027-01-01T00:03:00Z'
                assert report.get_attribute('href').endswith('check_id=97')
                assert not errors, errors
                page.close()
        browser.close()
    print('PASS dashboard trend UTC dates, repeated times, latest report, RU/UK/EN at 360 and 1280 px')


if __name__ == '__main__':
    dashboard_trends()
