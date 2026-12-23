"""Serve synthetic report fragments only on loopback to Apple Simulator Safari."""
import json
import os
import pathlib
import shutil
import subprocess
import tempfile
import time
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from threading import Event, Thread

assets = pathlib.Path('public/assets')
cases = {lang: {} for lang in ('ru', 'uk', 'en')}
for line in subprocess.check_output(['php', 'tests/service_render_matrix.php', '--html-fixtures']).splitlines():
    lang, mode, fragment = json.loads(line)
    cases[lang][mode] = fragment
if any(len(group) != 39 for group in cases.values()):
    raise RuntimeError('Incomplete fixture set')


def run(folder):
    shutil.copytree(assets / 'fonts/inter', folder / 'fonts/inter')
    for name in ('analysis-workspace', 'project-audit', 'approved-workspace-v813', 'cabinet', 'vision'):
        shutil.copy(assets / 'css' / (name + '.css'), folder)
    shutil.copy(assets / 'js/vision.js', folder)
    shutil.copy('tests/integration/safari_reports.js', folder)
    for lang, group in cases.items():
        (folder / (lang + '.json')).write_text(json.dumps(group))
        (folder / (lang + '.html')).write_text(f"""<!doctype html><html lang="{lang}">
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>AIVisiory test</title>
<link rel="stylesheet" href="analysis-workspace.css"><link rel="stylesheet" href="project-audit.css">
<link rel="stylesheet" href="approved-workspace-v813.css"><link rel="stylesheet" href="cabinet.css">
<link rel="stylesheet" href="vision.css">
<body class="analysis-client"><main><section class="panel" id="service-workbench">
<div id="service-filter" hidden><select name="service" aria-label="Report"></select></div>
<div id="service-content"></div></section></main>
<script src="vision.js"></script><script src="safari_reports.js"></script></body></html>""")

    class Handler(SimpleHTTPRequestHandler):
        def __init__(self, *args):
            super().__init__(*args, directory=str(folder))

        def do_GET(self):
            super().do_GET()
            if self.path == f'/{lang}.json':
                loaded.set()

        def do_POST(self):
            if self.path != '/result' or not 0 < int(self.headers.get('Content-Length', 0)) <= 4096:
                self.send_error(400)
                return
            result = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
            print(self.headers.get('User-Agent'), result, flush=True)
            self.send_response(204)
            self.end_headers()
            results.append(result)

    with ThreadingHTTPServer(('127.0.0.1', 0), Handler) as server:
        Thread(target=server.serve_forever, daemon=True).start()
        for lang in cases:
            loaded = Event()
            results = []
            url = f'http://127.0.0.1:{server.server_port}/{lang}.html'
            subprocess.run(['xcrun', 'simctl', 'openurl', os.environ['DEVICE_ID'], url], check=True)
            # Safari's first cold start can consume the entire report timeout.
            if not loaded.wait(240):
                raise RuntimeError(f'{lang} Safari did not load report data')
            deadline = time.monotonic() + 180
            while not results and time.monotonic() < deadline:
                time.sleep(.25)
            if not results or results[0] != [lang, 39, []]:
                raise RuntimeError(f'{lang} incomplete or failed: {results}')
        print('PASS Safari 117 synthetic reports')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp:
        run(pathlib.Path(tmp))
