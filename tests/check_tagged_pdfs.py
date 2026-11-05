#!/usr/bin/env python3
"""Independent pypdf structure-tree and reading-order checks, not PDF/UA certification."""
from pathlib import Path
import json,argparse,xml.etree.ElementTree as ET,sys
from pypdf import PdfReader
from pypdf.generic import ContentStream
root=Path(__file__).resolve().parents[1];sys.path.insert(0,str(root/'scripts'));from proof_output_guard import output_directory
parser=argparse.ArgumentParser();parser.add_argument('--folder',default='verification/tagged-pdf-2026-11-03');parser.add_argument('--expected',type=int,default=109);parser.add_argument('--require-ua-metadata',action='store_true');parser.add_argument('--report-dir');args=parser.parse_args();folder=(root/args.folder).resolve();assert (root/'verification').resolve() in folder.parents;results=[];report_dir=output_directory(root,args.report_dir or str(folder))
for path in sorted(folder.glob('*.pdf')):
 reader=PdfReader(path,strict=True);catalog=reader.trailer['/Root'];tree=catalog['/StructTreeRoot'];doc=tree['/K'][0].get_object();assert catalog['/MarkInfo']['/Marked'];assert catalog['/Lang'] in ['en','ru','uk'];assert reader.metadata.title
 assert doc['/S']=='/Document';assert doc['/K'][0].get_object()['/S']=='/H1';assert doc.raw_get('/P').idnum==tree.indirect_reference.idnum
 nums=tree['/ParentTree']['/Nums'];parents={int(nums[i]):nums[i+1] for i in range(0,len(nums),2)};page_ids={page.indirect_reference.idnum:i for i,page in enumerate(reader.pages)};mcids={};artifact_text=0
 for i,page in enumerate(reader.pages):
  assert page['/Tabs']=='/S';assert page['/StructParents']==i;stack=[];seen=set()
  for operands,op in ContentStream(page.get_contents(),reader).operations:
   if op==b'BMC':stack.append((str(operands[0]),None))
   elif op==b'BDC':
    tag,props=operands;cid=int(props['/MCID']);assert cid not in seen;seen.add(cid);stack.append((str(tag),cid))
   elif op==b'EMC':assert stack;stack.pop()
   elif op==b'Tj' and operands and len(operands[0]):
    assert stack,'unmarked text';artifact_text+=stack[-1][0]=='/Artifact'
  assert not stack;assert seen==set(range(len(parents[i])));mcids[i]=seen
  assert page.extract_text().strip(),'no extractable Unicode text'
 referenced=set();spanning=False
 for element_ref in doc['/K']:
  element=element_ref.get_object();assert element.raw_get('/P').idnum==doc.indirect_reference.idnum;assert element['/S'] in ['/H1','/H2','/P'];pages=set()
  for mcr in element['/K']:
   assert mcr['/Type']=='/MCR';i=page_ids[mcr.raw_get('/Pg').idnum];cid=int(mcr['/MCID']);assert cid in mcids[i];assert parents[i][cid].idnum==element_ref.idnum;assert (i,cid) not in referenced;referenced.add((i,cid));pages.add(i)
  spanning|=len(pages)>1
 if args.require_ua_metadata:
  roles=[ref.get_object()['/S'] for ref in doc['/K']];assert roles.count('/H1')==1 and '/H2' in roles
  metadata=catalog['/Metadata'].get_object();assert metadata['/Type']=='/Metadata' and metadata['/Subtype']=='/XML'
  xmp=ET.fromstring(metadata.get_data());assert xmp.find('.//{http://www.aiim.org/pdfua/ns/id/}part').text=='1'
  assert xmp.find('.//{http://purl.org/dc/elements/1.1/}title/{http://www.w3.org/1999/02/22-rdf-syntax-ns#}Alt/{http://www.w3.org/1999/02/22-rdf-syntax-ns#}li').text==reader.metadata.title
 assert len(referenced)==sum(map(len,mcids.values()));assert artifact_text>=2*len(reader.pages)
 if path.name.startswith('wrapped-'):assert spanning and len(reader.pages)>1
 results.append({'file':path.name,'pages':len(reader.pages),'marked_text_spans':len(referenced),'paragraph_crosses_pages':spanning,'status':'PASS'})
assert len(results)==args.expected,f'Expected {args.expected} reports, got {len(results)}'
report={'scope':'Independent pypdf parse, Unicode extraction, complete parent-tree/MCID coverage and paragraph order; not visual, screen-reader or ISO PDF/UA acceptance','pdfs':len(results),'fully_certified_services':0,'results':results}
(report_dir/'structure-checks.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');print('PASS',len(results),'tagged PDFs with independent structure/Unicode checks')
