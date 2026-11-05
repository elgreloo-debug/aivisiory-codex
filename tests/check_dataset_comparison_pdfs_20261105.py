"""Independent PDF text and Poppler page geometry checks, including HTTP exports."""
from pathlib import Path
import argparse,json,subprocess,xml.etree.ElementTree as ET,sys
from pypdf import PdfReader
p=argparse.ArgumentParser();p.add_argument('--out',default='verification/dataset-comparison-2026-11-05');args=p.parse_args();root=Path(__file__).resolve().parents[1];sys.path.insert(0,str(root/'scripts'));from proof_output_guard import output_directory
folder=output_directory(root,args.out);assert (root/'verification').resolve() in folder.parents
files=sorted(folder.glob('pdf/*.pdf'))+sorted(folder.glob('http-pdf/*.pdf'))+sorted(folder.glob('smoke-pdf/*.pdf'));assert len(files)==13;results=[]
for path in files:
 reader=PdfReader(path,strict=True);text='\n'.join(page.extract_text() for page in reader.pages)
 lang=path.stem.rsplit('-',1)[1];limit={'en':'The PDF includes only the selected page of breakdowns.','ru':'В PDF включена только выбранная страница разрезов.','uk':'До PDF включено лише вибрану сторінку розрізів.'}[lang];assert limit in text,(path,'page scope missing')
 assert 'service-workbench-20261105-html' in text and 'Europe/Kyiv' in text,(path,'method/timezone missing')
 if path.stem.startswith('ga4'):
  assert 'USD' in text and 'Organic Search' in text and '100 → -50' in text and '0.3 → 1' in text,(path,'signed/fractional calculation missing')
 elif path.stem.startswith('gsc'):
  assert 'alpha' in text and '5 → 10' in text and 'old' in text and 'new' in text,(path,'group evidence missing')
 else:
  assert 'SAMPLE_SCOPE_MISMATCH' not in text,(path,'untranslated reason')
  assert {'en':'Timezone','ru':'Часовой пояс','uk':'Часовий пояс'}[lang] in text and '1 / 0' not in text
  assert 'UTC' in text and 'Europe/Kyiv' in text,(path,'mismatched timezones missing')
  assert '5 → 10' not in text,(path,'incomparable groups invented')
 xml=subprocess.check_output(['pdftotext','-bbox-layout',str(path),'-']);tree=ET.fromstring(xml);words=0
 for page in tree.iter('{http://www.w3.org/1999/xhtml}page'):
  w,h=float(page.attrib['width']),float(page.attrib['height'])
  for word in page.iter('{http://www.w3.org/1999/xhtml}word'):
   x0,y0,x1,y1=[float(word.attrib[k]) for k in ['xMin','yMin','xMax','yMax']];assert x0>=-.5 and y0>=-.5 and x1<=w+.5 and y1<=h+.5,(path.name,word.text);words+=1
 assert words>0
 results.append({'file':str(path.relative_to(folder)),'pages':len(reader.pages),'words':words,'semantic_text':'PASS','geometry':'PASS'})
(folder/'pdf-semantic-geometry.json').write_text(json.dumps({'status':'PASS','files':results,'scope':'Independent extraction, known numeric counterexamples and Poppler bounding boxes; not full visual or human PDF/UA acceptance'},ensure_ascii=False,indent=2)+'\n')
print('PASS',len(results),'comparison PDFs: independent text and geometry')
