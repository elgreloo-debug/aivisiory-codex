"""Повторная проверка кабинета в Linux на изолированной MySQL без ключей поставщиков."""
import argparse
import json
import os
from pathlib import Path
import subprocess as sp
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'tests'))
from research_offline_gate import PROOF, catalog

ENGINES = ('chromium', 'webkit', 'firefox')


def compare(name, rows, expected):
    if rows != expected:
        raise RuntimeError(f'Результат {name} отличается от протокола, строк {len(rows)} вместо {len(expected)}')


def profile(name, expected):
    output = sp.check_output(['php', 'scripts/local_ci.php', name], text=True)
    print(output, end='', flush=True)
    first = output.splitlines()[0]
    if not first.startswith(f'LOCAL {name} PHP ') or ' logs ' not in first:
        raise RuntimeError('Не найден журнал ' + name)
    folder = Path(first.split(' logs ', 1)[1])
    if folder.parent != Path(os.environ['TMPDIR']) or not folder.name.startswith('aiv-ci-'):
        raise RuntimeError('Неожиданный путь журнала ' + name)
    rows = (folder / 'tests.log').read_text(encoding='utf-8').splitlines()
    compare(name, [line for line in rows if line.startswith('PASS ')], expected)


def replay(engine, review):
    os.environ['UI_ENGINE'] = engine
    label = engine.title().replace('Webkit', 'WebKit')
    for test, expected in [
        ('local_research', review['local_search']['browser_' + engine]),
        ('project_audit', review['audit_guest'][label]),
        ('audit_quality', review['browser'][label]),
        ('discovery', review['discovery'][engine]),
    ]:
        output = sp.check_output(['node', f'tests/browser_{test}.cjs'], text=True, timeout=1200)
        print(output, end='', flush=True)
        compare(test, output.splitlines(), expected)
    routes = review['customer_routes'][engine]
    expected = routes['NO'] + routes['YES'] + review['project_switch'][engine] + review['audit_template'][label]
    if engine == 'chromium':
        expected += review['catalog_revocation'] + review['csv']
    profile('research-evidence-' + engine, expected)
    saved = json.loads(catalog.PROOF.read_text(encoding='utf-8'))
    profile('catalog-saved-' + engine, saved['saved_catalog'][engine] + saved['keyboard_language'][engine])
    profile('catalog-desktop-' + engine, saved['desktop_catalog'][engine])


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--engine', choices=ENGINES)
    args = parser.parse_args()
    os.chdir(ROOT)
    with tempfile.TemporaryDirectory() as home:
        allowed = {'PATH', 'LANG', 'NODE_PATH', 'PYTHONPATH', 'PLAYWRIGHT_BROWSERS_PATH',
                   'PLAYWRIGHT_SKIP_VALIDATE_HOST_REQUIREMENTS', 'LD_LIBRARY_PATH',
                   'MOZ_HEADLESS', 'CHROME_BIN', 'PHPRC', 'LOCAL_MYSQL_BASE', 'LOCAL_MYSQLD', 'PHP_INI_SCAN_DIR'}
        for key in set(os.environ) - allowed:
            del os.environ[key]
        os.environ.update(LOCAL_MYSQL_TRANSPORT='loopback', HOME=home, TMPDIR=home, XDG_CACHE_HOME=home)
        for directory in ['Desktop', 'Documents', 'Downloads', '.config']:
            (Path(home) / directory).mkdir()
        os.environ['AXE_SCRIPT'] = sp.check_output(
            ['node', '-p', "require.resolve('axe-core/axe.min.js')"], text=True).strip()
        sp.run([sys.executable, '-B', 'tests/research_offline_gate.py'], check=True)
        review = json.loads(PROOF.read_text(encoding='utf-8'))
        for engine in ([args.engine] if args.engine else ENGINES):
            replay(engine, review)
