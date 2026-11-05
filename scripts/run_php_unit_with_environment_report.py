#!/usr/bin/env python3
"""Bounded PHP test runner with exclusive reports and durable partial results."""
import argparse,datetime,json,os,pathlib,selectors,signal,subprocess,sys,tempfile,time,uuid
ROOT=pathlib.Path(__file__).resolve().parents[1]
STATUSES=('PASS','FAIL','BLOCKED_ENV','TIMEOUT','OUTPUT_LIMIT')
def stop(process):
 if process.poll() is None:
  try:os.killpg(process.pid,signal.SIGKILL)
  except ProcessLookupError:pass
 process.wait(timeout=5)
def execute(command,log,timeout,max_bytes):
 started=time.monotonic();tail=b'';total=0;state=None
 try:process=subprocess.Popen(command,cwd=ROOT,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,start_new_session=True)
 except OSError as error:return {'exit_code':127,'output':str(error),'forced_status':'BLOCKED_ENV','seconds':0}
 selector=selectors.DefaultSelector();selector.register(process.stdout,selectors.EVENT_READ)
 try:
  with log.open('wb') as stream:
   while selector.get_map():
    if time.monotonic()-started>=timeout:state='TIMEOUT';stop(process);break
    events=selector.select(min(.2,max(.01,timeout-(time.monotonic()-started))))
    for key,_ in events:
     chunk=os.read(key.fileobj.fileno(),65536)
     if not chunk:selector.unregister(key.fileobj);continue
     remaining=max_bytes-total;stream.write(chunk[:max(0,remaining)]);total+=len(chunk);tail=(tail+chunk)[-2500:]
     if total>max_bytes:state='OUTPUT_LIMIT';stop(process);break
    if state:break
   if state:stream.write(('\n['+state+']\n').encode())
  if process.poll() is None:
   remaining=timeout-(time.monotonic()-started)
   if remaining<=0:state='TIMEOUT';stop(process)
   else:
    try:process.wait(timeout=remaining)
    except subprocess.TimeoutExpired:state='TIMEOUT';stop(process)
  return {'exit_code':process.returncode,'output':tail.decode('utf-8',errors='replace'),'forced_status':state,'seconds':round(time.monotonic()-started,3)}
 finally:
  selector.close();process.stdout.close()
  if process.poll() is None:stop(process)
def write_report(path,report):
 fd,name=tempfile.mkstemp(prefix='.php-report-',suffix='.tmp',dir=path.parent)
 try:
  with os.fdopen(fd,'w') as stream:json.dump(report,stream,ensure_ascii=False,indent=2);stream.write('\n')
  os.replace(name,path)
 finally:
  if os.path.exists(name):os.unlink(name)
def main():
 parser=argparse.ArgumentParser(description=__doc__);parser.add_argument('--only',action='append',default=[],help='Repeat for selected tests/*.php paths');parser.add_argument('--out',default=os.getenv('AIVISIORY_PHP_TEST_REPORT'));parser.add_argument('--timeout',type=float,default=45);parser.add_argument('--max-output-bytes',type=int,default=1048576);parser.add_argument('--php',default='php');args=parser.parse_args()
 if not .1<=args.timeout<=3600 or not 1024<=args.max_output_bytes<=16777216:parser.error('Invalid timeout/output bound')
 relative=pathlib.Path(args.out or ('verification/php-test-runs/'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ')+'-'+uuid.uuid4().hex[:8]+'/report.json'))
 if relative.is_absolute() or '..' in relative.parts or not relative.parts or relative.parts[0]!='verification' or relative.suffix!='.json':parser.error('Report must be a JSON path under verification/')
 path=ROOT/relative;verification=(ROOT/'verification').resolve()
 if not path.resolve().is_relative_to(verification):parser.error('Report escapes verification/')
 for parent in path.parents:
  if parent==ROOT:break
  if (parent/'receipt.json').exists() or (parent/'ledger.json').exists():parser.error('REFUSE_SEALED_OUTPUT')
 if not args.only and os.getenv('AIVISIORY_ISOLATED_TEST_ROOT')!='YES':parser.error('Full suite requires scripts/run_isolated_php_regression.py; use --only for targeted tests')
 tests=[]
 for value in args.only:
  test=(ROOT/value).resolve()
  if not test.is_relative_to((ROOT/'tests').resolve()) or not test.is_file() or test.suffix!='.php':parser.error('Invalid selected PHP test')
  if test not in tests:tests.append(test)
 if not tests:tests=sorted((ROOT/'tests').glob('*.php'))
 if not tests:parser.error('No tests selected')
 path.parent.mkdir(parents=True,exist_ok=True)
 try:
  with path.open('x') as reserve:reserve.write('{}\n')
 except FileExistsError:parser.error('REFUSE_EXISTING_REPORT')
 logs=path.parent/(path.stem+'-logs');logs.mkdir(exist_ok=True)
 report={'state':'RUNNING','php_extensions_missing':[],'summary':{status:0 for status in STATUSES},'results':[],'assertions_enabled':True}
 write_report(path,report)
 probe=execute([args.php,'-m'],logs/'environment.log',min(args.timeout,10),args.max_output_bytes)
 if probe['exit_code']!=0 or probe['forced_status']:
  report.update(state='BLOCKED_ENV',environment_error=probe);write_report(path,report);print(json.dumps({'state':'BLOCKED_ENV','report':str(relative)}));return 2
 mods=set(probe['output'].splitlines());missing=sorted({'dom','mbstring'}-mods);report['php_extensions_missing']=missing
 try:
  for index,file in enumerate(tests):
   log=logs/(str(index)+'-'+file.stem+'.log');result=execute([args.php,'-d','zend.assertions=1','-d','assert.exception=1','-d','zend.exception_ignore_args=1',str(file)],log,args.timeout,args.max_output_bytes);forced=result.pop('forced_status');text=result['output']
   if forced:status=forced
   elif result['exit_code']==0:status='PASS'
   elif result['exit_code']==77 or ('dom' in missing and any(key in text for key in ['DOMDocument','DOM_EXTENSION_REQUIRED','PHP_DOM_EXTENSION_REQUIRED'])) or ('mbstring' in missing and 'mb_' in text):status='BLOCKED_ENV'
   else:status='FAIL'
   report['results'].append({'file':str(file.relative_to(ROOT)),'status':status,'log':str(log.relative_to(ROOT)),**result});report['summary'][status]+=1;write_report(path,report)
 except KeyboardInterrupt:
  report['state']='INTERRUPTED';write_report(path,report);return 130
 report['state']='COMPLETE';write_report(path,report);print(json.dumps({'missing':missing,**report['summary'],'report':str(relative)}))
 return 1 if any(report['summary'][s] for s in ('FAIL','TIMEOUT','OUTPUT_LIMIT')) else 2 if report['summary']['BLOCKED_ENV'] else 0
if __name__=='__main__':sys.exit(main())
