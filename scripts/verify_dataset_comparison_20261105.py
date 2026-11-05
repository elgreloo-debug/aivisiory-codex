"""Targeted, serialized offline comparison gates; reuse completed phases with --only."""
from pathlib import Path
import argparse,json,os,re,subprocess,sys
root=Path(__file__).resolve().parents[1];p=argparse.ArgumentParser();p.add_argument('--only',choices=['unit','integration','browser','browser-smoke','pdf'],required=True);p.add_argument('--out',default='verification/dataset-comparison-2026-11-05');args=p.parse_args()
if not re.fullmatch(r'verification/[a-zA-Z0-9_-]+',args.out):raise SystemExit('INVALID_OUTPUT_PATH')
out=root/args.out
if (out/'receipt.json').exists():raise SystemExit('REFUSE_SEALED_OUTPUT')
out.mkdir(parents=True,exist_ok=True);env=os.environ.copy()
for key in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:env.pop(key,None)
compose=['docker','--host=unix:///var/run/docker.sock','compose','-p','aivisiory-audit-20261103','--env-file','.local/audit-2026-11-03.env','-f','infra/compose.cloud.yml']
commands=[]
if args.only in ['unit','integration','browser','browser-smoke']:
 image='aivisiory-browser:v513' if args.only in ['browser','browser-smoke'] else 'aivisiory-dev:php83';commands.append([sys.executable,'scripts/check_docker_headroom.py','--image',image])
 runner=compose+(['-f','infra/compose.browser-runner.yml'] if args.only in ['browser','browser-smoke'] else [])+['run','--rm','--no-deps','--user','1000:1000','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_COMPARISON_OUT='+args.out,'runner']
 if args.only=='browser-smoke':runner=runner[:-1]+['-e','AIVISIORY_COMPARISON_BROWSER_SMOKE=YES','runner']
 commands.append(runner+(['python3','tests/browser_dataset_comparison_20261105.py'] if args.only in ['browser','browser-smoke'] else ['php',('tests/integration/' if args.only=='integration' else 'tests/')+'dataset_comparison_20261105.php']))
else:
 for directory,expected in [('pdf',9),('http-pdf',3),('smoke-pdf',1)]:
  commands.append([sys.executable,'tests/check_tagged_pdfs.py','--folder',args.out+'/'+directory,'--expected',str(expected),'--require-ua-metadata'])
  commands.append([sys.executable,'scripts/validate_service_pdfua_20261104.py','--folder',args.out+'/'+directory,'--expected',str(expected),'--validator',str(root/'.local/test-tools/verapdf/verapdf')])
 commands.append([sys.executable,'tests/check_dataset_comparison_pdfs_20261105.py','--out',args.out])
results=[]
for n,command in enumerate(commands):
 result=subprocess.run(command,cwd=root,env=env,text=True,stdout=subprocess.PIPE,stderr=subprocess.STDOUT);log=out/(args.only+'-'+str(n)+'.log');log.write_text(result.stdout);results.append({'command':command,'exit_code':result.returncode,'log':str(log.relative_to(root))});print(args.only,n,result.returncode,flush=True)
 if result.returncode:break
(out/(args.only+'-gates.json')).write_text(json.dumps(results,ensure_ascii=False,indent=2)+'\n');raise SystemExit(any(row['exit_code'] for row in results))
