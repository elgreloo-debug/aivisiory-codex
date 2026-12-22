"""Eight isolated synthetic tenants on a disposable loopback PHP/MySQL server."""
import concurrent.futures
import http.client
import json
import os
import statistics
import subprocess
import time

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
port = int(os.environ['PUBLIC_TEST_PORT'])
clients = []
sessions = []
try:
    for _ in range(8):
        proc = subprocess.Popen([os.environ['PHP_BIN'], '-d', 'display_errors=stderr', 'tests/integration/customer_routes.php'],
                                env=dict(os.environ, AIV_GALLERY='1'), text=True,
                                stdin=subprocess.PIPE, stdout=subprocess.PIPE)
        clients.append(proc)
        sessions.append(json.loads(proc.stdout.readline()))

    def visit(index):
        (session, _), project, *_ = sessions[index % len(sessions)]
        foreign = index % 5 == 0
        target = sessions[(index + 1) % len(sessions)][1] if foreign else project
        conn = http.client.HTTPConnection('127.0.0.1', port, timeout=15)
        start = time.perf_counter()
        try:
            conn.request('GET', f'/aivisiory/dashboard?project_id={target}&lang=ru',
                         headers={'Cookie': 'PHPSESSID=' + session})
            result = conn.getresponse()
            body = result.read()
            if foreign:
                assert result.status in (403,404) and b'large.example' not in body, result.status
            else:
                assert result.status == 200 and b'v-today' in body and b'large.example' in body
                assert b'Fatal error' not in body and b'Warning:' not in body
            return (time.perf_counter()-start)*1000,foreign
        finally:
            conn.close()

    with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
        checks = list(pool.map(visit,range(160)))
    times = [ms for ms,foreign in checks if not foreign]
    print('PASS 8 tenants, 128 dashboards, 32 foreign project refusals, median %.1f ms, p95 %.1f ms' %
          (statistics.median(times),statistics.quantiles(times,n=100,method='inclusive')[94]))
finally:
    for proc in clients:
        proc.stdin.close()
        proc.wait(timeout=20)
    codes = [proc.returncode for proc in clients]
    assert not any(codes), codes
