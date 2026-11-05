"""Targeted evidence regression; explicit output and no historical writes by unit tests."""
from pathlib import Path
import subprocess,json,argparse,os,re
root=Path(__file__).resolve().parents[1]
names=['html_factor_oracles_20261105.php','html_factor_chain_20261105.php','test_international_seo_evidence_v365.php','test_international_factor_integrity_v425.php','test_answer_structure_v371.php','test_brand_consistency_v377.php','test_brand_unicode_boundaries_v381.php','test_trust_provenance_v370.php','test_markup_factor_evidence_v472.php','factor_presentation.php','service_semantic_matrix.php','commerce_factor_oracles_20261104.php','commerce_factor_chain_20261104.php','factor_oracles_20261103.php']
p=argparse.ArgumentParser();p.add_argument('--only',choices=names);p.add_argument('--out',default='verification/html-factors-2026-11-05');args=p.parse_args()
assert re.fullmatch(r'verification/[a-zA-Z0-9_/-]+',args.out) and '..' not in args.out
out=root/args.out
if (out/'receipt.json').exists():raise SystemExit('REFUSE_FINALIZED_SNAPSHOT')
out.mkdir(parents=True,exist_ok=True);env=os.environ.copy()
for key in ['AIVISIORY_FACTOR_ORACLE_OUT','AIVISIORY_SEMANTIC_OUT']:env.pop(key,None)
env['AIVISIORY_HTML_FACTOR_OUT']=args.out;env['AIVISIORY_COMMERCE_FACTOR_OUT']=args.out+'/commerce-revalidated';rows=[]
for i,name in enumerate(names):
 if args.only and name!=args.only:continue
 cmd=['php','tests/'+name];r=subprocess.run(cmd,cwd=root,env=env,capture_output=True,text=True,timeout=180);(out/f'gate-{i}.log').write_text(r.stdout+r.stderr);rows.append({'command':cmd,'exit':r.returncode});print(i,r.returncode,flush=True)
 if r.returncode:break
(out/('gates-single-'+Path(args.only).stem+'.json' if args.only else 'gates.json')).write_text(json.dumps(rows,indent=2)+'\n')
raise SystemExit(any(row['exit'] for row in rows))
