"""Disposable-DB only: delay a local TCP relay; never interrupt the shared MySQL."""
import os
import re
import select
import socket
import subprocess
import threading
import time

dsn = os.environ.get('AIVISIORY_DSN', '')
if os.environ.get('AIVISIORY_DISPOSABLE_DB') != 'YES' or 'dbname=aivisiory_integration_test;' not in dsn:
    raise SystemExit(77)
host = re.search(r'(?:mysql:|;)host=([^;]+)', dsn).group(1)
port_match = re.search(r';port=(\d+)', dsn)
port = int(port_match.group(1)) if port_match else 3306
listener = socket.socket()
listener.bind(('127.0.0.1', 0))
local_port = listener.getsockname()[1]
listener.settimeout(5)
errors = []

def relay():
    try:
        time.sleep(0.15)
        listener.listen(1)
        with listener.accept()[0] as client, socket.create_connection((host, port), timeout=3) as server:
            client.settimeout(3)
            while True:
                ready, _, _ = select.select([client, server], [], [], 5)
                if not ready:
                    raise TimeoutError()
                for source in ready:
                    chunk = source.recv(65536)
                    if not chunk:
                        return
                    (server if source is client else client).sendall(chunk)
    except Exception:
        errors.append('RELAY_FAILED')
    finally:
        listener.close()

env = dict(os.environ)
env['AIVISIORY_DSN'] = re.sub(r'host=[^;]+', 'host=127.0.0.1', dsn)
if port_match:
    env['AIVISIORY_DSN'] = re.sub(r'port=\d+', 'port='+str(local_port), env['AIVISIORY_DSN'])
else:
    env['AIVISIORY_DSN'] += ';port='+str(local_port)
thread = threading.Thread(target=relay, daemon=True)
thread.start()
result = subprocess.run(['php', 'scripts/db_ready.php'], env=env, capture_output=True, timeout=12)
thread.join(6)
assert result.returncode == 0 and result.stdout.strip() == b'DB_READY' and not errors and not thread.is_alive(), 'DELAYED_READINESS_FAILED'
print('PASS real delayed TCP/MySQL readiness through bounded retry; credentials not recorded')
