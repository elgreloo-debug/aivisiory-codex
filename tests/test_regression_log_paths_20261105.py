from pathlib import Path
import sys,tempfile,json
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'scripts'))
from run_isolated_php_regression import relocate_report
n=0
with tempfile.TemporaryDirectory() as directory:
 root=Path(directory);out=root/'verification/run';out.mkdir(parents=True);(out/'report-logs').mkdir();(out/'report-logs/test.log').write_text('PASS\n')
 original=json.dumps({'summary':{'PASS':1},'results':[{'file':'tests/example.php','status':'PASS','log':'verification/isolated-full-report/report-logs/test.log'}]}).encode();(out/'report.json').write_bytes(original)
 relocate_report(out,root);d=json.loads((out/'report.json').read_text());assert (root/d['results'][0]['log']).read_text()=='PASS\n';n+=1
 assert (out/'report-original-paths.json').read_bytes()==original;n+=1
 assert d['summary']=={'PASS':1} and d['results'][0]['status']=='PASS';n+=1
 try:relocate_report(out,root);raise AssertionError('rewrote report')
 except ValueError:pass
 n+=1
 for path in ['verification/isolated-full-report/../../escape','verification/isolated-full-report/missing.log','/tmp/unexpected.log']:
  (out/'report-original-paths.json').unlink(missing_ok=True);bad=json.dumps({'results':[{'log':path}]}).encode();(out/'report.json').write_bytes(bad)
  try:relocate_report(out,root);raise AssertionError('invalid path accepted')
  except ValueError:pass
  assert (out/'report.json').read_bytes()==bad and not (out/'report-original-paths.json').exists();n+=1
print(json.dumps({'status':'PASS','assertions':n}))
