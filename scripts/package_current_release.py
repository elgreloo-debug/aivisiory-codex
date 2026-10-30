#!/usr/bin/env python3
"""Create a complete reproducible source handoff without local secrets or caches."""
from pathlib import Path
import hashlib,json,zipfile
root=Path(__file__).resolve().parents[1];out=Path('/workspace/deliverables');out.mkdir(exist_ok=True)
archive=out/'AIVisiory_current_v523.zip'
def include(p:Path)->bool:
 rel=p.relative_to(root)
 return p.is_file() and not p.is_symlink() and not any(x in {'.local','.git','__pycache__','deliverables'} for x in rel.parts) and p.name!='.env' and not p.name.endswith(('.pyc','.local.env'))
files=[]
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED,compresslevel=6) as z:
 for p in sorted(root.rglob('*')):
  if not include(p):continue
  rel=str(p.relative_to(root));data=p.read_bytes();files.append({'path':rel,'bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()})
  item=zipfile.ZipInfo('AIVisiory/'+rel);item.date_time=(2026,10,30,12,0,0);item.compress_type=zipfile.ZIP_DEFLATED;item.external_attr=0o100644<<16;z.writestr(item,data)
with zipfile.ZipFile(archive) as z:
 assert z.testzip() is None
 for item in files:assert hashlib.sha256(z.read('AIVisiory/'+item['path'])).hexdigest()==item['sha256']
 assert not any('/.local/' in n or n.endswith('/.env') for n in z.namelist())
sha=hashlib.sha256(archive.read_bytes()).hexdigest();result={'archive':archive.name,'sha256':sha,'bytes':archive.stat().st_size,'files':len(files),'zip_crc':'PASS','file_hashes':'PASS','local_secrets_excluded':True,'production':'NO-GO'}
(out/'AIVisiory_current_v523.sha256').write_text(sha+'  '+archive.name+'\n');(out/'AIVisiory_current_v523.archive-check.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n');print(json.dumps(result,ensure_ascii=False))
