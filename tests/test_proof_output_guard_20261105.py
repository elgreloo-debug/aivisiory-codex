from pathlib import Path
import importlib.util,tempfile,json
p=Path(__file__).resolve().parents[1]/'scripts/proof_output_guard.py';s=importlib.util.spec_from_file_location('guard',p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);n=0
with tempfile.TemporaryDirectory() as folder:
 root=Path(folder);(root/'verification').mkdir();assert m.output_directory(root,'verification/new').is_dir();n+=1
 (root/'verification/old').mkdir();(root/'verification/old/receipt.json').write_text('{}')
 for value in ['verification/old','verification/old/sub','../outside']:
  try:m.output_directory(root,value);raise AssertionError('unsafe output accepted')
  except ValueError:n+=1
 (root/'verification/escape').symlink_to(root.parent,target_is_directory=True)
 try:m.output_directory(root,'verification/escape/out');raise AssertionError('symlink accepted')
 except ValueError:n+=1
print(json.dumps({'status':'PASS','assertions':n}))
