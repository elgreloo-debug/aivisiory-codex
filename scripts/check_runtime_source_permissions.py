"""Read-only deployment preflight for tracked PHP/JS sources. Never chmods or reads content."""
from pathlib import Path,PurePosixPath
import json,stat,subprocess
ROOT=Path(__file__).resolve().parents[1]

def check(root,names):
    root=Path(root).resolve();issues=[];checked=0
    if not stat.S_IMODE(root.stat().st_mode)&0o001:issues.append({'path':'.','reason':'RUNTIME_ROOT_NOT_SEARCHABLE'})
    for name in names:
        rel=PurePosixPath(name)
        if rel.is_absolute() or '..' in rel.parts or not rel.parts or rel.parts[0] not in ['src','public'] or rel.suffix not in ['.php','.js']:continue
        path=root/name;chain=[path,*list(path.parents)[:len(rel.parts)-1]]
        if any(p.is_symlink() for p in chain):issues.append({'path':name,'reason':'SYMLINK_REQUIRES_REVIEW'});continue
        if not path.is_file():issues.append({'path':name,'reason':'MISSING'});continue
        checked+=1
        for p in chain:
            mode=stat.S_IMODE(p.stat().st_mode);required=0o001 if p.is_dir() else 0o004
            if not mode&required:issues.append({'path':str(p.relative_to(root)),'mode':oct(mode),'reason':'DIRECTORY_NOT_SEARCHABLE' if p.is_dir() else 'SOURCE_NOT_READABLE'})
    return {'status':'PASS' if not issues else 'FAIL','checked_sources':checked,'issues':issues,'mode_only':True,'modifies_permissions':False}

def main():
    names=subprocess.check_output(['git','ls-files','-z','--','src','public'],cwd=ROOT).decode().split('\0');r=check(ROOT,[n for n in names if n]);print(json.dumps(r,indent=2));return 0 if r['status']=='PASS' else 1
if __name__=='__main__':raise SystemExit(main())
