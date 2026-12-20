"""Exercise both .htaccess files on loopback with harmless handler markers."""
import json
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
from urllib.error import HTTPError
from urllib.request import build_opener, ProxyHandler

ROOT = Path(__file__).resolve().parents[1]
routes = json.loads((ROOT/'config/app_clean_routes_v119.json').read_text())['routes']
client = build_opener(ProxyHandler({}))


def exercise(directory, project):
    root = Path(directory)
    mount = root/'mount'
    public = mount/'public' if project else mount
    for handler in [r['script'] for r in routes]+['public/router.php','public/assets/test.js']:
        target = public/handler.removeprefix('public/')
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(handler)
    shutil.copyfile((ROOT if project else ROOT/'public')/'.htaccess', mount/'.htaccess')
    (mount/'private.json').write_text('forbidden')
    (mount/'unlisted.txt').write_text('forbidden')
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        port = sock.getsockname()[1]
    conf = root/'apache.conf'
    modules = ['mpm_event','authz_core','alias','rewrite','dir']
    conf.write_text(''.join(f'LoadModule {m}_module /usr/lib/apache2/modules/mod_{m}.so\n' for m in modules)+f"""
ServerRoot "{root}"
ServerName localhost
PidFile "{root}/httpd.pid"
ErrorLog "{root}/error.log"
Listen 127.0.0.1:{port}
DocumentRoot "{root}"
Alias /aivisiory/ "{mount}/"
<Directory "{root}">
    Require all denied
</Directory>
<Directory "{mount}">
    Options FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
""")
    def expect(path, status, body=None):
        try:
            with client.open(f'http://127.0.0.1:{port}/aivisiory/'+path, timeout=4) as response:
                actual, data = response.status, response.read().decode()
        except HTTPError as error:
            actual, data = error.code, ''
        if actual != status or (body is not None and data != body):
            raise AssertionError((project,path,status,actual,body,data[:80]))
    server = subprocess.Popen(['/usr/sbin/apache2','-f',str(conf),'-DFOREGROUND'])
    try:
        for _ in range(100):
            if server.poll() is not None:
                raise RuntimeError('Apache failed to start')
            try:
                with socket.create_connection(('127.0.0.1',port),timeout=.2):
                    break
            except OSError:
                time.sleep(.05)
        for row in routes:
            sample = row['path'][1:].replace('{id}','123').replace('{dataset}','example_1')
            expect(sample,200,row['script'])
        expect('assets/test.js',200,'public/assets/test.js')
        expect('en/pricing',200,'public/router.php')
        for path in ['private.json','unlisted.txt','.htaccess','login.php','public/login.php']:
            expect(path,403)
        print('PASS',len(routes),'Apache routes and protected files', 'project' if project else 'public')
    except Exception:
        if (root/'error.log').exists():
            print((root/'error.log').read_text()[-850:])
        raise
    finally:
        server.terminate()
        server.wait(timeout=10)


if __name__ == '__main__':
    for project in (True,False):
        with tempfile.TemporaryDirectory() as directory:
            exercise(directory,project)
