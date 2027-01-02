"""Regression checks for evidence that looks successful but omits coverage."""
from copy import deepcopy
import json

from research_offline_gate import PROOF, verify


def reject(record, *path, value):
    global count
    count += 1
    altered = deepcopy(record)
    node = altered
    for key in path[:-1]:
        node = node[key]
    node[path[-1]] = value
    try:
        verify(altered)
    except SystemExit:
        return
    raise AssertionError(f'Accepted invalid evidence at {path}')


if __name__ == '__main__':
    count = 0
    reviewed = json.loads(PROOF.read_text(encoding='utf-8'))
    verify(reviewed)
    reject(reviewed, 'external_calls', value=1)
    reject(reviewed, 'external_calls', value=False)
    for source in ('src/Security.php', 'tests/integration/local_browser_fixture.py', 'scripts/local_ci.php'):
        reject(reviewed, 'sources', value={k: v for k, v in reviewed['sources'].items() if k != source})
    reject(reviewed, 'production_verified', value=True)
    reject(reviewed, 'php_flags', value='')
    reject(reviewed, 'sources', 'src/Research/Advice.php', value='0' * 64)
    reject(reviewed, 'local_search', 'services', value=list(range(44, 92)))
    reject(reviewed, 'offline_forms', 'filter_submissions', value=17)
    reject(reviewed, 'offline_forms', 'project_submissions', value=8)
    for engine in ('Chromium', 'Firefox', 'WebKit'):
        reject(reviewed, 'local_search', 'browser_' + engine.lower(), 0,
               value='PASS 49 services, 140 views, 320/1280 px ru')
        reject(reviewed, 'saved_catalog', engine.lower(), 2, value='PASS')
        reject(reviewed, 'saved_catalog', engine.lower(), 4, value=reviewed['saved_catalog'][engine.lower()][1])
        for label in ('project_switch', 'discovery'):
            for index in range(len(reviewed[label][engine.lower()])):
                reject(reviewed, label, engine.lower(), index, value='PASS')
        reject(reviewed, 'audit_template', engine, 0,
               value=reviewed['audit_template'][engine][0].replace('MySQL', 'offline'))
        reject(reviewed, 'browser', engine, 0,
               value=f'PASS project audit GA4 attribution, guidance {engine.lower()} ru')
        reject(reviewed, 'audit_guest', engine, value=reviewed['audit_template'][engine])
        reject(reviewed, 'audit_template', engine, 1, value='PASS')
        for mode in ('YES', 'NO'):
            reject(reviewed, 'customer_routes', engine.lower(), mode, 0, value='PASS')
    for index in range(4):
        reject(reviewed, 'catalog_revocation', index, value='PASS')
    for index in range(18):
        reject(reviewed, 'csv', index, value=reviewed['csv'][(index + 6) % 18])
    print(f'PASS {count} incomplete, stale or mislabeled records rejected')
