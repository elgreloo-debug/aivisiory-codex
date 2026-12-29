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

def review_unmapped(report, root=ROOT):
    """Supplement v307 without changing its links or the certification counters."""
    roles = {
        'rank_tracking': ('ServiceWorkbench/Analyses', 'rank observations'),
        'ranking_opportunities': ('Seo/ImportedFactorMeasurements', 'ranking candidates'),
        'decline_detection': ('Services/LocalDataProcessors', 'history alerts'),
        'action_plan': ('Services/LocalDataProcessors', 'prioritized findings'),
        'fix_verification': ('ServiceWorkbench/Executor', 'baseline comparison'),
        'post_fix_impact': ('Services/LocalDataProcessors', 'before and after metrics'),
        'monitoring': ('ServiceWorkbench/Analyses', 'rules and alerts'),
        'reports': ('ServiceWorkbench/Analyses', 'authorized stored report'),
    }
    unmapped = {row['id'] for row in report['services'] if not row['mapped_factors']}
    if unmapped != roles.keys():
        raise ValueError('REVIEW_UNMAPPED_SERVICES')
    catalog = {row['ID'] for row in json.loads((root / 'config/factors.json').read_bytes())}
    contracts = {row['service_id']: row for row in json.loads(
        (root / 'config/service_io_contracts_v511.json').read_bytes())}
    rows = []
    for key, (module, result) in roles.items():
        path = 'src/' + module + '.php'
        source = (root / path).read_text(encoding='utf-8')
        if key not in contracts or f"'{key}'" not in source:
            raise ValueError('SERVICE_SOURCE_CHANGED:' + key)
        ids = []
        if key == 'fix_verification':
            match = re.search(r"\$metadataIds=match\([^;]*?'fix_verification'=>\[([^\]]+)\]", source)
            ids = re.findall(r"'([A-Z][0-9]{2})'", match[1]) if match else []
            if not ids:
                raise ValueError('METADATA_MAPPING_CHANGED')
        elif key == 'ranking_opportunities':
            match = re.search(r"'ranking_opportunities'\],true\)\)\{\s*\$g=Analyses::run\([^;]+;"
                              r"\$id=\$service==='ctr_opportunities'\?'P01':'([A-Z][0-9]{2})';", source)
            if not match:
                raise ValueError('RANK_MAPPING_CHANGED')
            ids = [match[1]]
        if not set(ids) <= catalog or len(set(ids)) != len(ids):
            raise ValueError('INVALID_FACTOR_LINK:' + key)
        rows.append(dict(service=key, source=path, result=result, static_factor_ids=ids,
                         status='STATIC_ONLY' if ids else 'NO_DIRECT_LINK_CONFIRMED'))
    return rows


def main():
    report = build(json.loads(BASE.read_text(encoding='utf-8')), SOURCE.read_text(encoding='utf-8'))
    report["unmapped_review"] = review_unmapped(report)
    OUT.mkdir(parents=True, exist_ok=True)
    (OUT/'factor_service_coverage.json').write_text(json.dumps(report, ensure_ascii=False, indent=2)+'\n', encoding='utf-8')
    print(json.dumps(report['totals'], ensure_ascii=False))

if __name__ == '__main__':
    main()
