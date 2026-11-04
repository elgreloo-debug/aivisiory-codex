"""Poppler geometry gate for every representative service/locale PDF page."""
from pathlib import Path
import argparse,subprocess,json,xml.etree.ElementTree as ET
root=Path(__file__).resolve().parents[1];p=argparse.ArgumentParser();p.add_argument('--folder',required=True);p.add_argument('--expected',required=True,type=int);a=p.parse_args();folder=(root/a.folder).resolve();assert (root/'verification').resolve() in folder.parents
files=sorted(folder.glob('*.pdf'));assert len(files)==a.expected;rows=[]
for f in files:
 tree=ET.fromstring(subprocess.check_output(['pdftotext','-bbox-layout',str(f),'-']));pages=0;words=0
 for page in tree.iter('{http://www.w3.org/1999/xhtml}page'):
  pages+=1;w,h=float(page.attrib['width']),float(page.attrib['height'])
  for word in page.iter('{http://www.w3.org/1999/xhtml}word'):
   words+=1;x0,y0,x1,y1=[float(word.attrib[k]) for k in ['xMin','yMin','xMax','yMax']];assert x0>=-.5 and y0>=-.5 and x1<=w+.5 and y1<=h+.5,(f.name,word.text)
 assert pages and words;rows.append({'file':f.name,'pages':pages,'words':words,'status':'PASS'})
(folder/'geometry.json').write_text(json.dumps({'scope':'Independent page bounds only; not full visual acceptance','results':rows},ensure_ascii=False,indent=2)+'\n');print('PASS',len(rows),'service PDF geometry cases')
