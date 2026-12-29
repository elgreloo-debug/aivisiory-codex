#!/usr/bin/env python3
"""Read-only coverage audit. Observed evidence is never equivalent to certification."""
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BASE = ROOT / 'verification/v307/implementation_backlog.json'
SOURCE = ROOT / 'src/Seo/FactorEvidence.php'
BASELINE = ROOT / 'verification/v312/factor_service_coverage.json'
OUT = ROOT / 'audit/current'

def build(backlog, php):
    factors = backlog['factors']
    services = backlog['services']
    ids = [f['id'] for f in factors]
    if len(ids) != 349 or len(set(ids)) != 349:
        raise ValueError('FACTOR_REGISTRY_INCOMPLETE_OR_DUPLICATED')
    if len(services) != 35:
        raise ValueError('SERVICE_REGISTRY_INCOMPLETE')
    evidence_ids = re.findall(r"\$add\('([A-Z]\d{2})'\s*,", php)
    duplicates = {key for key in evidence_ids if evidence_ids.count(key) > 1}
    # A24 has three mutually exclusive JSON-LD branches (conflict / diagnostic / fallback).
    if duplicates - {'A24'} or evidence_ids.count('A24') > 3:
        raise ValueError('DUPLICATE_EVIDENCE_ID')
    unknown = sorted(set(evidence_ids) - set(ids))
    if unknown:
        raise ValueError('UNKNOWN_EVIDENCE_ID:' + ','.join(unknown))
    bad_links = sorted({s for f in factors for s in f['services'] if s not in services})
    if bad_links:
        raise ValueError('UNKNOWN_SERVICE:' + ','.join(bad_links))
    observed = set(evidence_ids)
    factor_rows = [{
        'id': f['id'], 'name': f['factor'], 'services': f['services'],
        'baseline_status': f['baseline_status'],
        'local_html_evidence': f['id'] in observed,
        'certified': False,
        'remaining': 'Requires factor-specific algorithm/source validation, functional tests, report UI and Work integration certification.'
    } for f in factors]
    service_rows = [{
        'id': key, 'name': svc['title_ru'],
        'mapped_factors': sum(key in f['services'] for f in factors),
        'factors_with_local_html_evidence': sum(key in f['services'] and f['id'] in observed for f in factors),
        'certified': False,
        'required_gates': svc['required'],
    } for key, svc in services.items()]
    return {
        'schema': 'aivisiory-coverage-audit-v312',
        'basis': 'v307 canonical backlog + actual FactorEvidence $add calls in PHP source',
        'note': 'HTML evidence is not full implementation or certification; no live API, database, browser or billing tests were performed.',
        'totals': {'canonical_factors': len(factors), 'canonical_services': len(services),
                   'factors_with_local_html_evidence': len(observed),
                   'factors_without_this_evidence': len(factors)-len(observed),
                   'certified_factors': 0, 'certified_services': 0},
        'factors': factor_rows, 'services': service_rows,
    }

def main():
    report = build(json.loads(BASE.read_text(encoding='utf-8')), SOURCE.read_text(encoding='utf-8'))
    OUT.mkdir(parents=True, exist_ok=True)
    (OUT/'factor_service_coverage.json').write_text(json.dumps(report, ensure_ascii=False, indent=2)+'\n', encoding='utf-8')
    print(json.dumps(report['totals'], ensure_ascii=False))

if __name__ == '__main__':
    main()
