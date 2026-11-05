"""Forged, stale and overly broad amendments must not refresh an algorithm proof."""
from pathlib import Path
import copy,hashlib,importlib.util,json,tempfile
spec=importlib.util.spec_from_file_location('freshness',Path(__file__).resolve().parents[1]/'scripts/proof_freshness.py');module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
checks=0
def ok(value):
 global checks
 assert value
 checks+=1
with tempfile.TemporaryDirectory() as folder:
 root=Path(folder);old_path='verification/old/receipt.json';new_path='verification/new/receipt.json';ui='public/analysis_workspace.php';proof='verification/new/browser.json'
 for f,text in [(ui,'new presentation'),(proof,'{"completed":true}'),('src/calculator.php','new calculation')]:
  path=root/f;path.parent.mkdir(parents=True,exist_ok=True);path.write_text(text)
 sha=lambda f:hashlib.sha256((root/f).read_bytes()).hexdigest()
 original={'status':'PASS','sha256':{ui:hashlib.sha256(b'old presentation').hexdigest(),'src/calculator.php':hashlib.sha256(b'old calculation').hexdigest()}}
 (root/old_path).parent.mkdir(parents=True);(root/old_path).write_text(json.dumps(original));(root/new_path).parent.mkdir(parents=True,exist_ok=True)
 base={'status':'PASS','sha256':{ui:sha(ui),proof:sha(proof)},'scoped_revalidations':[{'receipt':old_path,'receipt_sha256':sha(old_path),'files':{ui:{'before':original['sha256'][ui],'after':sha(ui)}},'checks':[proof]}]}
 def run(data,changed=None,missing=None):
  (root/new_path).write_text(json.dumps(data));return module.scoped_revalidation(root,old_path,original,[ui] if changed is None else changed,[] if missing is None else missing,new_path)
 ok(run(base) is not None)
 ok(run(base,missing=['lost.pdf']) is None)
 ok(run(base,changed=[ui,'src/calculator.php']) is None)
 for mutate in [lambda x:x.update(status='FAIL'),lambda x:x['sha256'].update({ui:'0'*64}),lambda x:x['sha256'].update({proof:'0'*64}),lambda x:x['scoped_revalidations'][0].update(receipt_sha256='0'*64),lambda x:x['scoped_revalidations'][0]['files'][ui].update(before='0'*64),lambda x:x['scoped_revalidations'][0]['files'][ui].update(after='0'*64),lambda x:x['scoped_revalidations'][0].update(checks=[]),lambda x:x['scoped_revalidations'][0].update(checks=['missing.json'])]:
  bad=copy.deepcopy(base);mutate(bad);ok(run(bad) is None)
 bad=copy.deepcopy(base);bad['sha256']['src/calculator.php']=sha('src/calculator.php');bad['scoped_revalidations'][0]['files']['src/calculator.php']={'before':original['sha256']['src/calculator.php'],'after':sha('src/calculator.php')};ok(run(bad,changed=[ui,'src/calculator.php']) is None)
 ok(module.scoped_revalidation(root,old_path,original,[ui],[],'verification/missing.json') is None)
print(json.dumps({'status':'PASS','assertions':checks,'scope':'Hash-bound presentation amendment; refuses stale/missing proofs, modified calculator and forged linkage'}))
