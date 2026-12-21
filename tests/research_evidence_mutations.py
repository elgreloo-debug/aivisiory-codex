"""Regression checks for evidence that looks successful but omits coverage."""
from copy import deepcopy
import json

from research_offline_gate import ROOT, verify


def reject(record, *path, value):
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
    reviewed = json.loads((ROOT / 'verification/research-offline-local/review.json').read_text())
    verify(reviewed)
    reject(reviewed, 'external_calls', value=1)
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
        reject(reviewed, 'project_switch', engine.lower(), 3, value='PASS')
        reject(reviewed, 'browser', engine, 0,
               value=f'PASS project audit GA4 attribution, guidance {engine.lower()} ru')
        reject(reviewed, 'audit_template', engine, 1, value='PASS')
        for mode in ('YES', 'NO'):
            reject(reviewed, 'customer_routes', engine.lower(), mode, 0, value='PASS')
    for index in range(2):
        reject(reviewed, 'catalog_revocation', index, value='PASS')
    for index in range(18):
        reject(reviewed, 'csv', index, value=reviewed['csv'][(index + 6) % 18])
    print('PASS 51 incomplete, stale or mislabeled records rejected')
