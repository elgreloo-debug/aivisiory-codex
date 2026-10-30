#!/usr/bin/env python3
"""Offline, fail-closed inventory: never equate a registry entry with an executable service."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]

def audit(root=ROOT):
    root = Path(root)
    services = json.loads((root / 'config/services.json').read_text(encoding='utf-8'))
    factors = json.loads((root / 'config/factors.json').read_text(encoding='utf-8'))
    errors = []
    if len(services) != 35: errors.append('SERVICE_COUNT_MISMATCH')
    if len(factors) != 349: errors.append('FACTOR_COUNT_MISMATCH')
    ids = [s.get('id') for s in services]
    if len(set(ids)) != len(ids): errors.append('DUPLICATE_SERVICE_ID')
    fids = [f.get('ID') for f in factors]
    if len(set(fids)) != len(fids): errors.append('DUPLICATE_FACTOR_ID')
    required = {'inputs','output_contract','sources','billing','evidence','status','title_ru','title_en','title_uk'}
    for s in services:
        if not isinstance(s,dict) or not isinstance(s.get('id'),str):
            errors.append('INVALID_SERVICE_ENTRY');continue
        if not required.issubset(s) or not isinstance(s['inputs'],list) or not isinstance(s['sources'],list):
            errors.append('INVALID_SERVICE_CONTRACT:'+s['id'])
    for f in factors:
        if not isinstance(f,dict) or not all(isinstance(f.get(k),str) and f[k].strip() for k in ('ID','Factor','Category')):
            errors.append('INVALID_FACTOR_ENTRY')
    # Registry metadata is NOT executable evidence. Report unverified status conservatively.
    service_rows = [{
        'id': s.get('id'), 'registry_status':s.get('status'),
        'input_contract':s.get('inputs'), 'output_contract':s.get('output_contract'),
        'sources':s.get('sources'), 'implementation_verified':False,
        'integration_verified':False, 'reason':'Executable handler, output and end-to-end tests not established by this inventory'
    } for s in services if isinstance(s,dict)]
    factor_rows = [{
        'id':f.get('ID'), 'category':f.get('Category'),
        'algorithm_verified':False, 'source_verified':False,
        'recommendation_verified':False,
        'reason':'Individual algorithm, source and recommendation tests not established by this inventory'
    } for f in factors if isinstance(f,dict)]
    return {'version':'launch-gates-v321','pass_registry_integrity':not errors,
            'errors':errors,'service_count':len(services),'factor_count':len(factors),
            'services_certified_by_this_audit':0,'factors_certified_by_this_audit':0,
            'services':service_rows,'factors':factor_rows,
            'release_gate':'BLOCKED',
            'remaining_gates':['35 executable service contract and result tests','349 factor-specific algorithm/source/recommendation validations','client/admin access and browser flows','wallet MySQL transaction/idempotency tests','external API and PayPal integration']}

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('--output',type=Path)
    args=parser.parse_args()
    result=audit()
    payload=json.dumps(result,ensure_ascii=False,indent=2)+'\n'
    if args.output:
        args.output.parent.mkdir(parents=True,exist_ok=True)
        args.output.write_text(payload,encoding='utf-8')
    else: print(payload)
    return 0 if result['pass_registry_integrity'] else 1

if __name__=='__main__':raise SystemExit(main())
