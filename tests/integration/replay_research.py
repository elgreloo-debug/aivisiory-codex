"""Reproduce reviewed UI evidence on Linux. No existing DB or API credentials needed."""
import argparse
import json
import os
from pathlib import Path
import secrets
import shlex
import socket
import subprocess as sp
import sys
import tempfile
import time

from disposable_pitr import DB, environment, php, server, sql

ROOT = Path(__file__).resolve().parents[2]
ENGINES = ('chromium', 'webkit', 'firefox')


def run(command, env, expected):
    output = sp.check_output(command, env=env, text=True, timeout=420)
    print(output, end='', flush=True)
    if output.splitlines() != expected:
        raise RuntimeError(f'Output differs from reviewed evidence for {command[-1]}')


def integration(sock, name, expected, large=False):
    with tempfile.TemporaryDirectory() as tmp, socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
        probe.close()
        wrapper = Path(tmp) / 'php-test'
        sessions = 'session.save_path=' + tmp
        wrapper.write_text('#!/bin/sh\nexec php -d ' + shlex.quote(sessions) + ' "$@"\n')
        wrapper.chmod(0o700)
        env = environment(sock)
        env.update(PUBLIC_TEST_PORT=str(port), PHP_BIN=str(wrapper),
                   AIVISIORY_RATE_SECRET=secrets.token_hex(32),
                   AIVISIORY_LARGE_DATASET_ENABLED='YES' if large else 'NO')
        cmd = [str(wrapper), '-S', f'127.0.0.1:{port}', '-t', 'public', 'scripts/dev_router.php']
        with sp.Popen(cmd, env=env, stderr=sp.DEVNULL) as web:
            try:
                for _ in range(100):
                    if web.poll() is not None:
                        raise RuntimeError('Local PHP server exited')
                    try:
                        with socket.create_connection(('127.0.0.1', port), timeout=1):
                            break
                    except OSError:
                        time.sleep(.05)
                else:
                    raise RuntimeError('Local PHP startup timed out')
                run([sys.executable, '-B', 'tests/integration/' + name + '.py'], env, expected)
            finally:
                web.terminate()


def replay(engine, review):
    os.environ['UI_ENGINE'] = engine
    for test, expected in [
        ('local_research', review['local_search']['browser_' + engine]),
        ('project_audit', review['audit_template'][engine.title().replace('Webkit','WebKit')]),
        ('audit_quality', review['browser'][engine.title().replace('Webkit','WebKit')]),
    ]:
        run(['node', f'tests/browser_{test}.cjs'], os.environ, expected)
    with tempfile.TemporaryDirectory() as tmp, server(Path(tmp) / 'db', 121) as sock:
        sql(sock, 'CREATE DATABASE ' + DB + ' CHARACTER SET utf8mb4')
        php(sock, 'scripts/migrate.php', '--apply')
        switch = review['project_switch']
        integration(sock, 'project_switch', switch[engine])
        integration(sock, 'catalog_saved', review['saved_catalog'][engine])
        routes = review['customer_routes'][engine]
        integration(sock, 'customer_routes', routes['NO'])
        integration(sock, 'customer_routes', routes['YES'], large=True)
        if engine == 'chromium':
            integration(sock, 'catalog_revocation', review['catalog_revocation'])
            integration(sock, 'research_csv', review['csv'])


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--engine', choices=ENGINES)
    args = parser.parse_args()
    os.chdir(ROOT)
    with tempfile.TemporaryDirectory() as home:
        allowed = {'PATH', 'LANG', 'NODE_PATH', 'PYTHONPATH', 'PLAYWRIGHT_BROWSERS_PATH',
                   'PLAYWRIGHT_SKIP_VALIDATE_HOST_REQUIREMENTS', 'LD_LIBRARY_PATH',
                   'CHROME_BIN', 'PHPRC', 'LOCAL_MYSQL_BASE', 'PHP_INI_SCAN_DIR'}
        for key in set(os.environ) - allowed:
            del os.environ[key]
        os.environ.update(HOME=home, TMPDIR=home, XDG_CACHE_HOME=home)
        for directory in ['Desktop', 'Documents', 'Downloads', '.config']:
            (Path(home) / directory).mkdir()
        os.environ['AXE_SCRIPT'] = sp.check_output(
            ['node', '-p', "require.resolve('axe-core/axe.min.js')"], text=True).strip()
        sp.run([sys.executable, '-B', 'tests/research_offline_gate.py'], check=True)
        review = json.loads(Path('verification/research-offline-local/review.json').read_text())
        for engine in ([args.engine] if args.engine else ENGINES):
            replay(engine, review)
