#!/usr/bin/env python3
"""Independent Poppler text-boundary checks; contact sheets aid bounded visual review."""
from pathlib import Path
import subprocess,json,argparse,xml.etree.ElementTree as ET
from PIL import Image,ImageDraw
root=Path(__file__).resolve().parents[1];parser=argparse.ArgumentParser();parser.add_argument('--folder',default='verification/tagged-pdf-2026-11-03');args=parser.parse_args();folder=(root/args.folder).resolve();assert (root/'verification').resolve() in folder.parents;work=root/'work'/folder.parent.name/folder.name;work.mkdir(parents=True,exist_ok=True);rows=[]
for pdf in sorted(folder.glob('*.pdf')):
 p=subprocess.run(['pdftotext','-bbox-layout',str(pdf),'-'],capture_output=True,check=True);tree=ET.fromstring(p.stdout);words=0;pages=0
 for page in tree.iter('{http://www.w3.org/1999/xhtml}page'):
  pages+=1;w=float(page.attrib['width']);h=float(page.attrib['height'])
  for word in page.iter('{http://www.w3.org/1999/xhtml}word'):
   words+=1;x0,y0,x1,y1=[float(word.attrib[k]) for k in ['xMin','yMin','xMax','yMax']];assert x0>=-0.5 and y0>=-0.5 and x1<=w+.5 and y1<=h+.5,(pdf.name,word.text,word.attrib)
 assert pages>0 and words>0;rows.append({'file':pdf.name,'pages':pages,'words':words,'page_bounds':'PASS'})
services=json.loads((root/'config/services.json').read_text());thumbs=[]
for service in services:
 name=service['id'];pdf=folder/(name+'-ru.pdf');dest=work/name;subprocess.run(['pdftoppm','-f','1','-singlefile','-scale-to','360','-png',str(pdf),str(dest)],capture_output=True,check=True);thumbs.append((name,Image.open(dest.with_suffix('.png')).convert('RGB')))
canvas=Image.new('RGB',(5*270,7*410),'#dce3ec');draw=ImageDraw.Draw(canvas)
for i,(name,img) in enumerate(thumbs):
 img.thumbnail((260,375));x=(i%5)*270+5;y=(i//5)*410+25;canvas.paste(img,(x,y));draw.text((x,y-19),name,fill='black')
canvas.save(work/'services-35-ru-first-pages.png')
for lang in ['en','ru','uk']:
 subprocess.run(['pdftoppm','-f','1','-singlefile','-scale-to','1100','-png',str(folder/('gsc-'+lang+'.pdf')),str(work/('gsc-'+lang))],capture_output=True,check=True)
report={'scope':'Poppler word bounding boxes for every exported page; first-page contact sheet for35 RU services and GSC locale previews; not complete visual/PDF-UA certification','pdfs':len(rows),'pages':sum(r['pages'] for r in rows),'results':rows}
(folder/'geometry-checks.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');print('PASS',len(rows),'PDFs,',report['pages'],'pages, no text outside page bounds')
