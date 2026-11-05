"""Allow an explicit, hash-bound presentation revalidation; retain original receipt history."""
from pathlib import Path
import hashlib,json
PRESENTATION_FILES={'public/analysis_workspace.php'}
def scoped_revalidation(root,original_path,original,changed,missing,amendment_path):
 root=Path(root)
 if not changed or missing:return None
 target=root/amendment_path
 if not target.is_file():return None
 amendment=json.loads(target.read_text())
 if amendment.get('status')!='PASS':return None
 hashes=amendment.get('sha256')
 if not isinstance(hashes,dict) or not hashes:return None
 def current(path):
  f=(root/path).resolve()
  return f.is_relative_to(root.resolve()) and f.is_file() and hashlib.sha256(f.read_bytes()).hexdigest()
 if any(current(path)!=digest for path,digest in hashes.items()):return None
 for item in amendment.get('scoped_revalidations',[]):
  if item.get('receipt')!=original_path:continue
  if item.get('receipt_sha256')!=hashlib.sha256((root/original_path).read_bytes()).hexdigest():continue
  files=item.get('files',{})
  if set(files)!=set(changed) or not set(files)<=PRESENTATION_FILES:continue
  checks=item.get('checks',[])
  if not checks or not all(path in hashes for path in checks):continue
  if any(not isinstance(files[p],dict) or files[p].get('before')!=original.get('sha256',{}).get(p) or files[p].get('after')!=hashes.get(p) or current(p)!=files[p].get('after') for p in files):continue
  return {'receipt':amendment_path,'scope':'Only listed presentation files; original receipt and changed-source history retained','files':sorted(files),'checks':checks}
 return None
