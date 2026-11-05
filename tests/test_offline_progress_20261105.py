from pathlib import Path
import importlib.util,json,tempfile
p=Path(__file__).resolve().parents[1]/'scripts/build_offline_progress.py';s=importlib.util.spec_from_file_location('progress',p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);n=0
with tempfile.TemporaryDirectory() as d:
 root=Path(d);(root/'verification').mkdir();file=root/'verification/result.json';file.write_text(json.dumps({'flag':False,'count':0,'results':[{'file':'tests/x.php','status':'FAIL'}]}))
 for check,expected in [({'file':'verification/missing.json','pointer':'/x','equals':True},False),({'file':'verification/result.json','pointer':'/count','equals':False},False),({'file':'verification/result.json','pointer':'/flag','equals':False},True),({'file':'verification/result.json','test':'tests/x.php'},False)]:assert m.evaluate(root,check) is expected;n+=1
 file.write_text(json.dumps({'results':[{'file':'tests/x.php','status':'PASS'}]}));assert m.evaluate(root,{'file':'verification/result.json','test':'tests/x.php'});n+=1
print(json.dumps({'status':'PASS','assertions':n}))
