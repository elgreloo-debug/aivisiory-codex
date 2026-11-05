"""Extract actual PDF text; verify unknown HTTP states do not become broken-link recommendations."""
from pathlib import Path
from pypdf import PdfReader
import json,argparse,sys
root=Path(__file__).resolve().parents[1];sys.path.insert(0,str(root/'scripts'));from proof_output_guard import output_directory
parser=argparse.ArgumentParser();parser.add_argument('--folder',default='verification/link-responses-2026-11-05/pdf');parser.add_argument('--report-dir');args=parser.parse_args();folder=(root/args.folder).resolve();assert (root/'verification').resolve() in folder.parents;report_dir=output_directory(root,args.report_dir or str(folder));results=[]
for path in sorted(folder.glob('*.pdf')):
 _,status,lang=path.stem.split('-');status=int(status);reader=PdfReader(path,strict=True);text=' '.join(' '.join(p.extract_text() for p in reader.pages).split())
 assert 'USER_IMPORTED_DATA' in text and '2026-11-01T12:00:00Z' in text,(path.name,'capture provenance')
 assert {'en':'Missing responses remain unknown.','ru':'Отсутствующие ответы остаются неизвестными.','uk':'Відсутні відповіді залишаються невідомими.'}[lang] in text,(path.name,'localized scope')
 assert ('BROKEN_LINK_TARGET' in text)==(status==404),(path.name,'invented/missing recommendation')
 if status in [429,503]:assert {'en':'Not measured','ru':'Не измерено','uk':'Не виміряно'}[lang] in text,(path.name,'unknown value lost')
 results.append({'file':path.name,'status':'PASS','pages':len(reader.pages),'scope_localized':True,'unknown_not_zero':status in [429,503]})
assert len(results)==12
(report_dir/'semantic-text.json').write_text(json.dumps({'status':'PASS','files':results},ensure_ascii=False,indent=2)+'\n');print('PASS12 PDF semantic/source checks')
