"""Loopback Apache + isolated MySQL. Share PHP session directory with the CLI fixture."""
import json, os, subprocess, re
from pathlib import Path
from playwright.sync_api import sync_playwright

if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or any(os.environ.get(k)!='YES' for k in (
    'AIVISIORY_DISPOSABLE_DB','AIVISIORY_PILOT_LIMITS','AIVISIORY_LARGE_DATASET_ENABLED')):
    raise RuntimeError('Disposable pilot required')
from local_browser_fixture import fixture
send=r"""async ([route,csrf,project_id,n,bytes])=>{
 const first='date,query,url,clicks,impressions,position\n';
 const size=bytes-first.length;
 const rows=Array.from({length:n},(_,i)=>{
  const prefix='2026-10-20,probe,https://large.example/'+i+'/';
  const tail=',1,2,3\n';
  const length=Math.floor(size/n)+(i<size%n?1:0);
  return prefix+'a'.repeat(Math.max(0,length-prefix.length-tail.length))+tail;
 });
 const file=new TextEncoder().encode(first+rows.join(''));
 const hex=b=>Array.from(new Uint8Array(b),x=>x.toString(16).padStart(2,'0')).join('');
 const sha256=hex(await crypto.subtle.digest('SHA-256',file));
 const header={csrf,project_id,service:'gsc',metadata:{start:'2026-10-01',end:'2026-10-31'},
  request_key:hex(crypto.getRandomValues(new Uint8Array(16))),format:'csv',sha256};
 const start=performance.now();
 const response=await fetch('/aivisiory/api/'+route+'?lang=ua',{method:'POST',
  body:new Blob([JSON.stringify(header)+'\n',file],{type:'application/vnd.aivisiory.source'}),
  signal:AbortSignal.timeout(60000)});
 const data=await response.json();
 return [response.status,data.error,data.result?.state,data.source_file?.sha256===sha256,
         file.length,Math.round(performance.now()-start)];
}"""
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
log=Path(os.environ['AIVISIORY_TEST_APACHE_ERROR_LOG']) if 'AIVISIORY_TEST_APACHE_ERROR_LOG' in os.environ else None
offset=log.stat().st_size if log else 0
with subprocess.Popen([os.environ['PHP_BIN'],'-r',fixture],stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE,text=True) as proc:
    def counts():
        proc.stdin.write('count\n')
        proc.stdin.flush()
        return json.loads(proc.stdout.readline())
    sid,token,project=json.loads(proc.stdout.readline())
    with sync_playwright() as pw:
        b=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        p=b.new_page()
        p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
        p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
        p.goto(base+'/robots.txt')
        for route in ('batch-imports','large-datasets'):
            for n,size in [(10000,2**24),(10001,0),(10000,2**24+1)]:
                before=counts()
                result=p.evaluate(send,[route,token,project,n,size])
                print(route,n,result,before,counts(),flush=True)
                status,error,state,digest,actual,ms=result
                assert ms<=60000 and (not size or actual==size)
                if n==10000 and size==2**24:
                    assert status==200 and state=='COMPLETED' and digest and counts()!=before
                else:
                    assert status==422 and error==('PILOT_ROW_LIMIT' if n>10000 else 'PILOT_SOURCE_FILE_LIMIT')
                    assert counts()==before
        b.close()
    proc.stdin.close()
    assert proc.wait(timeout=30)==0

if log:
    with log.open('rb') as stream:
        stream.seek(offset)
        records=re.findall(rb'IMPORT_BUDGET (\w+).php (\d+) 128M YES 60 (\d+)',stream.read())
    for name in (b'batch_imports',b'large_datasets'):
        rows=[(int(code),int(peak)) for route,code,peak in records if route==name]
        assert [code for code,_ in rows]==[200,422,422],rows
        assert all(0<peak<=128*1024**2 for _,peak in rows)
        print(name.decode(),'peak_bytes',max(peak for _,peak in rows))
