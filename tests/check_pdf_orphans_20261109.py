"""Independent Poppler page check: diagnostic header plus at least two context lines."""
import argparse,json,pathlib,re,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[1]
p=argparse.ArgumentParser();p.add_argument('--folder',required=True);p.add_argument('--out',required=True);a=p.parse_args();folder=(ROOT/a.folder).resolve();out=(ROOT/a.out).resolve()
if not folder.is_relative_to(ROOT/'verification') or not out.is_relative_to(ROOT/'verification') or out.exists():raise RuntimeError('NEW_VERIFICATION_OUTPUT_REQUIRED')
for parent in out.parents:
 if parent==ROOT:break
 if (parent/'receipt.json').exists():raise RuntimeError('REFUSE_SEALED_OUTPUT')
rows=[]
for pdf in sorted(folder.glob('*.pdf')):
 pages=subprocess.check_output(['pdftotext','-layout',str(pdf),'-'],text=True).split('\f');count=0
 for page in pages:
  lines=[s.strip() for s in page.splitlines() if s.strip() and not re.match(r'^(?:Page|Страница|Сторінка)\s+\d+\s*/',s.strip())]
  for i,line in enumerate(lines):
   if re.match(r'^(?:[A-P][0-9]{2}|[A-Z][A-Z0-9_]+)\s+—',line):
    if len(lines)-i-1<2:raise AssertionError((pdf.name,line,'orphan'))
    count+=1
 rows.append({'file':pdf.name,'check_headers':count})
if not rows:raise RuntimeError('NO_PDFS')
out.parent.mkdir(parents=True,exist_ok=True);out.write_text(json.dumps({'status':'PASS','scope':'Independent Poppler page text:diagnostic headers retain at least two following nonempty lines on the same page; not full reading-order/human accessibility acceptance','files':len(rows),'results':rows},indent=2)+'\n')
print('PASS',len(rows),'PDFs; check headers',sum(r['check_headers'] for r in rows))
