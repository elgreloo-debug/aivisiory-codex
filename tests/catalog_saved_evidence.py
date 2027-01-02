"""Проверка сохранённого протокола. Браузеры и MySQL здесь не запускаются."""
import hashlib
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PROOF = ROOT / 'verification/research-offline-local/saved-00133dfc.json'
ENGINES = {'chromium', 'firefox', 'webkit'}
SOURCES = set("""
tests/integration/catalog_saved.php tests/integration/catalog_saved.py tests/integration/catalog_language.py
tests/support/LargeDatasetFixture.php tests/fixtures/service_inputs_v276.json config/services.json
src/ServiceWorkbench/Catalog.php src/ServiceWorkbench/Text.php src/ServiceWorkbench/Store.php
src/ServiceWorkbench/View.php src/ServiceWorkbench/Csv.php src/ServiceWorkbench/Pdf.php
public/api/local_reports.php public/analysis_workspace.php public/assets/js/vision.js public/assets/js/service-workbench.js
tests/catalog_pdf_matrix.py tests/support/catalog_pdf_matrix.php tests/catalog_locale_integrity.php
""".split())


def validate(proof):
    if proof['synthetic'] is not True or proof['production'] is not False or proof['viewport'] != [360, 800] or proof['desktop_viewport'] != [1366, 768]:
        raise ValueError('Изменены условия проверки')
    if set(proof['sources']) != SOURCES:
        raise ValueError('Изменён список проверяемых файлов')
    for name in sorted(SOURCES):
        if hashlib.sha256((ROOT / name).read_bytes()).hexdigest() != proof['sources'][name]:
            raise ValueError('Нужна повторная проверка после изменения ' + name)
    for group in ('saved_catalog', 'desktop_catalog', 'keyboard_language'):
        if set(proof[group]) != ENGINES:
            raise ValueError('Неполный список движков для ' + group)
    for engine in ENGINES:
        for group, size in [('saved_catalog', '360x800'), ('desktop_catalog', '1366x768')]:
            expected = [
                f'PASS {engine} {state} {lang} {size} 35 stored reports, project, title, links, axe and width'
                for state in ('demo', 'empty') for lang in ('en', 'ru', 'ua')
            ]
            if proof[group][engine] != expected:
                raise ValueError('Неполная проверка отчётов в ' + engine + ' ' + size)
        if proof['keyboard_language'][engine] != [
            f'PASS {engine} {i} reports EN → RU → UK → EN' for i in range(5, 36, 5)
        ]:
            raise ValueError('Неполная проверка смены языка в ' + engine)
    if proof['pdf_matrix'] != 'PASS 117 reports 324 pages 1164 fields':
        raise ValueError('Изменена проверка PDF')
    if proof['registry'] != 'PASS 35 main services, 39 tools, 117 titles, fixture parity and core dictionaries':
        raise ValueError('Изменена проверка словарей')


if __name__ == '__main__':
    validate(json.loads(PROOF.read_text(encoding='utf-8')))
    print('PASS Протокол полон, контрольные суммы выбранных файлов совпадают. Без перезапуска тестов.')
