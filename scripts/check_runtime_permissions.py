"""Audit/repair tracked runtime code permissions; private/untracked files are never changed."""
from pathlib import Path
import argparse,json,stat,subprocess
root=Path(__file__).resolve().parents[1];parser=argparse.ArgumentParser();parser.add_argument('--apply',action='store_true');args=parser.parse_args()
allowed={'public','src','config','resources','content'};files=[];dirs={root:0o711}
for raw in subprocess.check_output(['git','ls-files','--stage','-z'],cwd=root).split(b'\0'):
 if not raw:continue
 meta,name=raw.decode().split('\t',1);mode=meta.split()[0];parts=Path(name).parts
 if not(parts[0] in allowed or name in ['.htaccess','index.php']):continue
 path=root/name
 if mode=='120000' or path.is_symlink():continue
 if not path.is_file():raise SystemExit('MISSING_TRACKED_RUNTIME_FILE '+name)
 files.append((path,0o755 if mode=='100755' else 0o644))
 for parent in path.parents:
  if parent==root:break
  if root not in parent.parents or parent.is_symlink():raise SystemExit('UNSAFE_RUNTIME_PARENT')
  dirs[parent]=0o755
changes=[]
for path,expected in list(dirs.items())+files:
 actual=stat.S_IMODE(path.stat().st_mode)
 if actual!=expected:
  changes.append({'path':str(path.relative_to(root)) or '.','before':oct(actual),'after':oct(expected)})
  if args.apply:path.chmod(expected)
private=root/'.local'
if private.exists() and stat.S_IMODE(private.stat().st_mode)&0o077:raise SystemExit('PRIVATE_DIRECTORY_TOO_OPEN')
for path in private.glob('*.env'):
 if stat.S_IMODE(path.stat().st_mode)&0o077:raise SystemExit('PRIVATE_ENV_TOO_OPEN')
result={'status':'PASS' if args.apply or not changes else 'NEEDS_REPAIR','applied':args.apply,'runtime_files':len(files),'runtime_directories':len(dirs),'changes':changes,'private_files':'not modified; .local/env permissions checked'}
print(json.dumps(result));raise SystemExit(0 if args.apply or not changes else 2)
