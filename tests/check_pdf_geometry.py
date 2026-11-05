#!/usr/bin/env python3
"""Independent Poppler text-boundary checks; contact sheets aid bounded visual review."""
from pathlib import Path
import subprocess,json,argparse,xml.etree.ElementTree as ET
from PIL import Image,ImageDraw
import sys
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'scripts'))
from proof_output_guard import output_directory
root=Path(__file__).resolve().parents[1];parser=argparse.ArgumentParser();parser.add_argument('--all-files',action='store_true');parser.add_argument('--report-dir');parser.add_argument('--folder',default='verification/tagged-pdf-2026-11-03');args=parser.parse_args();folder=(root/args.folder).resolve();assert (root/'verification').resolve() in folder.parents;work=root/'work'/folder.parent.name/folder.name;work.mkdir(parents=True,exist_ok=True);rows=[];report_dir=output_directory(root,args.report_dir or str(folder.relative_to(root)))
for pdf in sorted(folder.glob('*.pdf')):
 p=subprocess.run(['pdftotext','-bbox-layout',str(pdf),'-'],capture_output=True,check=True);tree=ET.fromstring(p.stdout);words=0;pages=0
 for page in tree.iter('{http://www.w3.org/1999/xhtml}page'):
  pages+=1;w=float(page.attrib['width']);h=float(page.attrib['height'])
  for word in page.iter('{http://www.w3.org/1999/xhtml}word'):
   words+=1;x0,y0,x1,y1=[float(word.attrib[k]) for k in ['xMin','yMin','xMax','yMax']];assert x0>=-0.5 and y0>=-0.5 and x1<=w+.5 and y1<=h+.5,(pdf.name,word.text,word.attrib)
 assert pages>0 and words>0;rows.append({'file':pdf.name,'pages':pages,'words':words,'page_bounds':'PASS'})
if args.all_files:
 thumbs=[]
 for pdf in sorted(folder.glob('*.pdf')):
  name=pdf.stem;dest=work/name
  subprocess.run(['pdftoppm','-scale-to','600','-png',str(pdf),str(dest)],capture_output=True,check=True,timeout=120)
  for page in sorted(work.glob(name+'-*.png')):thumbs.append((page.stem,Image.open(page).convert('RGB')))
 for start in range(0,len(thumbs),12):
  group=thumbs[start:start+12];canvas=Image.new('RGB',(4*450,((len(group)+3)//4)*660),'#dce3ec');draw=ImageDraw.Draw(canvas)
  for i,(name,img) in enumerate(group):
   img.thumbnail((440,625));x=(i%4)*450+5;y=(i//4)*660+25;canvas.paste(img,(x,y));draw.text((x,y-19),name,fill='black')
  canvas.save(work/('contact-'+str(start//12+1)+'.png'))
else:
 services=json.loads((root/'config/services.json').read_text());thumbs=[]
 for service in services:
  name=service['id'];pdf=folder/(name+'-ru.pdf');dest=work/name;subprocess.run(['pdftoppm','-f','1','-singlefile','-scale-to','360','-png',str(pdf),str(dest)],capture_output=True,check=True);thumbs.append((name,Image.open(dest.with_suffix('.png')).convert('RGB')))
 canvas=Image.new('RGB',(5*270,7*410),'#dce3ec');draw=ImageDraw.Draw(canvas)
 for i,(name,img) in enumerate(thumbs):
  img.thumbnail((260,375));x=(i%5)*270+5;y=(i//5)*410+25;canvas.paste(img,(x,y));draw.text((x,y-19),name,fill='black')
 canvas.save(work/'services-35-ru-first-pages.png')
 for lang in ['en','ru','uk']:
  subprocess.run(['pdftoppm','-f','1','-singlefile','-scale-to','1100','-png',str(folder/('gsc-'+lang+'.pdf')),str(work/('gsc-'+lang))],capture_output=True,check=True)
report={'scope':'Poppler word bounding boxes for every exported page; contact sheets/previews for selected input mode; not complete visual/PDF-UA certification','pdfs':len(rows),'pages':sum(r['pages'] for r in rows),'results':rows}
(report_dir/'geometry-checks.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');print('PASS',len(rows),'PDFs,',report['pages'],'pages, no text outside page bounds')
