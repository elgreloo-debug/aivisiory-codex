#!/usr/bin/env python3
"""Conservative factor/service traceability backlog; never marks work completed automatically."""
import csv, json, pathlib, collections, re
ROOT=pathlib.Path(__file__).resolve().parents[1]
FACTORS=json.loads((ROOT/'config/factors.json').read_text(encoding='utf-8-sig'))
SERVICES=json.loads((ROOT/'config/services.json').read_text(encoding='utf-8-sig'))
MATRIX=ROOT/'audit/v278/factor_matrix.csv'
OUT=ROOT/'verification/v307'
KNOWN={'PARTIALLY_IMPLEMENTED','NOT_IMPLEMENTED','NEEDS_SOURCE','NEEDS_CONNECTION','MOCK_ONLY','IMPLEMENTED','VERIFIED','UNMAPPED'}
def main():
    assert len(FACTORS)==349 and len(SERVICES)==35, 'Canonical registry cardinality changed'
    service_ids={s['id'] for s in SERVICES}
    assert len(service_ids)==35 and len({f['ID'] for f in FACTORS})==349
    with MATRIX.open(encoding='utf-8-sig',newline='') as h: rows=list(csv.DictReader(h))
    by_id={r['ID']:r for r in rows}
    assert len(by_id)==len(rows)==349, 'Duplicate or missing matrix rows'
    assert set(by_id)=={f['ID'] for f in FACTORS}, 'Registry/matrix IDs differ'
    factors=[]; invalid=[]
    for f in FACTORS:
        r=by_id[f['ID']]
        mapped=[s.strip() for s in r.get('Service','').split(';') if s.strip()]
        unknown=sorted(set(mapped)-service_ids)
        if unknown: invalid.append({'factor':f['ID'],'unknown_services':unknown})
        status=r.get('Implemented','').strip() or 'UNMAPPED'
        if status not in KNOWN: status='UNMAPPED'
        factors.append({'id':f['ID'],'category':f['Category'],'factor':f['Factor'],
          'services':mapped,'baseline_status':status,
          'acceptance':r.get('Launch acceptance','').strip(),
          'missing':r.get('Missing','').strip(),
          'evidence':r.get('Code Evidence','').strip(),
          'certified':False,'needs_functional_test':True,'needs_work_integration_test':True})
    if invalid: raise ValueError('Unknown service mappings: '+json.dumps(invalid,ensure_ascii=False))
    coverage=collections.Counter(f['baseline_status'] for f in factors)
    per_service={s['id']:{'title_ru':s.get('title_ru'),'registry_status':s.get('status'),
       'mapped_factors':sum(s['id'] in f['services'] for f in factors),
       'certified':False,'required':{'algorithm':True,'source_provenance':True,
       'report_ui':True,'authorization':True,'billing':True,'functional_test':True,
       'work_integration_test':True}} for s in SERVICES}
    data={'schema':'aivisiory-implementation-backlog-v307','registry_factor_count':349,
      'registry_service_count':35,'certified_factor_count':0,'certified_service_count':0,
      'certification_note':'Zero means not certified by this tool, not zero existing functionality.',
      'baseline_status_counts':dict(coverage),'factors':factors,'services':per_service}
    OUT.mkdir(parents=True,exist_ok=True)
    (OUT/'implementation_backlog.json').write_text(json.dumps(data,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
    with (OUT/'implementation_backlog.csv').open('w',encoding='utf-8-sig',newline='') as h:
        w=csv.writer(h);w.writerow(['ID','Category','Factor','Services','Baseline status','Certified','Missing','Acceptance'])
        for f in factors:w.writerow([f['id'],f['category'],f['factor'],';'.join(f['services']),f['baseline_status'],'NO',f['missing'],f['acceptance']])
    print(json.dumps({'factors':len(factors),'services':len(per_service),'statuses':dict(coverage),'unmapped_services':len(invalid)},ensure_ascii=False))
if __name__=='__main__':main()
