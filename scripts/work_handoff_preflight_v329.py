#!/usr/bin/env python3
"""Offline, read-only handoff gate. No database, network, or API calls."""
import json, pathlib, subprocess, shutil, time, argparse
ROOT=pathlib.Path(__file__).resolve().parents[1]
from collections import Counter

def main():
 p=argparse.ArgumentParser();p.add_argument('--output',default='verification/v329/work_handoff.json');p.add_argument('--timeout',type=int,default=3);args=p.parse_args()
 services=json.loads((ROOT/'config/services.json').read_text()); factors=json.loads((ROOT/'config/factors.json').read_text())
 from_classes={
 'LOCAL_HTML_PROCESSOR':['page_seo','technical_seo','metadata','content','search_intent','geo_readiness','mobile','schema','images','internal_links','broken_links','indexability','robots_sitemap','fix_verification'],
 'LOCAL_DATA_PROCESSOR':['action_plan','decline_detection','post_fix_impact','ctr_opportunities','ranking_opportunities','growth_opportunities','conversion_opportunities','keyword_recommendations'],
 'LOCAL_PREPARATION_ONLY':['monitoring','reports','content_gaps'],
 'BOUND_FIXTURE_PROCESSOR':['rank_tracking','competitor_analysis','pagespeed','backlinks']}
 groups={id:kind for kind,ids in from_classes.items() for id in ids}
 matrix=[]
 for s in services:
  sid=s['id'];kind=groups.get(sid,'PROVIDER_OR_PERSISTENCE_REQUIRED')
  matrix.append({'service':sid,'offline_capability':kind,'full_e2e_verified':False,'needs_live_validation':kind in ('BOUND_FIXTURE_PROCESSOR','PROVIDER_OR_PERSISTENCE_REQUIRED'),'blocking_work':{'LOCAL_HTML_PROCESSOR':'DOM/mbstring runtime and authenticated persistence/UI E2E','LOCAL_DATA_PROCESSOR':'Authenticated persistence/UI and billing E2E','LOCAL_PREPARATION_ONLY':'Real execution beyond preparation and persistence','BOUND_FIXTURE_PROCESSOR':'Provider integration, authenticated persistence and billing E2E','PROVIDER_OR_PERSISTENCE_REQUIRED':'Implement/verify provider or authorized persisted data execution'}[kind]})
 php=shutil.which('php'); modules=[]
 if php:
  m=subprocess.run([php,'-m'],capture_output=True,text=True,timeout=10)
  modules=[x.strip().lower() for x in m.stdout.splitlines()]
 tests=[]
 for path in sorted((ROOT/'tests').glob('*.php')):
  try:
   r=subprocess.run([php,str(path)],capture_output=True,text=True,timeout=args.timeout,cwd=ROOT) if php else None
   detail=(r.stdout+'\n'+r.stderr).strip() if r else 'PHP_NOT_FOUND'
   if detail.startswith('SKIP') or detail.startswith('BLOCKED'):status='SKIP'
   elif r and r.returncode==0:status='PASS'
   else:
    status='ENV_BLOCKED' if any(x in detail for x in ('DOMDocument','DOMXPath','PHP_DOM_EXTENSION_REQUIRED','DOM_EXTENSION_REQUIRED','mb_strtolower','mb_strlen','mb_convert_case','mbstring')) else 'FAIL'
  except subprocess.TimeoutExpired:status='TIMEOUT';detail='Test exceeded timeout'
  tests.append({'file':str(path.relative_to(ROOT)),'status':status,'detail':detail[:700]})
 counts=dict(Counter(t['status'] for t in tests)); ids=[s['id'] for s in services]
 output={'version':'v329','mode':'OFFLINE_PREFLIGHT_NO_EXTERNAL_CALLS','runtime':{'php_present':bool(php),'dom_available':'dom' in modules,'mbstring_available':'mbstring' in modules,'pdo_available':'pdo' in modules},'registries':{'services':len(services),'service_ids_unique':len(ids)==len(set(ids)),'factors':len(factors)},'service_classification':matrix,'service_counts':dict(Counter(x['offline_capability'] for x in matrix)),'test_summary':counts,'tests':tests,'work_handoff_ready':False,'work_handoff_explanation':'Source and offline preflight available; not all tests pass and service end-to-end readiness is unverified. Work can begin to resolve environment and integration gates; production launch is blocked.','required_work_gates':['Provision PHP DOM and mbstring; rerun all tests and investigate remaining failures','Run MySQL migrations, rollback, auth/ACL and isolation tests on disposable database','Run authenticated browser E2E for public site, client dashboard, admin and EN/RU/UA','Execute each of 35 services with controlled inputs, saved results, evidence and UI checks','Test wallet quote/reserve/charge/release/refund idempotency and concurrent requests','Validate real API/provider behavior and PayPal sandbox only after development is complete','Verify 349-factor methodology and explicitly mark unsupported observations','Security checks: SSRF, CSRF, XSS, SQL injection, rate limits, secrets and error logging']}
 target=ROOT/args.output;target.parent.mkdir(parents=True,exist_ok=True);target.write_text(json.dumps(output,ensure_ascii=False,indent=2)+'\n');print(json.dumps({'service_counts':output['service_counts'],'test_summary':counts,'runtime':output['runtime'],'output':str(target.relative_to(ROOT))},ensure_ascii=False));return 0
if __name__=='__main__':raise SystemExit(main())
