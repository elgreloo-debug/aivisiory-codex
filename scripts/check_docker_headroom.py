"""Read-only local Docker disk preflight. Never prunes images, volumes or files."""
from pathlib import Path
import argparse,json,os,subprocess
p=argparse.ArgumentParser();p.add_argument('--image',required=True);p.add_argument('--reserve-mib',type=int,default=512);args=p.parse_args()
if args.reserve_mib<0:p.error('reserve-mib must be nonnegative')
env=os.environ.copy()
for key in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:env.pop(key,None)
base=['docker','--host=unix:///var/run/docker.sock']
def query(*cmd):return subprocess.check_output(base+list(cmd),env=env,text=True).strip()
driver=query('info','--format','{{.Driver}}');size=int(query('image','inspect','--format','{{.Size}}',args.image));assert size>0
# VFS copies the image into init and writable roots; keep room for DB/temp writes.
required=size*(2 if driver=='vfs' else 1)+args.reserve_mib*1024*1024
data_root=query('info','--format','{{.DockerRootDir}}');fs=os.statvfs(data_root);available=fs.f_bavail*fs.f_frsize
result={'status':'PASS' if available>=required else 'BLOCKED_LOW_DISK','driver':driver,'docker_data_root':data_root,'image':args.image,'available_bytes':available,'required_bytes':required,'reserve_mib':args.reserve_mib,'scope':'One additional runner only; serialize runners and account separately for additional services'}
print(json.dumps(result));raise SystemExit(0 if available>=required else 2)
