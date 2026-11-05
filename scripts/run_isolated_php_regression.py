"""Full PHP regression in a disposable source copy; canonical verification files cannot be overwritten."""
from pathlib import Path
import argparse,datetime,hashlib,json,os,shutil,subprocess,tempfile,uuid
from proof_output_guard import output_directory
ROOT=Path(__file__).resolve().parents[1]
def relocate_report(out,root=ROOT):
 """Keep raw child output, then bind logs to their retained checkout location."""
 report=out/'report.json';raw=out/'report-original-paths.json'
 if raw.exists():raise ValueError('REPORT_ALREADY_RELOCATED')
 payload=report.read_bytes();data=json.loads(payload);prefix='verification/isolated-full-report/'
 for row in data['results']:
  old=row['log']
  if not old.startswith(prefix):raise ValueError('UNEXPECTED_CHILD_LOG_PATH')
  target=(out/old[len(prefix):]).resolve()
  if not target.is_relative_to(out.resolve()) or not target.is_file():raise ValueError('MISSING_OR_ESCAPED_CHILD_LOG')
  row['log']=str(target.relative_to(root.resolve()))
 with raw.open('xb') as f:f.write(payload)
 data['artifact_relocation']={'original_report':str(raw.relative_to(root)),'original_sha256':hashlib.sha256(payload).hexdigest(),'note':'Only log paths relocated after copying; child results and raw report preserved.'}
 report.write_text(json.dumps(data,indent=2)+'\n')
def main():
 p=argparse.ArgumentParser(description=__doc__);p.add_argument('--out');p.add_argument('--env-file',default='.local/audit-2026-11-03.env');p.add_argument('--project',default='aivisiory-audit-20261103');args=p.parse_args()
 relative=args.out or 'verification/full-php-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ')+'-'+uuid.uuid4().hex[:8];out=output_directory(ROOT,relative)
 if any(out.iterdir()):raise SystemExit('REFUSE_EXISTING_REGRESSION_OUTPUT')
 env=os.environ.copy()
 for key in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:env.pop(key,None)
 subprocess.run(['python3','scripts/check_docker_headroom.py','--image','aivisiory-dev:php83','--reserve-mib','1200'],cwd=ROOT,env=env,check=True,stdout=subprocess.DEVNULL)
 paths=set(subprocess.check_output(['git','ls-files'],cwd=ROOT,text=True).splitlines()+subprocess.check_output(['git','ls-files','--others','--exclude-standard'],cwd=ROOT,text=True).splitlines());work=Path(tempfile.mkdtemp(prefix='isolated-regression-',dir=ROOT/'.local'));override=ROOT/'.local'/('regression-compose-'+uuid.uuid4().hex+'.json');hashes={}
 try:
  for name in sorted(paths):
   source=ROOT/name
   if not source.is_file() or source.is_relative_to(out):continue
   target=work/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(source,target)
   if Path(name).parts[0] in ['src','public','scripts','tests','config','infra','sql','resources']:hashes[name]=hashlib.sha256(target.read_bytes()).hexdigest()
  (out/'source-sha256.json').write_text(json.dumps(hashes,indent=2)+'\n');override.write_text(json.dumps({'services':{'runner':{'volumes':[str(work)+':/var/www/html']}}}))
  command=['docker','--host=unix:///var/run/docker.sock','compose','-p',args.project,'--env-file',args.env_file,'-f','infra/compose.cloud.yml','-f',str(override),'run','--rm','--no-deps','--user','1000:1000','-e','AIVISIORY_ISOLATED_TEST_ROOT=YES','runner','env','-u','AIVISIORY_DSN','-u','AIVISIORY_DB_USER','-u','AIVISIORY_DB_PASSWORD','-u','AIVISIORY_DISPOSABLE_DB','-u','AIV_TEST_ALLOW_DESTRUCTIVE','python3','scripts/run_php_unit_with_environment_report.py','--out','verification/isolated-full-report/report.json']
  with (out/'driver.log').open('w') as stream:result=subprocess.run(command,cwd=ROOT,env=env,text=True,stdout=stream,stderr=subprocess.STDOUT)
  generated=work/'verification/isolated-full-report'
  if generated.exists():
   for source in generated.rglob('*'):
    if source.is_file():target=out/source.relative_to(generated);target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(source,target)
  (out/'isolation.json').write_text(json.dumps({'copied_source_hashes':len(hashes),'exit_code':result.returncode,'scope':'Separate source copy with current edits and no DB credentials; original historical proof files are never writable by the test suite'},indent=2)+'\n')
  if (out/'report.json').exists():
   relocate_report(out)
   print(json.dumps(json.loads((out/'report.json').read_text())['summary']))
  return result.returncode
 finally:
  shutil.rmtree(work);override.unlink(missing_ok=True)
if __name__=='__main__':raise SystemExit(main())
