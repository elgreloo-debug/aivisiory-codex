#!/usr/bin/env python3
"""Offline, read-only source inventory for Work handoff. No network or database."""
import pathlib,json,subprocess,shutil,re,hashlib,datetime
r=pathlib.Path(__file__).resolve().parents[1]
out=r/'verification/v426';out.mkdir(parents=True,exist_ok=True)
def run(cmd,seconds=120):
 try:
  p=subprocess.run(cmd,cwd=r,capture_output=True,text=True,timeout=seconds)
  return {'status':'PASS' if p.returncode==0 else 'FAIL','exit_code':p.returncode,'output_tail':(p.stdout+'\n'+p.stderr)[-2400:]}
 except (OSError,subprocess.TimeoutExpired) as e:return {'status':'BLOCKED','reason':str(e)}
services=json.loads((r/'config/services.json').read_text()); factors=json.loads((r/'config/factors.json').read_text());routes=json.loads((r/'config/routes.json').read_text());
phpfiles=sorted(r.rglob('*.php'))
mods=run(['php','-m']) if shutil.which('php') else {'status':'BLOCKED'}
module_set=set(x.strip().lower() for x in mods.get('output_tail','').splitlines())
# php -m output is small, but use direct full stdout for precise extension detection.
if shutil.which('php'):
 p=subprocess.run(['php','-m'],capture_output=True,text=True);module_set={x.strip().lower() for x in p.stdout.splitlines()}
checks={'release_gates':run(['php','tests/test_release_gates_v423.php'],180),'service_pipeline':run(['php','tests/test_service_pipeline_v422.php'],90),'factor_matrix':run(['php','tests/test_factor_matrix_integrity_v410.php'],45),'international_factors':run(['php','tests/test_international_factor_integrity_v425.php'],45)}
files={'php':len(phpfiles),'sql_migrations':len(list((r/'sql').glob('[0-9][0-9][0-9]_*.sql'))),'php_tests':len(list((r/'tests').glob('*.php'))),'documentation_files':len(list((r/'docs').glob('*'))),'project_files':sum(1 for p in r.rglob('*') if p.is_file())}
# Detect version history and generated audit clutter; no deletion without dependency analysis.
legacy={'root_versioned_reports':len(list(r.glob('*v[0-9]*'))),'verification_version_dirs':len(list((r/'verification').glob('v[0-9]*'))),'audit_version_dirs':len(list((r/'audit').glob('v[0-9]*')))}
required=['dom','mbstring','pdo','pdo_mysql'];missing=[x for x in required if x not in module_set]
issues=[]
if missing:issues.append({'priority':'P0','issue':'Missing PHP extensions for full positive test suite','evidence':missing,'next':'Enable on disposable integration PHP runtime'})
if not any(r.rglob('*v8_13*.html')):issues.append({'priority':'P0','issue':'Approved V8.13 HTML reference not found by filename in archive','next':'Locate approved immutable prototype in Library and verify checksum before UI acceptance'})
if 'v278' in (r/'README.md').read_text()[:100]:issues.append({'priority':'P1','issue':'Root README still identifies v278 despite newer release','next':'Add current handoff pointer; retain historical notes'})
issues.extend([{'priority':'P0','issue':x,'status':'NOT_TESTED'} for x in ['Disposable MySQL migrations/persistence and concurrent wallet operations','Authenticated HTTP tenant/CSRF/RBAC flows','PDF export via HTTP','Browser EN/RU/UA/mobile and approved design comparison']])
report={'version':'v426','scope':'read-only offline audit, not launch certification','inventory':{'services':len(services),'factors':len(factors),'routes':len(routes) if isinstance(routes,list) else len(routes.keys()),**files,**legacy},'runtime':{'php':run(['php','-v'])['output_tail'].strip().splitlines()[0] if shutil.which('php') else None,'missing_required_extensions':missing},'checks':checks,'issues':issues,'certification':{'all_35_services_positive_e2e':False,'all_349_factors_measured':False,'mysql_persistence':False,'http_browser':False,'real_api':False,'production_ready':False}}
(out/'audit.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'inventory':report['inventory'],'runtime':report['runtime'],'checks':{k:v['status'] for k,v in checks.items()},'issues':len(issues)},ensure_ascii=False))
