#!/usr/bin/env python3
"""Offline factor acceptance triage. Never infers implementation from name matches."""
import csv, json, collections, sys
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
SOURCE=ROOT/'verification/v438/FACTOR_349_ACCEPTANCE_MATRIX.csv'
OUT=ROOT/'verification/v440'
REQUIRED=('input_verified','evidence_verified','algorithm_verified','tenant_acl_verified','billing_verified','output_verified')
VALID={'YES','NO','PARTIAL','UNKNOWN','BLOCKED',''}

def build(rows):
    ids=[r['factor_id'].strip() for r in rows]
    if len(rows)!=349 or len(set(ids))!=349: raise ValueError('349 unique factor IDs required')
    if any(not x for x in ids): raise ValueError('empty factor ID')
    for row in rows:
        if any(col not in row for col in REQUIRED+('end_to_end_certified',)): raise ValueError('missing acceptance columns')
        if any(row[col].strip().upper() not in VALID for col in REQUIRED): raise ValueError('unexpected acceptance status')
        if row['end_to_end_certified'].strip().upper()=='YES' and any(row[col].strip().upper()!='YES' for col in REQUIRED):
            raise ValueError('false E2E certification: '+row['factor_id'])
    items=[]
    for row in rows:
        missing=[col for col in REQUIRED if row[col].strip().upper()!='YES']
        items.append({'factor_id':row['factor_id'],'category':row['category'],'factor':row['factor'],
          'explicit_php_reference':bool(row['explicit_php_identifier_references'].strip()),
          'missing_evidence_gates':missing,
          'recheck_verified':False,
          'certified_e2e':row['end_to_end_certified'].strip().upper()=='YES',
          'next_action':('Verify '+', '.join(missing)+'; verify recheck workflow with saved evidence.' if missing else 'Verify recheck workflow with saved evidence.')})
    counts=dict(collections.Counter(x['category'] for x in items))
    return {'schema_version':1,'factors':len(items),'categories':counts,'fully_certified_with_recheck':0,
            'methodology':'Static gap inventory only. Missing gates are not proof of missing functionality. Recheck is not represented in v438 source, so never certified.',
            'items':items}

def main():
    with SOURCE.open(encoding='utf-8-sig',newline='') as f: result=build(list(csv.DictReader(f)))
    OUT.mkdir(parents=True,exist_ok=True)
    (OUT/'factor_gap_triage.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
    with (OUT/'factor_gap_triage.csv').open('w',encoding='utf-8-sig',newline='') as f:
        writer=csv.DictWriter(f,fieldnames=('factor_id','category','factor','explicit_php_reference','missing_evidence_gates','recheck_verified','certified_e2e','next_action'))
        writer.writeheader()
        for row in result['items']:
            row=dict(row);row['missing_evidence_gates']=';'.join(row['missing_evidence_gates']);writer.writerow(row)
    print('PASS: 349 unique factors; gap triage written; no unsupported E2E claims')
if __name__=='__main__':main()
