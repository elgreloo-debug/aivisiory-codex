"""Independent veraPDF PDF/UA-1 machine gate, explicitly excluding human certification."""
from pathlib import Path
import argparse,subprocess,json,hashlib
from proof_output_guard import output_directory
root=Path(__file__).resolve().parents[1];p=argparse.ArgumentParser();p.add_argument('--folder',required=True);p.add_argument('--expected',type=int,required=True);p.add_argument('--validator',required=True);p.add_argument('--report-dir');args=p.parse_args();folder=(root/args.folder).resolve();assert (root/'verification').resolve() in folder.parents
report_dir=output_directory(root,args.report_dir or str(folder));files=sorted(folder.glob('*.pdf'));assert len(files)==args.expected
result=subprocess.run([args.validator,'--flavour','ua1','--format','json',str(folder)],text=True,capture_output=True,timeout=240)
(report_dir/'verapdf-report.json').write_text(result.stdout);(report_dir/'verapdf-stderr.log').write_text(result.stderr)
report=json.loads(result.stdout)['report'];rows=[]
for job in report['jobs']:
 checks=job['validationResult'];assert len(checks)==1
 v=checks[0];rows.append({'file':Path(job['itemDetails']['name']).name,'compliant':v['compliant'],'passed_rules':v['details']['passedRules'],'failed_rules':v['details']['failedRules'],'profile':v['profileName']})
assert len(rows)==args.expected
summary={'validator_build':report['buildInformation'],'scope':'Independent PDF/UA-1 machine profile only; not visual/semantic/screen-reader or full service acceptance','files':rows,'sha256':{f.name:hashlib.sha256(f.read_bytes()).hexdigest() for f in files},'passed':sum(r['compliant'] for r in rows),'failed':sum(not r['compliant'] for r in rows),'exit_code':result.returncode}
(report_dir/'pdfua-machine-summary.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'files':len(rows),'passed':summary['passed'],'failed':summary['failed'],'validator_exit':result.returncode}))
raise SystemExit(bool(summary['failed']) or result.returncode!=0)
