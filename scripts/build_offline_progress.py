"""Report explicit audit-remediation completion, separately from full product acceptance."""
from pathlib import Path
import argparse,json,hashlib
ROOT=Path(__file__).resolve().parents[1]
def pointer(value,path):
 for key in path.lstrip('/').split('/'):
  if key=='':continue
  key=key.replace('~1','/').replace('~0','~');value=value[int(key)] if isinstance(value,list) else value[key]
 return value
def evaluate(root,check):
 path=(root/check['file']).resolve()
 if not path.is_relative_to((root/'verification').resolve()):raise ValueError('INVALID_PROGRESS_EVIDENCE')
 if not path.is_file():return False
 value=json.loads(path.read_text())
 if 'test' in check:
  rows=[r for r in value.get('results',[]) if r.get('file')==check['test']];return len(rows)==1 and rows[0].get('status')=='PASS'
 try:actual=pointer(value,check['pointer'])
 except (KeyError,IndexError,TypeError,ValueError):return False
 expected=check['equals'];return type(actual) is type(expected) and actual==expected
if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--out',required=True);a=p.parse_args();target=(ROOT/a.out).resolve()
 if not target.is_relative_to((ROOT/'verification').resolve()) or target.suffix!='.json' or target.exists():raise SystemExit('INVALID_OR_EXISTING_PROGRESS_OUTPUT')
 spec=json.loads((ROOT/'config/audit_remediation_20261105.json').read_text());rows=[]
 for item in spec['findings']:rows.append({'id':item['id'],'title':item['title'],'closed':bool(item['checks']) and all(evaluate(ROOT,c) for c in item['checks'])})
 assert len({r['id'] for r in rows})==12 and len(rows)==12
 acceptance=json.loads((ROOT/'verification/acceptance-control-2026-11-05-r14/summary.json').read_text());done=sum(r['closed'] for r in rows)
 report={'metric':spec['metric'],'scope':spec['scope'],'closed':done,'total':len(rows),'percent':round(done*100/len(rows),2),'findings':rows,'product_acceptance':acceptance,'note':'Audit fixes are not full service/factor/release acceptance. Real integrations remain disabled.'}
 target.parent.mkdir(parents=True,exist_ok=True)
 with target.open('x') as f:json.dump(report,f,ensure_ascii=False,indent=2);f.write('\n')
 print(json.dumps({'audit_fixed':done,'audit_total':len(rows),'audit_percent':report['percent'],'fully_accepted_services':acceptance['fully_accepted_services'],'fully_accepted_factors':acceptance['fully_accepted_factors'],'bounded_factor_percent':round(acceptance['bounded_factors']*100/349,2)}))
