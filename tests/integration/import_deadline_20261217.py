"""Hold an isolated session lock before the import body is read, then check recovery."""
import http.client
import os
import subprocess
import time
from pathlib import Path

if not __debug__ or os.environ.get('AIVISIORY_ENV') != 'test' or os.environ.get('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Isolated test only')
watch = Path('/run/aivisiory-http-deadlines')
assert watch.is_dir() and not list(watch.glob('request-*'))
port = int(os.environ['PUBLIC_TEST_PORT'])
hold = '''session_start();echo session_id().PHP_EOL;flush();fgets(STDIN);session_destroy();'''
with subprocess.Popen([os.environ['PHP_BIN'],'-r',hold], stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as lock:
    sid = lock.stdout.readline().strip()
    assert sid
    conn = http.client.HTTPConnection('127.0.0.1',port,timeout=68)
    start = time.monotonic()
    try:
        conn.request('POST','/aivisiory/api/batch-imports',body='{}',
                     headers={'Cookie':'PHPSESSID='+sid,'Content-Type':'application/json'})
        time.sleep(1)
        assert len(list(watch.glob('request-*')))==1
        response=conn.getresponse()
        raise AssertionError(response.status)
    except (http.client.RemoteDisconnected,ConnectionResetError):
        elapsed=time.monotonic()-start
        assert 59<=elapsed<=62,elapsed
        print('deadline_seconds_observed',round(elapsed,3))
    finally:
        conn.close()
        lock.stdin.close()
    assert lock.wait(timeout=5)==0
time.sleep(.5)
assert not list(watch.glob('request-*'))
conn=http.client.HTTPConnection('127.0.0.1',port,timeout=5)
conn.request('GET','/aivisiory/api/batch-imports')
assert conn.getresponse().status==401
conn.close()
print('PASS cleanup and anonymous denial after timeout')
