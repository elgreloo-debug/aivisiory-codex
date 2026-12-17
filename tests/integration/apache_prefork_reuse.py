"""Run against the local pilot Apache port with its four-worker prefork overlay.

Usage: python3 tests/integration/apache_prefork_reuse.py PORT
Keep the clients alive after their reads. Idle connections must not occupy
all four PHP workers when the next workspace asset is requested.
"""
import argparse
from contextlib import ExitStack
from http.client import HTTPConnection


def check(port):
    with ExitStack() as clients:
        for index in range(5):
            client = HTTPConnection('127.0.0.1', port, timeout=5)
            clients.callback(client.close)
            client.request('GET', '/aivisiory/assets/js/pending-request.js',
                           headers={'Connection': 'keep-alive'})
            with client.getresponse() as response:
                body = response.read()
                if response.status != 200 or b'AIVPendingRequests' not in body:
                    raise RuntimeError(f'Unexpected asset response {response.status}')
                if not response.will_close:
                    raise RuntimeError(f'Idle connection {index + 1} can retain a prefork worker')
    print('PASS five workspace asset requests released their connections')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('port', type=int)
    args = parser.parse_args()
    if not 1024 <= args.port <= 65535:
        parser.error('Use a local unprivileged test port')
    check(args.port)
