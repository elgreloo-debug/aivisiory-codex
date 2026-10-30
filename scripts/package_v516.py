#!/usr/bin/env python3
"""Create a reviewable source/evidence handoff; omit local credentials and regenerable caches."""
from pathlib import Path
import ast,difflib,hashlib,json,zipfile
root=Path(__file__).resolve().parents[1];out=Path('/workspace/deliverables');out.mkdir(exist_ok=True)
base=out/'AIVisiory_v515.zip';evidence=root/'verification/v516'
assert hashlib.sha256(base.read_bytes()).hexdigest()=='6a9b7804dd4e69995275d6b83327e3b8ec793fe0d3e39d6f77d40a1396e35af1'
def include(p):
 rel=p.relative_to(root)
 return p.is_file() and not p.is_symlink() and not any(k in ['.local','.git','__pycache__','deliverables'] for k in rel.parts) and p.name!='.env' and not p.name.endswith(('.local.env','.pyc')) and str(rel)!='verification/v513/prototype-rendered.json'
with zipfile.ZipFile(base) as z:original={str(Path(n).relative_to('AIVisiory')):z.read(n) for n in z.namelist() if not n.endswith('/')}
changes=[];patch=[]
for p in sorted(root.rglob('*')):
 if not include(p):continue
 n=str(p.relative_to(root));b=p.read_bytes();a=original.get(n)
 if a==b or n in ['FILE_MANIFEST_v516.json','verification/v516/CHANGED_FILES_v516.json']:continue
 changes.append({'path':n,'change':'ADDED' if a is None else 'MODIFIED','sha256':hashlib.sha256(b).hexdigest()})
 if not n.startswith(('verification/','audit/')):
  try:left=(a or b'').decode('utf-8');right=b.decode('utf-8')
  except UnicodeDecodeError:continue
  if '\0' in left or '\0' in right:continue
  for line in difflib.unified_diff(left.splitlines(True),right.splitlines(True),fromfile='a/'+n if a is not None else '/dev/null',tofile='b/'+n):patch.append(line if line.endswith('\n') else line+'\n\\ No newline at end of file\n')
missing=[n for n in original if not (root/n).exists()]
if missing:raise RuntimeError('Missing preserved source paths: '+str(missing))
(evidence/'CHANGED_FILES_v516.json').write_text(json.dumps({'baseline':'v515','changes':changes,'missing_original_paths':missing},ensure_ascii=False,indent=2))
(out/'AIVisiory_v516.patch').write_text(''.join(patch))
files=[{'path':str(p.relative_to(root)),'bytes':p.stat().st_size,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()} for p in sorted(root.rglob('*')) if include(p) and p.name!='FILE_MANIFEST_v516.json']
(root/'FILE_MANIFEST_v516.json').write_text(json.dumps({'version':'v516','self_excluded':True,'files':files},ensure_ascii=False,indent=2))
archive=out/'AIVisiory_v516.zip'
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED,compresslevel=6) as z:
 for p in sorted(root.rglob('*')):
  if include(p):
   i=zipfile.ZipInfo('AIVisiory/'+str(p.relative_to(root)));i.date_time=(2026,10,29,12,0,0);i.compress_type=zipfile.ZIP_DEFLATED;i.external_attr=0o100644<<16;z.writestr(i,p.read_bytes())
with zipfile.ZipFile(archive) as z:
 assert z.testzip() is None
 for f in files:assert hashlib.sha256(z.read('AIVisiory/'+f['path'])).hexdigest()==f['sha256']
 for n in z.namelist():
  if n.endswith('.json'):json.loads(z.read(n).decode('utf-8-sig'))
  elif n.endswith('.py'):ast.parse(z.read(n).decode('utf-8-sig'))
  assert '/.local/' not in n and not n.endswith('/.env')
 count=len(z.namelist())
sha=hashlib.sha256(archive.read_bytes()).hexdigest();(out/'AIVisiory_v516.zip.sha256').write_text(sha+'  AIVisiory_v516.zip\n')
result={'archive':archive.name,'sha256':sha,'bytes':archive.stat().st_size,'files':count,'zip_crc':'PASS','manifest_hashes':'PASS','json_python_parse':'PASS','source_paths_preserved':True,'production':'NO-GO'}
(out/'AIVisiory_v516.archive-check.json').write_text(json.dumps(result,indent=2))
report=(root/'docs/AUDIT_v516_RU.md').read_text()+'\n\n## Проверенный архив\n\nSHA-256: `'+sha+'`\n\nПолный ZIP: AIVisiory_v516.zip. Исходный v515 не изменён.\n\n## Полный список source/doc/config/test изменений\n\n'
for x in changes:
 if not x['path'].startswith(('verification/','audit/')):report+='- '+x['change']+' `'+x['path']+'`\n'
(out/'AIVisiory_v516_REPORT_RU.md').write_text(report)
print(json.dumps(result))
