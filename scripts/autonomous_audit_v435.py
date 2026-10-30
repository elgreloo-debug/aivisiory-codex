#!/usr/bin/env python3
"""Offline, read-only source inventory; no HTTP, database, external APIs or destructive cleanup."""
import json,re,hashlib,subprocess,sys
from pathlib import Path
root=Path(__file__).resolve().parents[1]
def run(*args):
 p=subprocess.run(args,cwd=root,text=True,capture_output=True,timeout=180)
 return {'pass':p.returncode==0,'returncode':p.returncode,'tail':(p.stdout+p.stderr)[-800:]}
checks={'finance_locale_security':run('php','tests/test_autonomous_hardening_v435.php'),'regression':run('php','tests/test_release_gates_v423.php'),'factor_matrix':run('php','tests/test_factor_matrix_integrity_v410.php'),'service_pipeline':run('php','tests/test_service_pipeline_v422.php')}
php=list(root.rglob('*.php'));failed=[]
for p in php:
 r=run('php','-l',str(p))
 if not r['pass']:failed.append({'file':str(p.relative_to(root)),**r})
checks['php_lint']={'pass':not failed,'total':len(php),'failed':failed}
old=sorted(p for p in (root/'verification').iterdir() if p.is_dir() and re.fullmatch(r'v\d+',p.name))
references={}
for folder in old:
 name=folder.name
 pattern=re.compile(r'(?<![\w])(?:verification/|verification\\\\)'+re.escape(name)+r'(?:/|\\\\)')
 found=[]
 for base in ('src','scripts','tests','config','docs'):
  for f in (root/base).rglob('*'):
   if f.is_file() and f.suffix in ('.php','.py','.md','.json','.js'):
    try:
     if pattern.search(f.read_text(encoding='utf-8')):found.append(str(f.relative_to(root)))
    except (UnicodeError,OSError):pass
 references[name]=found[:15]
manifest={'version':'v435','policy':'No historical evidence deleted; candidates are NOT deletion authorization','historical_verification_dirs':len(old),'referenced_folders':sum(bool(v) for v in references.values()),'unreferenced_candidates':[x for x,v in references.items() if not v],'references':{k:v for k,v in references.items() if v},'migration_files':[{'name':p.name,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()} for p in sorted((root/'sql').glob('[0-9][0-9][0-9]_*.sql'))]}
(root/'verification/v435/cleanup_manifest.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n')
report={'version':'v435','scope':'offline only','checks':checks,'production_ready':False,'remaining':['17 positive service scenarios blocked by DOM/mbstring','MySQL migrations and concurrency','browser, PDF and live auth flows','349 factor coverage not equal 349 verified measurements','full UI localization beyond dictionary parity','approved V8.13 original comparison','external API tests deliberately deferred']}
(root/'verification/v435/audit.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'checks':{k:v['pass'] for k,v in checks.items()},'php_files':len(php),'historical_folders':len(old),'referenced_folders':manifest['referenced_folders'],'production_ready':False},indent=2))
sys.exit(0 if all(x['pass'] for x in checks.values()) else 1)
