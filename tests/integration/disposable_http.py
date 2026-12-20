"""Private loopback server with sessions scoped to one synthetic test run."""
import os
import socket
import subprocess
import tempfile
import time


def serve(run):
    if os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
        raise RuntimeError('Disposable environment required')
    with tempfile.TemporaryDirectory() as directory:
        php=['php','-d','session.save_path='+directory]
        with socket.socket() as sock:
            sock.bind(('127.0.0.1',0))
            port=sock.getsockname()[1]
        with subprocess.Popen(php+['-S',f'127.0.0.1:{port}','-t','public'],stderr=subprocess.DEVNULL) as server:
            try:
                for attempt in range(100):
                    try:
                        with socket.create_connection(('127.0.0.1',port),timeout=1):
                            break
                    except OSError:
                        time.sleep(.05)
                if server.poll() is not None:
                    raise RuntimeError('Server failed to start')
                run(php,port)
            finally:
                server.terminate()
