"""Run after migrations on disposable MySQL with Chromium, pdftotext and veraPDF."""
import json,os,re,subprocess,tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright

if not __debug__:
    raise RuntimeError('Assertions required')

def flat(text):
    return ''.join(text.split())

labels={
    'en':('Next check','Observed','Needs review','Not measured'),
    'ru':('Следующая проверка','Наблюдение','Требует проверки','Не измерено'),
    'uk':('Наступна перевірка','Спостереження','Потребує перевірки','Не виміряно')
}
codes=set('F01 F02 F05 J15 J18 G20 G21 B26 E12 P07 I01'.split())
with tempfile.TemporaryDirectory() as directory,sync_playwright() as pw:
    root=Path(directory)
    data=json.loads(subprocess.check_output([os.environ['PHP_BIN'],Path(__file__).with_suffix('.php'),root]))
    assert len(data)==17
    browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
    page=browser.new_page()
    page.route('**/*',lambda route:route.abort())
    page.set_default_timeout(2000)
    page.set_viewport_size(dict(width=360,height=800))
    for width,overflow in [(410,True),(360,False)]:
        page.set_content(f'<!DOCTYPE html><body style="margin:0"><main style="width:{width}px">test</main>')
        assert page.evaluate('document.documentElement.scrollWidth > window.innerWidth')==overflow
    checks=0
    for lang,(heading,*states) in labels.items():
        seen=set()
        for case,factors in data.items():
            if not factors:
                continue
            pdf=root/f'{case}-{lang}.pdf'
            text=subprocess.check_output(['pdftotext','-raw',pdf,'-'],text=True)
            text=re.sub(r'(?m)^(?:Page|Страница|Сторінка) \d+ / \d+\n\fAIVisiory\.com\n','',text)
            page.set_content(pdf.with_suffix('.html').read_text())
            for code,(status,expected) in factors.items():
                seen.add(code)
                card=page.locator('.evidence-item').filter(has=page.get_by_role('heading',name=code,exact=True))
                for width in (360,1366):
                    page.set_viewport_size(dict(width=width,height=800))
                    toggle=card.locator('summary')
                    toggle.press('Enter')
                    assert card.locator('pre').is_visible()
                    values=json.loads(card.locator('pre').inner_text())
                    assert all(k in values and values[k]==v for k,v in expected.items()),(case,code)
                    toggle.press('Enter')
                block=re.split(r'(?m)^[A-P]\d\d — ',text.split(code+' — ',1)[1])[0]
                word=states[['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'].index(status)]
                assert word in block.splitlines()[0],(code,word,block[:80])
                limit=card.locator('.factor-limitation').inner_text()
                assert len(limit)>40 and flat(limit) in flat(block),(case,code,lang,limit)
                title=f'{heading} · {code}'
                hint=page.locator('.supplemental-evidence').filter(has=page.get_by_role('heading',name=title,exact=True))
                assert hint.count()==1,(case,lang,title)
                advice=hint.locator('p').inner_text()
                assert len(advice)>40 and flat(advice) in flat(text) and title in text,(case,lang,code)
                if lang!='en':
                    assert re.search('[а-яіїє]{4}',advice)
                checks+=1
        assert seen==codes
    browser.close()
    files=sorted(root.glob('*.pdf'))
    jobs=json.loads(subprocess.check_output([os.environ['VERAPDF_BIN'],'-f','ua1','--format','json',*files]))['report']['jobs']
    assert len(jobs)==len(files)==39 and all(j['validationResult'][0]['compliant'] for j in jobs)
    print(json.dumps(dict(cases=data,checks=checks,pdf_ua1=len(files),languages=list(labels),widths=[360,1366],replay_revocation='PASS')))
