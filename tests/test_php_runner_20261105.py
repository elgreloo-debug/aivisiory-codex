"""Exercise actual child timeout/output bounds and immutable report paths with a fake PHP binary."""
from pathlib import Path
import json,os,shutil,subprocess,sys,tempfile
ROOT=Path(__file__).resolve().parents[1];count=0
def check(ok,label):
 global count
 assert ok,label
 count+=1
with tempfile.TemporaryDirectory() as tmp:
 root=Path(tmp);(root/'scripts').mkdir();(root/'tests').mkdir();(root/'verification').mkdir();shutil.copy(ROOT/'scripts/run_php_unit_with_environment_report.py',root/'scripts/runner.py')
 fake=root/'fake-php';fake.write_text('#!'+sys.executable+'\nimport sys,time\nfrom pathlib import Path\nif "-m" in sys.argv:print("dom\\nmbstring");sys.exit(0)\nmode=Path(sys.argv[-1]).read_text()\nif mode=="sleep":time.sleep(5)\nelif mode=="loud":print("x"*10000)\nelif mode=="blocked":sys.exit(77)\nelif mode=="fail":sys.exit(1)\nelse:print("PASS")\n');fake.chmod(0o700)
 for name in ['ok','sleep','loud','blocked','fail']:(root/'tests'/(name+'.php')).write_text(name)
 def run(*args):return subprocess.run([sys.executable,str(root/'scripts/runner.py'),'--php',str(fake),*args],capture_output=True,text=True,timeout=10)
 result=run('--only','tests/sleep.php','--only','tests/ok.php','--out','verification/timeout/report.json','--timeout','.3');report=json.loads((root/'verification/timeout/report.json').read_text());check(result.returncode==1,'timeout exit');check(report['summary']['TIMEOUT']==1 and report['summary']['PASS']==1,'continues after timeout');check(report['state']=='COMPLETE','durable timeout report')
 result=run('--only','tests/loud.php','--out','verification/loud.json','--max-output-bytes','1024');report=json.loads((root/'verification/loud.json').read_text());check(report['summary']['OUTPUT_LIMIT']==1,'output bounded');check((root/report['results'][0]['log']).stat().st_size<1100,'bounded disk log')
 prior=(root/'verification/loud.json').read_bytes();check(run('--only','tests/ok.php','--out','verification/loud.json').returncode!=0,'existing report refused');check((root/'verification/loud.json').read_bytes()==prior,'existing bytes preserved')
 (root/'verification/sealed').mkdir();(root/'verification/sealed/receipt.json').write_text('{}');check(run('--only','tests/ok.php','--out','verification/sealed/new.json').returncode!=0,'sealed parent refused')
 outside=root/'outside';outside.mkdir();(root/'verification/escape').symlink_to(outside,target_is_directory=True);check(run('--only','tests/ok.php','--out','verification/escape/new.json').returncode!=0,'symlink escape refused')
 check(run('--only','tests/blocked.php','--out','verification/blocked.json').returncode==2,'blocked environment explicit')
 for _ in range(2):check(run('--only','tests/ok.php').returncode==0,'safe default report')
 check(len(list((root/'verification/php-test-runs').glob('*/report.json')))==2,'unique default outputs')
 check(not (root/'verification/v287_php_test_report.json').exists(),'legacy report untouched')
print(json.dumps({'status':'PASS','assertions':count}))
