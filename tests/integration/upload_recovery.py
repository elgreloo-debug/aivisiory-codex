"""Loopback only. Interrupt a browser upload, then lose a successful reply and retry."""
import hashlib
import http.client
import json
import os
import socket
import subprocess
import tempfile
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES' and os.environ['AIVISIORY_ENV']=='test'
port=int(os.environ['PUBLIC_TEST_PORT'])
engine=os.environ['UI_ENGINE']
limit=16*1024*1024
rows=9600
attempts=[]
replies=[]


def write_csv(path):
    with path.open('wb') as f:
        f.write(b'date,query,url,clicks,impressions,position\n')
        for i in range(rows):
            prefix=f'2026-10-20,query{i},https://large.example/{i}/'.encode()
            suffix=b',1,2,3\n'
            end=limit*(i+1)//rows
            f.write(prefix+b'a'*(end-f.tell()-len(prefix)-len(suffix))+suffix)
    assert path.stat().st_size==limit


class Proxy(BaseHTTPRequestHandler):
    def log_message(self,*args):
        pass

    def do_GET(self):
        self.forward(False)

    def do_POST(self):
        self.forward(self.headers.get('Content-Type')=='application/vnd.aivisiory.source')

    def forward(self,upload):
        size=int(self.headers.get('Content-Length',0))
        conn=http.client.HTTPConnection('127.0.0.1',port,timeout=90)
        try:
            headers={k:v for k,v in self.headers.items() if k.lower() not in ('connection','content-length')}
            if upload:
                head=self.rfile.readline(32769)
                info=json.loads(head)
                attempts.append((info['request_key'],info['sha256'],size-len(head)))
                if len(attempts)==1:
                    # Cut both sockets after half the original bytes. No fabricated HTTP response.
                    headers['Content-Length']=str(size)
                    conn.request('POST',self.path,head+self.rfile.read(limit//2),headers)
                    self.connection.shutdown(socket.SHUT_RDWR)
                    return
                payload=self.rfile.read(size-len(head))
                assert hashlib.sha256(payload).hexdigest()==info['sha256']
                if len(attempts)==2:
                    head=head.rstrip(b'\n').ljust(32767,b' ')+b'\n'
                    assert len(head)+len(payload)==limit+32768
                body=head+payload
            else:
                body=self.rfile.read(size) if size else None
            conn.request(self.command,self.path,body,headers)
            response=conn.getresponse()
            result=response.read()
            if upload:
                msg=json.loads(result)
                print('HTTP',response.status,len(body),msg.get('error'),flush=True)
                replies.append((response.status,msg.get('result',{}).get('id')))
                if len(attempts)==2:
                    self.connection.shutdown(socket.SHUT_RDWR)
                    return
            self.send_response(response.status)
            self.send_header('Content-Security-Policy',"connect-src 'self'; form-action 'self'")
            for name,value in response.getheaders():
                if name.lower() not in ('connection','transfer-encoding','content-length'):
                    self.send_header(name,value)
            self.send_header('Content-Length',str(len(result)))
            self.end_headers()
            self.wfile.write(result)
        finally:
            conn.close()


def run(browser,base,tmp,fixture):
    sid,project=json.loads(fixture.stdout.readline())
    def counts():
        fixture.stdin.write('count\n')
        fixture.stdin.flush()
        return json.loads(fixture.stdout.readline())
    page=browser.new_page(viewport={'width':375,'height':740})
    page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
    page.set_default_timeout(15000)
    valid=tmp/'source.csv'
    write_csv(valid)
    too_big=tmp/'extra.csv'
    with too_big.open('wb') as f:
        f.truncate(limit+1)
    field=page.locator('#upload-file')
    begin=page.locator('#upload-begin')
    message=page.locator('#upload-error')
    for lang in ('en','ua','ru'):
        assert page.goto(f'{base}/aivisiory/large-datasets?project_id={project}&lang={lang}').ok
        cfg=json.loads(page.locator('#large-dataset-config').text_content())
        assert cfg['raw_source'] and cfg['source_file_bytes']==limit
        page.fill('#upload-start','2026-10-01')
        page.fill('#upload-end','2026-10-31')
        field.set_input_files(too_big)
        begin.click()
        expect(message).to_have_text(cfg['upload']['source_size'])
        expect(field).to_have_attribute('aria-invalid','true')
        expect(message).to_be_visible()
        assert field.evaluate('e=>e.files[0].size')==limit+1
        assert page.input_value('#upload-end')=='2026-10-31'
        assert page.input_value('#upload-start')=='2026-10-01' and not attempts
        print('PASS',lang,'file limit + 1',flush=True)
    field.set_input_files(valid)
    expected=[1,rows,rows,2*rows]
    for n in (1,2,3):
        begin.click()
        expect(begin).to_be_enabled(timeout=100000)
        print('attempt',n,len(attempts),flush=True)
        assert len(attempts)==n and attempts[-1]==attempts[0] and attempts[0][2]==limit
        assert counts()==([0]*4 if n==1 else expected)
        if n<3:
            expect(message).to_be_visible()
            assert message.inner_text() and field.evaluate('e=>e.files[0].size')==limit
            assert page.input_value('#upload-start')=='2026-10-01' and page.input_value('#upload-end')=='2026-10-31'
        else:
            expect(message).to_be_empty()
            expect(page.locator('#upload-status')).to_have_text(cfg['upload']['done'])
    assert len(replies)==2 and replies[0]==replies[1] and replies[0][0]==200 and replies[0][1]
    print('PASS',engine,browser.version,'half upload, full HTTP boundary, lost response, replay, 9600 rows',flush=True)


with tempfile.TemporaryDirectory() as tmp, ThreadingHTTPServer(('127.0.0.1',0),Proxy) as server:
    threading.Thread(target=server.serve_forever,daemon=True).start()
    with subprocess.Popen([os.environ['PHP_BIN'],'tests/integration/upload_recovery.php'],
                          stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as fixture:
        try:
            with sync_playwright() as pw:
                b=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
                run(b,'http://127.0.0.1:'+str(server.server_port),Path(tmp),fixture)
                b.close()
        finally:
            server.shutdown()
            fixture.stdin.close()
            assert fixture.wait(timeout=20)==0
