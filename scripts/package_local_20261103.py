#!/usr/bin/env python3
"""Package the current local source/evidence without secrets, scratch inputs or old ZIPs."""
from pathlib import Path
import hashlib,json,zipfile,subprocess,argparse,datetime
root=Path(__file__).resolve().parents[1]
out=Path('/codex/browser/projectless/0001-thread/output');out.mkdir(parents=True,exist_ok=True)
parser=argparse.ArgumentParser();parser.add_argument('--name',default='AIVisiory_local_2026-11-03.zip');parser.add_argument('--date',default='2026-11-03');args=parser.parse_args()
delivery_date=datetime.date.fromisoformat(args.date)
if Path(args.name).name!=args.name or not args.name.endswith('.zip'):raise SystemExit('INVALID_ARCHIVE_NAME')
archive=out/args.name
if archive.exists():raise SystemExit('REFUSE_EXISTING_ARCHIVE')
excluded={'.git','.local','work','__pycache__','deliverables'}
def include(p):
 rel=p.relative_to(root)
 return p.is_file() and not p.is_symlink() and not any(x in excluded for x in rel.parts) and p.name!='.env' and not p.name.endswith(('.pyc','.local.env','.zip','.tar','.gz'))
files=[]
with zipfile.ZipFile(archive,'x',zipfile.ZIP_DEFLATED,compresslevel=6) as z:
 for p in sorted(root.rglob('*')):
  if not include(p):continue
  rel=str(p.relative_to(root));data=p.read_bytes();files.append({'path':rel,'bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()})
  info=zipfile.ZipInfo('AIVisiory/'+rel,(delivery_date.year,delivery_date.month,delivery_date.day,12,0,0));info.compress_type=zipfile.ZIP_DEFLATED;info.external_attr=0o100644<<16;z.writestr(info,data)
 manifest={'date':delivery_date.isoformat(),'base_git_head':subprocess.check_output(['git','rev-parse','HEAD'],cwd=root,text=True).strip(),'includes_local_working_tree_changes':True,'production':'NO-GO','fully_accepted_services':0,'fully_accepted_factors':0,'excluded':['.git','.local','work','caches','environment secrets','embedded historical archives (retained in original workspace)'],'files':files}
 z.writestr('AIVisiory/LOCAL_DELIVERY_MANIFEST.json',json.dumps(manifest,ensure_ascii=False,indent=2)+'\n')
with zipfile.ZipFile(archive) as z:
 assert z.testzip() is None
 for f in files:assert hashlib.sha256(z.read('AIVisiory/'+f['path'])).hexdigest()==f['sha256']
 assert not any(any(part in excluded for part in Path(n).parts) or n.endswith('/.env') for n in z.namelist())
sha=hashlib.sha256(archive.read_bytes()).hexdigest();result={'archive':archive.name,'bytes':archive.stat().st_size,'source_files':len(files),'zip_crc':'PASS','all_file_sha256':'PASS','sha256':sha,'production':'NO-GO'}
(out/(archive.name+'.sha256')).write_text(sha+'  '+archive.name+'\n')
(out/(archive.stem+'.archive-check.json')).write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n')
print(json.dumps(result,ensure_ascii=False))
