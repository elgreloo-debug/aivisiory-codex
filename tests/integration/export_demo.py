"""Build offline HTML entry pages from the public, synthetic cabinet without a database."""
import argparse
import base64
import html
import os
import re
import subprocess
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED

from playwright.sync_api import sync_playwright


def bundle():
    markup = subprocess.check_output(['php', 'src/Dashboard/DesignDemo.php']).decode()
    markup = re.sub('<link rel="(?:icon|preload)".*?>', '', markup)
    styles = re.findall('<link rel="stylesheet" href="/aivisiory/(.*?)">', markup)
    scripts = re.findall('<script defer src="/aivisiory/(.*?)"></script>', markup)
    markup = re.sub('<link rel="stylesheet".*?>|<script defer .*?</script>', '', markup)
    css = '\n'.join((Path('public') / name).read_text() for name in styles)
    for font in Path('public/assets/fonts/inter').glob('*.woff2'):
        encoded = base64.b64encode(font.read_bytes()).decode()
        css = css.replace('../fonts/inter/' + font.name, 'data:font/woff2;base64,' + encoded)
    js = '\n;\n'.join((Path('public') / name).read_text() for name in scripts)
    assert '</script' not in js.lower() and '</style' not in css.lower()
    return markup, css, js


def export(destination):
    shell, css, js = bundle()
    single = shell.replace('</head>', '<style>'+css+'</style></head>').replace('</body>', '<script>'+js+'</script></body>')
    shared = shell.replace('</head>', '<link rel="stylesheet" href="workspace.css"></head>').replace('</body>', '<script src="workspace.js"></script></body>')
    with sync_playwright() as pw, ZipFile(destination, 'w', compression=ZIP_DEFLATED) as archive:
        browser = pw.chromium.launch(executable_path=os.getenv('CHROME_BIN','/usr/bin/chromium'))
        page = browser.new_page()
        page.set_default_timeout(4000)
        errors = []
        page.on('pageerror', lambda exc: errors.append(str(exc)))
        page.route('**/*', lambda route: route.fulfill(content_type='text/html', body=single))
        page.goto('https://cabinet.example/')
        page.wait_for_selector('#latest')
        page.goto('https://cabinet.example/#search')
        page.wait_for_selector('.catalog a')
        routes = page.eval_on_selector_all('.catalog a', 'links=>links.map(a=>a.hash.slice(1))')
        assert len(set(routes)) == len(routes) and len(routes) >= 80
        archive.writestr('AIVisiory.html', single)
        archive.writestr('pages/workspace.js', js)
        archive.writestr('pages/workspace.css', css)
        archive.write('public/assets/fonts/inter/OFL.txt','Inter-OFL.txt')
        index = []
        for key in routes:
            assert re.fullmatch('[a-z0-9-]+',key)
            page.evaluate('id=>location.hash=id',key)
            page.wait_for_function('id=>document.querySelector("main").dataset.screen===id',arg=key)
            assert not errors,errors
            title = html.escape(page.locator('h1').inner_text())
            content = page.locator('main').evaluate('el=>el.outerHTML')
            entry = shared.replace('<body class="design-demo">',f'<body class="design-demo" data-demo-page="{key}">')
            entry = re.sub('<main>.*?</main>',lambda _:content,entry,flags=re.S)
            entry = re.sub('<title>.*?</title>',lambda _:'<title>'+title+'</title>',entry)
            archive.writestr(f'pages/{key}.html',entry)
            index.append(f'<li><a href="pages/{key}.html">{title}</a></li>')
        archive.writestr('index.html','<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>AIVisiory</title><style>body{font:17px/1.6 system-ui;margin:4vw}li{break-inside:avoid}ul{columns:290px}a{color:#4727ac}</style><h1>AIVisiory</h1><a href="AIVisiory.html">Открыть кабинет с демоданными</a><ul>'+''.join(index)+'</ul></html>')
        browser.close()
    with ZipFile(destination) as verify:
        assert verify.testzip() is None
    print(f'PASS {len(routes)} HTML screens, standalone cabinet and index')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('archive', type=Path)
    export(parser.parse_args().archive)
