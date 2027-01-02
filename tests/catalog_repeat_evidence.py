"""Проверка полноты протокола повторных запусков без обращения к серверу."""
from hashlib import sha256
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PROOF = ROOT / 'verification/catalog-repeat-6a2b72db/results.json'
ENGINES = ('chromium', 'firefox', 'webkit')
FILES = """
scripts/catalog_repeat_ui.php scripts/disposable_mysql.php scripts/dev_router.php
tests/catalog_repeat_evidence.py tests/integration/catalog_repeat_ui.py tests/integration/catalog_saved.php
tests/fixtures/service_inputs_v276.json tests/support/LargeDatasetFixture.php
config/services.json public/analysis_workspace.php public/api/local_reports.php
public/assets/js/vision.js public/assets/js/service-pages.js
public/assets/js/pending-request.js public/assets/js/service-workbench.js public/assets/css/analysis-workspace.css
public/assets/css/approved-workspace-v813.css src/Security.php src/Db.php
""".split()


def fingerprints():
    files = set(FILES)
    files.update(str(p.relative_to(ROOT)) for p in (ROOT / 'src/ServiceWorkbench').glob('*.php'))
    return {name: sha256((ROOT / name).read_bytes()).hexdigest() for name in sorted(files)}


class ChangedSources(ValueError):
    pass


def validate(record):
    base = record.get('base') if isinstance(record, dict) else None
    if (not isinstance(base, str) or not re.fullmatch('[0-9a-f]{40}', base)
            or PROOF.parent.name != 'catalog-repeat-' + base[:8]):
        raise ValueError('Не совпадает версия протокола повторного запуска')
    if record['synthetic'] is not True or record['production'] is not False:
        raise ValueError('Не совпадают условия запуска')
    current = fingerprints()
    saved = record['sha256']
    if not isinstance(saved, dict) or not isinstance(record['runs'], dict):
        raise ValueError('Повреждена структура протокола повторного запуска')
    if saved != current:
        changed = sorted(name for name in current if saved.get(name) != current[name])
        removed = len(set(saved) - set(current))
        raise ChangedSources(f'Изменены файлы проверки ({len(changed)}), исключены ({removed}). '
                             + ', '.join(changed))
    services = [row['id'] for row in json.loads((ROOT / 'config/services.json').read_text())]
    if len(set(services)) != 35 or len(services) != 35 or set(record['runs']) != set(ENGINES):
        raise ValueError('Неполный список браузеров или сервисов')
    for engine in ENGINES:
        expected = [
            f'PASS {engine} {lang} {width} {service} 201 201 200'
            for lang in ('ru', 'ua', 'en') for width in (360, 1366) for service in services
        ]
        if record['runs'][engine] != expected:
            raise ValueError('Неполная проверка повторного запуска в ' + engine)


if __name__ == '__main__':
    validate(json.loads(PROOF.read_text(encoding='utf-8')))
    print('PASS Сверены 630 записей и контрольные суммы. Браузеры повторно не запускались.')
